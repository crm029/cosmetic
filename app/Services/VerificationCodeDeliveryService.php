<?php

namespace App\Services;

use App\Models\User;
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
     * and through a previously linked private Bale chat during the night.
     *
     * @return array{sent: bool, channel: string|null, message: string|null}
     */
    public function deliver(string $mobile, string $code, string $purpose): array
    {
        $hour = now()->hour;
        $nightWindow = $hour >= 22 || $hour < 8;

        if (!$nightWindow) {
            $sent = $this->sms->sendMessageToMobile($mobile, $purpose . ': ' . $code);

            return [
                'sent' => $sent,
                'channel' => $sent ? 'sms' : null,
                'message' => $sent ? null : 'ارسال کد تأیید از طریق پیامک انجام نشد. لطفاً کمی بعد دوباره تلاش کنید.',
            ];
        }

        $user = User::query()->where('mobile', $mobile)->first();
        if (!$user || !filled($user->bale_user_id)) {
            Log::warning('verification_code_delivery_failed', [
                'flow' => $purpose,
                'mobile_suffix' => substr($mobile, -3),
                'channel' => 'bale',
                'reason' => 'account_not_linked',
            ]);

            return [
                'sent' => false,
                'channel' => null,
                'message' => 'متأسفانه از ساعت ۱۰ شب تا ۸ صبح امکان ارسال پیامک وجود ندارد. دریافت کد در این ساعت فقط برای حساب‌هایی ممکن است که قبلاً به ربات بله متصل شده‌اند. لطفاً بعد از ساعت ۸ صبح کد را با پیامک دریافت کنید و سپس حساب خود را به ربات بله متصل نمایید تا دفعات بعد کد را در ربات دریافت کنید.',
            ];
        }

        try {
            $this->bale->sendMessage(
                (string) $user->bale_user_id,
                $purpose . "\nکد تأیید شما: " . $code . "\nاین کد تا ۵ دقیقه معتبر است. آن را در سایت وارد کنید."
            );

            Log::info('verification_code_delivered', [
                'flow' => $purpose,
                'user_id' => $user->id,
                'channel' => 'bale',
            ]);

            return ['sent' => true, 'channel' => 'bale', 'message' => null];
        } catch (Throwable $exception) {
            Log::warning('verification_code_delivery_failed', [
                'flow' => $purpose,
                'mobile_suffix' => substr($mobile, -3),
                'user_id' => $user->id,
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
