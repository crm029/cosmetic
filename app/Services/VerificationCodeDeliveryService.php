<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Log;

class VerificationCodeDeliveryService
{
    public function __construct(private readonly NotificationDispatcher $notifications)
    {
    }

    /**
     * Bale is the default channel. SMS can be explicitly selected by the visitor.
     *
     * @return array{sent: bool, channel: string|null, message: string|null}
     */
    public function deliver(string $mobile, string $code, string $purpose, string $preferredChannel = 'bale'): array
    {
        $user = User::where('mobile', $mobile)->first();
        $message = $purpose . "\nکد تأیید شما: " . $code . "\nاین کد تا ۵ دقیقه معتبر است. آن را در سایت وارد کنید.";
        $eventKey = 'otp:' . hash('sha256', $mobile . '|' . $purpose . '|' . $code);

        $delivery = $this->notifications->dispatch(
            $user,
            $mobile,
            $eventKey,
            $message,
            false,
            $preferredChannel === 'sms' ? 'sms' : 'bale'
        );

        if ($delivery['sent']) {
            Log::info('verification_code_delivered', [
                'flow' => $purpose,
                'channel' => $delivery['channel'],
                'mobile_suffix' => substr($mobile, -3),
            ]);

            return ['sent' => true, 'channel' => $delivery['channel'], 'message' => null];
        }

        Log::warning('verification_code_delivery_failed', [
            'flow' => $purpose,
            'mobile_suffix' => substr($mobile, -3),
            'bale_error' => $delivery['bale_error'],
            'sms_error' => $delivery['sms_error'],
        ]);

        return [
            'sent' => false,
            'channel' => null,
            'message' => $delivery['sms_error'] ?: $delivery['bale_error'] ?: 'ارسال کد تأیید انجام نشد. لطفاً کمی بعد دوباره تلاش کنید.',
        ];
    }
}
