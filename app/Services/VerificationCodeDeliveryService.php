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
     * Deliver authentication/tracking codes through SMS during service hours
     * and through a private Bale chat whose owner shared their own phone number.
     *
     * @return array{sent: bool, channel: string|null, message: string|null}
     */
    public function deliver(string $mobile, string $code, string $purpose): array
    {
        $iranTime = now('Asia/Tehran');
        $hour = (int) $iranTime->format('G');
        $nightWindow = $hour >= 22 || $hour < 8;

        if (!$nightWindow) {
            $sent = $this->sms->sendMessageToMobile($mobile, $purpose . ': ' . $code);

            return [
                'sent' => $sent,
                'channel' => $sent ? 'sms' : null,
                'message' => $sent ? null : 'ارسال کد تأیید از طریق پیامک انجام نشد. لطفاً کمی بعد دوباره تلاش کنید.',
            ];
        }

        $subscriber = DB::table('bale_subscribers')
            ->where('mobile', $mobile)
            ->whereNotNull('started_at')
            ->first();

        if (!$subscriber) {
            Log::warning('verification_code_delivery_failed', [
                'flow' => $purpose,
                'mobile_suffix' => substr($mobile, -3),
                'channel' => 'bale',
                'reason' => 'mobile_not_shared_in_bot',
            ]);

            return [
                'sent' => false,
                'channel' => null,
                'message' => 'متأسفانه از ساعت ۱۰ شب تا ۸ صبح امکان ارسال پیامک وجود ندارد. برای دریافت کد در این ساعت، لطفاً ربات بله فروشگاه را Start کنید و دکمه «اشتراک‌گذاری شماره موبایل» را بزنید؛ سپس دوباره درخواست کد کنید.',
            ];
        }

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
            Log::warning('verification_code_delivery_failed', [
                'flow' => $purpose,
                'mobile_suffix' => substr($mobile, -3),
                'channel' => 'bale',
                'reason' => 'send_failed',
                'exception' => $exception::class,
            ]);

            return [
                'sent' => false,
                'channel' => null,
                'message' => 'در حال حاضر ارسال کد از طریق ربات بله انجام نشد. لطفاً بعد از ساعت ۸ صبح دوباره درخواست کد بدهید.',
            ];
        }
    }
}
