<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class VerificationCodeDeliveryService
{
    public function __construct(
        private readonly SmsService $sms,
        private readonly BaleBotService $bale,
    ) {
    }

    /**
     * Bale is the primary OTP channel. SMS is only permitted from 08:00 to 22:00
     * Tehran time. During quiet hours, an OTP is sent through Bale only.
     *
     * @return array{sent: bool, channel: string|null, message: string|null}
     */
    public function deliver(string $mobile, string $code, string $purpose, string $preferredChannel = 'bale'): array
    {
        $iranTime = now('Asia/Tehran');
        $hour = (int) $iranTime->format('G');
        $nightWindow = $hour >= 22 || $hour < 8;
        $preferredChannel = $preferredChannel === 'sms' ? 'sms' : 'bale';

        if ($nightWindow && $preferredChannel === 'sms') {
            return [
                'sent' => false,
                'channel' => null,
                'message' => 'ارسال کد از طریق پیامک فقط از ساعت ۸ صبح تا ۱۰ شب امکان‌پذیر است. در این ساعت فقط می‌توانید کد را از طریق ربات بله دریافت کنید.',
            ];
        }

        if ($preferredChannel === 'sms') {
            $sent = $this->sms->sendMessageToMobile($mobile, $purpose . ': ' . $code);

            return [
                'sent' => $sent,
                'channel' => $sent ? 'sms' : null,
                'message' => $sent ? null : ($this->sms->lastErrorMessage() ?: 'ارسال کد تأیید از طریق پیامک انجام نشد. لطفاً کمی بعد دوباره تلاش کنید.'),
            ];
        }

        $subscriber = DB::table('bale_subscribers')
            ->where('mobile', $mobile)
            ->whereNotNull('started_at')
            ->first();

        $baleError = null;
        if ($subscriber && filled($subscriber->bale_user_id)) {
            try {
                $this->bale->sendMessage(
                    (string) $subscriber->bale_user_id,
                    $purpose . "\nکد تأیید شما: " . $code . "\nاین کد تا ۵ دقیقه معتبر است. آن را در سایت وارد کنید."
                );

                Log::info('verification_code_delivered', [
                    'flow' => $purpose,
                    'channel' => 'bale',
                    'bale_user_id' => (string) $subscriber->bale_user_id,
                ]);

                return ['sent' => true, 'channel' => 'bale', 'message' => null];
            } catch (Throwable $exception) {
                $baleError = $exception::class;
                Log::warning('verification_code_bale_delivery_failed', [
                    'flow' => $purpose,
                    'mobile_suffix' => substr($mobile, -3),
                    'exception' => $baleError,
                ]);
            }
        } else {
            $baleError = 'mobile_not_shared_in_bot';
        }

        // OTP messages must never be delayed into the morning. If Bale is
        // unavailable during quiet hours, fail immediately and ask the user
        // to retry after 08:00 instead of queuing an SMS.
        if ($nightWindow) {
            Log::warning('verification_code_delivery_failed', [
                'flow' => $purpose,
                'mobile_suffix' => substr($mobile, -3),
                'channel' => 'bale',
                'reason' => $baleError,
            ]);

            return [
                'sent' => false,
                'channel' => null,
                'message' => 'از ساعت ۱۰ شب تا ۸ صبح پیامک ارسال نمی‌شود و ارسال کد از طریق بله هم در دسترس نبود. لطفاً از ساعت ۸ صبح دوباره درخواست کد بدهید.',
            ];
        }

        // Daytime fallback: only send SMS after Bale is unavailable or fails.
        $sent = $this->sms->sendMessageToMobile($mobile, $purpose . ': ' . $code);
        if ($sent) {
            Log::info('verification_code_delivered', [
                'flow' => $purpose,
                'channel' => 'sms',
                'mobile_suffix' => substr($mobile, -3),
                'fallback_reason' => $baleError,
            ]);

            return ['sent' => true, 'channel' => 'sms', 'message' => null];
        }

        Log::warning('verification_code_delivery_failed', [
            'flow' => $purpose,
            'mobile_suffix' => substr($mobile, -3),
            'bale_error' => $baleError,
            'sms_error' => $this->sms->lastErrorMessage(),
        ]);

        return [
            'sent' => false,
            'channel' => null,
            'message' => 'ارسال کد از طریق بله و پیامک انجام نشد. لطفاً کمی بعد دوباره تلاش کنید.',
        ];
    }
}
