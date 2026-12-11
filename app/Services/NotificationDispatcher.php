<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class NotificationDispatcher
{
    public function __construct(
        private readonly BaleBotService $bale,
        private readonly SmsService $sms,
    ) {
    }

    /**
     * Deliver a transactional or marketing notification.
     * Default: Bale first, then SMS only if Bale is unavailable or fails.
     *
     * @return array{sent: bool, channel: string|null, bale_error: string|null, sms_error: string|null}
     */
    public function dispatch(
        ?User $user,
        ?string $mobile,
        string $eventKey,
        string $message,
        bool $marketing = false,
        string $preferredChannel = 'bale',
        ?string $baleLookupMobile = null,
        ?string $baleChatId = null,
        ?string $smsMessage = null
    ): array {
        $mobile = $mobile ?: $user?->mobile;
        $lookupMobile = $baleLookupMobile ?: $mobile;
        $subscriber = null;

        if ($user && !filled($user->bale_user_id) && filled($mobile)) {
            $user = User::query()->find($user->id) ?? $user;
        }

        if (filled($lookupMobile) && DB::getSchemaBuilder()->hasTable('bale_subscribers')) {
            $subscriber = DB::table('bale_subscribers')->where('mobile', $lookupMobile)->first();
        }

        $chatId = $user?->bale_user_id ?: $baleChatId ?: ($subscriber?->bale_user_id ?? null);
        $baleAllowed = !$marketing || (bool) ($subscriber?->marketing_opt_in);
        $smsAllowed = !$marketing || (bool) ($user?->sms_marketing_opt_in);

        $logMobile = $mobile ?: $lookupMobile;
        $result = ['sent' => false, 'channel' => null, 'bale_error' => null, 'sms_error' => null];

        $alreadySent = DB::table('notification_deliveries')
            ->where('event_key', $eventKey)->where('status', 'sent')->first();
        if ($alreadySent) {
            if ($alreadySent->channel === 'bale') {
                $this->recordSkipped($eventKey, 'sms', $user, $logMobile, 'bale_delivered');
            }
            return ['sent' => true, 'channel' => $alreadySent->channel, 'bale_error' => null, 'sms_error' => null];
        }

        if ($preferredChannel !== 'sms') {
            $inFlightBale = DB::table('notification_deliveries')
                ->where('event_key', $eventKey)->where('channel', 'bale')->where('status', 'sending')->first();
            if ($inFlightBale && $inFlightBale->updated_at && strtotime($inFlightBale->updated_at) > now()->subMinutes(5)->timestamp) {
                return ['sent' => false, 'channel' => null, 'bale_error' => 'ارسال بله هنوز در حال پردازش است.', 'sms_error' => null];
            }
        }

        if ($preferredChannel === 'sms') {
            $this->recordSkipped($eventKey, 'bale', $user, $logMobile, 'user_selected_sms');
        }

        if ($preferredChannel !== 'sms' && filled($chatId)) {
            if (!$baleAllowed) {
                $this->recordSkipped($eventKey, 'bale', $user, $logMobile, 'marketing_opt_in_required');
            } else {
                $sent = $this->attempt($eventKey, 'bale', $user, $logMobile, function () use ($chatId, $message) {
                    $this->bale->sendMessage((string) $chatId, $message);
                    return true;
                });

                if ($sent) {
                    $this->recordSkipped($eventKey, 'sms', $user, $logMobile, 'bale_delivered');
                    return ['sent' => true, 'channel' => 'bale', 'bale_error' => null, 'sms_error' => null];
                }

                $baleState = DB::table('notification_deliveries')
                    ->where('event_key', $eventKey)->where('channel', 'bale')->value('status');
                if ($baleState === 'sent') {
                    $this->recordSkipped($eventKey, 'sms', $user, $logMobile, 'bale_delivered');
                    return ['sent' => true, 'channel' => 'bale', 'bale_error' => null, 'sms_error' => null];
                }
                if ($baleState === 'sending') {
                    return ['sent' => false, 'channel' => null, 'bale_error' => 'ارسال بله هنوز در حال پردازش است.', 'sms_error' => null];
                }

                $result['bale_error'] = 'ارسال از طریق بله انجام نشد.';
            }
        } elseif ($preferredChannel !== 'sms') {
            $this->recordSkipped($eventKey, 'bale', $user, $logMobile, 'not_linked');
            $result['bale_error'] = 'کاربر به ربات بله متصل نیست.';
        }

        if (!$smsAllowed) {
            $this->recordSkipped($eventKey, 'sms', $user, $logMobile, 'marketing_opt_in_required');
            $result['sms_error'] = 'کاربر دریافت پیامک تبلیغاتی را تأیید نکرده است.';
            return $result;
        }

        if (!filled($mobile)) {
            DB::table('notification_deliveries')->updateOrInsert(
                ['event_key' => $eventKey, 'channel' => 'sms'],
                [
                    'status' => 'failed',
                    'user_id' => $user?->id,
                    'mobile_suffix' => $logMobile ? substr($logMobile, -3) : null,
                    'attempts' => 0,
                    'last_error' => 'mobile_missing_or_unverified',
                    'sent_at' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
            $result['sms_error'] = 'شماره موبایل تأییدشده در دسترس نیست.';
            Log::warning('notification_delivery_missing_mobile', ['event_key' => $eventKey]);
            return $result;
        }

        $inFlightSms = DB::table('notification_deliveries')
            ->where('event_key', $eventKey)->where('channel', 'sms')->where('status', 'sending')->first();
        if ($inFlightSms && $inFlightSms->updated_at && strtotime($inFlightSms->updated_at) > now()->subMinutes(5)->timestamp) {
            return ['sent' => false, 'channel' => null, 'bale_error' => $result['bale_error'], 'sms_error' => 'ارسال پیامک هنوز در حال پردازش است.'];
        }

        $smsMessage = trim(preg_replace('/[\\r\\n]+/u', ' ', $smsMessage ?? $message) ?? ($smsMessage ?? $message));
        $smsMessage = mb_strlen($smsMessage, 'UTF-8') > 64
            ? mb_substr($smsMessage, 0, 61, 'UTF-8').'...'
            : $smsMessage;
        $sent = $this->attempt($eventKey, 'sms', $user, $logMobile, function () use ($mobile, $smsMessage, &$result) {
            $ok = $this->sms->sendMessageToMobile((string) $mobile, $smsMessage);
            if (!$ok) $result['sms_error'] = $this->sms->lastErrorMessage() ?: 'ارسال پیامک ناموفق بود.';
            return $ok;
        });

        if ($sent) {
            return ['sent' => true, 'channel' => 'sms', 'bale_error' => $result['bale_error'], 'sms_error' => null];
        }

        $smsState = DB::table('notification_deliveries')
            ->where('event_key', $eventKey)->where('channel', 'sms')->value('status');
        if ($smsState === 'sent') {
            return ['sent' => true, 'channel' => 'sms', 'bale_error' => $result['bale_error'], 'sms_error' => null];
        }
        if ($smsState === 'sending') {
            return ['sent' => false, 'channel' => null, 'bale_error' => $result['bale_error'], 'sms_error' => 'ارسال پیامک هنوز در حال پردازش است.'];
        }

        if (!$result['sms_error']) $result['sms_error'] = 'ارسال پیامک انجام نشد یا قبلاً در حال پردازش است.';
        return $result;
    }

    private function attempt(string $eventKey, string $channel, ?User $user, ?string $mobile, callable $send): bool
    {
        $claim = DB::transaction(function () use ($eventKey, $channel, $user, $mobile) {
            DB::table('notification_deliveries')->insertOrIgnore([
                'event_key' => $eventKey,
                'channel' => $channel,
                'status' => 'pending',
                'user_id' => $user?->id,
                'mobile_suffix' => $mobile ? substr($mobile, -3) : null,
                'attempts' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $row = DB::table('notification_deliveries')
                ->where('event_key', $eventKey)->where('channel', $channel)
                ->lockForUpdate()->first();

            if (!$row || $row->status === 'sent') return false;
            if ($row->status === 'sending' && $row->updated_at && strtotime($row->updated_at) > now()->subMinutes(5)->timestamp) return false;

            DB::table('notification_deliveries')->where('id', $row->id)->update([
                'status' => 'sending',
                'attempts' => ((int) $row->attempts) + 1,
                'last_error' => null,
                'updated_at' => now(),
            ]);

            return true;
        });

        if (!$claim) return false;

        $sent = false;
        $error = null;
        try {
            $sent = (bool) $send();
            if (!$sent) $error = $channel === 'sms' ? ($this->sms->lastErrorMessage() ?: 'provider_rejected') : 'bale_send_failed';
        } catch (Throwable $exception) {
            $error = $exception::class;
            Log::warning('notification_channel_delivery_exception', [
                'event_key' => $eventKey,
                'channel' => $channel,
                'exception' => $exception::class,
            ]);
        }

        DB::table('notification_deliveries')
            ->where('event_key', $eventKey)->where('channel', $channel)
            ->update([
                'status' => $sent ? 'sent' : 'failed',
                'last_error' => $sent ? null : mb_substr((string) $error, 0, 500),
                'sent_at' => $sent ? now() : null,
                'updated_at' => now(),
            ]);

        return $sent;
    }

    private function recordSkipped(string $eventKey, string $channel, ?User $user, ?string $mobile, string $reason): void
    {
        DB::table('notification_deliveries')->insertOrIgnore([
            'event_key' => $eventKey,
            'channel' => $channel,
            'status' => 'skipped',
            'user_id' => $user?->id,
            'mobile_suffix' => $mobile ? substr($mobile, -3) : null,
            'attempts' => 0,
            'last_error' => $reason,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
