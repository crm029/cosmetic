<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class NotificationDispatcher
{
    public function __construct(
        private readonly BaleBotService $bale,
        private readonly SmsService $sms
    ) {
    }

    /**
     * Deliver Bale-first. If Bale is unavailable, SMS is immediate during
     * 08:00-22:00 Tehran time and queued for 08:00 during quiet hours.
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
        ?string $photoUrl = null
    ): array {
        $existing = DB::table('notification_deliveries')
            ->where('event_key', $eventKey)
            ->whereIn('status', ['sent', 'queued'])
            ->orderByRaw("CASE WHEN status = 'sent' THEN 0 ELSE 1 END")
            ->first();

        if ($existing) {
            return [
                'sent' => true,
                'channel' => $existing->channel === 'sms' && $existing->status === 'queued' ? 'queued' : $existing->channel,
                'bale_error' => null,
                'sms_error' => null,
            ];
        }

        $lookupMobile = $baleLookupMobile ?: $mobile;
        // Order notifications may fall back to SMS only to a phone number
        // whose ownership was confirmed through the customer OTP flow.
        $smsMobile = $user?->verifiedMobile();
        $subscriber = null;
        if (filled($lookupMobile) || $user) {
            $subscriber = DB::table('bale_subscribers')
                ->where(function ($query) use ($lookupMobile, $user) {
                    if (filled($lookupMobile)) {
                        $query->where('mobile', $lookupMobile);
                    }
                    if ($user) {
                        $query->orWhere('user_id', $user->id);
                    }
                })
                ->whereNotNull('started_at')
                ->first();
        }

        $chatId = $baleChatId ?: ($user?->bale_user_id ?: ($subscriber?->bale_user_id ?? null));
        $baleAllowed = !$marketing || (bool) ($subscriber?->marketing_opt_in);
        $smsAllowed = !$marketing || (bool) ($user?->sms_marketing_opt_in);
        $baleError = null;

        if ($preferredChannel !== 'sms' && filled($chatId) && $baleAllowed) {
            if (!$this->claim($eventKey, 'bale', $user, $mobile)) {
                return ['sent' => false, 'channel' => null, 'bale_error' => 'delivery_in_progress', 'sms_error' => null];
            }

            try {
                if ($photoUrl) {
                    $this->bale->sendPhoto((string) $chatId, $photoUrl, mb_substr($message, 0, 1000));
                } else {
                    $this->bale->sendMessage((string) $chatId, $message);
                }
                $this->record($eventKey, 'bale', 'sent', $user, $mobile, null, null, true);
                $this->record($eventKey, 'sms', 'skipped', $user, $mobile, 'bale_delivered');
                return ['sent' => true, 'channel' => 'bale', 'bale_error' => null, 'sms_error' => null];
            } catch (\Throwable $exception) {
                $baleError = $exception::class;
                $this->record($eventKey, 'bale', 'failed', $user, $mobile, $baleError);
                Log::warning('Bale customer notification failed.', [
                    'event_key' => $eventKey,
                    'exception' => $baleError,
                ]);
            }
        } elseif ($preferredChannel !== 'sms') {
            $baleError = $marketing && !$baleAllowed ? 'marketing_opt_in_required' : (filled($chatId) ? 'bale_not_allowed' : 'not_linked');
            $this->record($eventKey, 'bale', 'skipped', $user, $mobile, $baleError);
        }

        if (!$smsAllowed) {
            $this->record($eventKey, 'sms', 'skipped', $user, $mobile, 'marketing_opt_in_required');
            return ['sent' => false, 'channel' => null, 'bale_error' => $baleError, 'sms_error' => 'marketing_opt_in_required'];
        }

        if (!filled($smsMobile)) {
            $this->record($eventKey, 'sms', 'failed', $user, null, 'mobile_not_verified');
            return ['sent' => false, 'channel' => null, 'bale_error' => $baleError, 'sms_error' => 'mobile_not_verified'];
        }

        if (!preg_match('/^09[0-9]{9}$/', (string) $smsMobile)) {
            $this->record($eventKey, 'sms', 'failed', $user, $smsMobile, 'mobile_missing_or_invalid');
            return ['sent' => false, 'channel' => null, 'bale_error' => $baleError, 'sms_error' => 'mobile_missing_or_invalid'];
        }

        $smsMessage = trim(preg_replace('/[\r\n]+/u', ' ', $message) ?? $message);
        if (mb_strlen($smsMessage, 'UTF-8') > 64) {
            $smsMessage = mb_substr($smsMessage, 0, 61, 'UTF-8').'...';
        }

        $iranTime = now('Asia/Tehran');
        if ((int) $iranTime->format('G') >= 22 || (int) $iranTime->format('G') < 8) {
            $sendAt = $iranTime->copy()->setTime(8, 0);
            if ((int) $iranTime->format('G') >= 22) {
                $sendAt->addDay();
            }

            if (!$this->claim($eventKey, 'sms', $user, $smsMobile)) {
                return ['sent' => false, 'channel' => null, 'bale_error' => $baleError, 'sms_error' => 'delivery_in_progress'];
            }

            $payload = Crypt::encryptString(json_encode([
                'mobile' => $smsMobile,
                'message' => $smsMessage,
            ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

            $this->record($eventKey, 'sms', 'queued', $user, $smsMobile, 'quiet_hours_until_08:00', $payload, false, $sendAt);
            return ['sent' => true, 'channel' => 'queued', 'bale_error' => $baleError, 'sms_error' => null];
        }

        if (!$this->claim($eventKey, 'sms', $user, $mobile)) {
            return ['sent' => false, 'channel' => null, 'bale_error' => $baleError, 'sms_error' => 'delivery_in_progress'];
        }

        $sent = $this->sms->sendMessageToMobile($smsMobile, $smsMessage);
        if ($sent) {
            $this->record($eventKey, 'sms', 'sent', $user, $smsMobile, null, null, true);
            return ['sent' => true, 'channel' => 'sms', 'bale_error' => $baleError, 'sms_error' => null];
        }

        $smsError = $this->sms->lastErrorMessage() ?: 'sms_send_failed';
        $this->record($eventKey, 'sms', 'failed', $user, $smsMobile, $smsError);
        return ['sent' => false, 'channel' => null, 'bale_error' => $baleError, 'sms_error' => $smsError];
    }

    private function claim(string $eventKey, string $channel, ?User $user, ?string $mobile): bool
    {
        return DB::transaction(function () use ($eventKey, $channel, $user, $mobile) {
            $row = DB::table('notification_deliveries')
                ->where('event_key', $eventKey)
                ->where('channel', $channel)
                ->lockForUpdate()
                ->first();

            if (!$row) {
                return DB::table('notification_deliveries')->insertOrIgnore([
                    'event_key' => $eventKey,
                    'channel' => $channel,
                    'status' => 'sending',
                    'user_id' => $user?->id,
                    'mobile_suffix' => filled($mobile) ? substr($mobile, -3) : null,
                    'attempts' => 0,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]) === 1;
            }

            if (in_array($row->status, ['sent', 'queued'], true)) {
                return false;
            }

            if ($row->status === 'sending' && $row->updated_at && strtotime($row->updated_at) > now()->subMinutes(5)->timestamp) {
                return false;
            }

            return DB::table('notification_deliveries')
                ->where('id', $row->id)
                ->update([
                    'status' => 'sending',
                    'user_id' => $user?->id,
                    'mobile_suffix' => filled($mobile) ? substr($mobile, -3) : null,
                    'last_error' => null,
                    'payload' => null,
                    'available_at' => null,
                    'updated_at' => now(),
                ]) > 0;
        });
    }

    private function record(
        string $eventKey,
        string $channel,
        string $status,
        ?User $user,
        ?string $mobile,
        ?string $error = null,
        ?string $payload = null,
        bool $sent = false,
        $availableAt = null
    ): void {
        $existing = DB::table('notification_deliveries')
            ->where('event_key', $eventKey)->where('channel', $channel)->first();

        DB::table('notification_deliveries')->updateOrInsert(
            ['event_key' => $eventKey, 'channel' => $channel],
            [
                'status' => $status,
                'user_id' => $user?->id,
                'mobile_suffix' => filled($mobile) ? substr($mobile, -3) : null,
                'attempts' => (int) ($existing->attempts ?? 0) + (in_array($status, ['sent', 'failed'], true) ? 1 : 0),
                'last_error' => $error ? mb_substr($error, 0, 500) : null,
                'payload' => $payload,
                'available_at' => $availableAt,
                'sent_at' => $sent ? now() : null,
                'created_at' => $existing->created_at ?? now(),
                'updated_at' => now(),
            ]
        );
    }
}
