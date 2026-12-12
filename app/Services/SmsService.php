<?php

namespace App\Services;

use App\Models\IntegrationSetting;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class SmsService
{
    private function settings(): IntegrationSetting
    {
        return IntegrationSetting::current();
    }

    private ?string $lastErrorMessage = null;

    private bool $lastNotificationQueued = false;

    public function lastErrorMessage(): ?string
    {
        return $this->lastErrorMessage;
    }

    public function sendMessageToMobile(string $mobile, string $message, bool $requireEnabled = true): bool
    {
        $this->lastErrorMessage = null;
        $settings = $this->settings();

        if ($requireEnabled && !$settings->sms_enabled) {
            $this->lastErrorMessage = 'سرویس پیامک در تنظیمات غیرفعال است.';
            Log::warning('0098SMS is disabled.');
            return false;
        }

        if (!$settings->smsReady()) {
            $this->lastErrorMessage = 'تنظیمات پنل پیامکی ناقص یا نامعتبر است؛ آدرس پنل، فرستنده، نام کاربری، رمز و دامین را بررسی کنید.';
            Log::warning('0098SMS settings are incomplete or invalid.');
            return false;
        }

        if (!preg_match('/^09[0-9]{9}$/', $mobile)
            || str_contains($message, "\n")
            || str_contains($message, "\r")
            || mb_strlen($message, 'UTF-8') > 64) {
            $this->lastErrorMessage = 'شماره گیرنده یا متن پیامک با محدودیت‌های ارسال سازگار نیست.';
            Log::warning('0098SMS message rejected by local validation.');
            return false;
        }

        $providerErrors = [
            '1' => 'شماره گیرنده اشتباه است.',
            '2' => 'شماره گیرنده در درخواست پنل تعریف نشده است.',
            '3' => 'شماره فرستنده در تنظیمات تعریف نشده است.',
            '4' => 'متن پیامک تنظیم نشده است.',
            '5' => 'نام کاربری پنل پیامکی تنظیم نشده است.',
            '6' => 'کلمه عبور پنل پیامکی تنظیم نشده است.',
            '7' => 'نام دامین تنظیم نشده است.',
            '8' => 'مجوز پنل پیامکی باطل شده است.',
            '9' => 'اعتبار پیامک پنل کافی نیست.',
            '10' => 'برای این شماره لینک تعریف نشده است.',
            '11' => 'مجوز اتصال لینک وجود ندارد.',
            '12' => 'نام کاربری یا کلمه عبور پنل اشتباه است.',
            '13' => 'متن پیامک دارای کاراکتر غیرمجاز است.',
            '14' => 'سقف ارسال روزانه پنل پر شده است.',
            '16' => 'ارسال لینک با این شماره مجاز نیست.',
            '17' => 'خطا در شماره پنل؛ با پشتیبانی 0098 تماس بگیرید.',
            '18' => 'اعتبار زمانی پنل به پایان رسیده است.',
            '19' => 'تنظیمات OPT انجام نشده است.',
            '20' => 'فرمت کد OPT صحیح نیست.',
            '21' => 'تنظیمات کد OPT هنوز تأیید نشده است.',
            '22' => 'اطلاعات مالک شماره ثبت و تأیید نشده است.',
            '23' => 'اجازه ارسال به این شماره پنل صادر نشده است.',
            '24' => 'IP هاست در پنل پیامکی مجاز نیست؛ IP هاست را در پنل 0098 مجاز کنید.',
        ];

        try {
            $response = Http::timeout(15)->get($settings->sms_endpoint, [
                'FROM' => $settings->sms_sender,
                'TO' => $mobile,
                'TEXT' => $message,
                'USERNAME' => $settings->sms_username,
                'PASSWORD' => $settings->sms_password,
                'DOMAIN' => $settings->sms_domain,
            ]);

            if (!$response->successful()) {
                $this->lastErrorMessage = 'سرور پنل پیامکی پاسخ HTTP ناموفق داد (کد ' . $response->status() . ').';
                Log::warning('0098SMS HTTP request failed', ['status' => $response->status()]);
                return false;
            }

            $result = trim($response->body());
            // Some gateways prepend a UTF-8 BOM or wrap the numeric result in quotes.
            $result = preg_replace('/^\xEF\xBB\xBF/', '', $result);
            $result = trim($result, " \t\n\r\0\x0B\"'");

            // The 0098 gateway may return the numeric result inside an otherwise
            // empty HTML document (Content-Type: text/html). Read the visible
            // text as well, so an HTML-wrapped "0" is treated as success.
            $plainResult = $result;
            $contentType = strtolower((string) $response->header('Content-Type'));
            if (str_contains($contentType, 'html') || str_starts_with($result, '<')) {
                $plainResult = html_entity_decode(strip_tags($result), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $plainResult = trim($plainResult, " \t\n\r\0\x0B\"'");
            }

            $code = preg_match('/^[0-9]{1,2}$/', $plainResult) ? $plainResult : null;

            // Also support JSON responses that expose an explicit provider result code.
            if ($code === null) {
                $json = json_decode($result, true);
                if (is_array($json)) {
                    foreach (['code', 'error_code', 'return_code'] as $key) {
                        $candidate = $json[$key] ?? null;
                        if (is_int($candidate) || (is_string($candidate) && preg_match('/^[0-9]{1,2}$/', $candidate))) {
                            $code = (string) $candidate;
                            break;
                        }
                    }
                }
            }

            if ($code !== '0') {
                if ($code !== null) {
                    $this->lastErrorMessage = $providerErrors[$code] ?? 'پنل پیامکی کد خطای ناشناخته‌ای برگرداند: ' . $code;
                } else {
                    $contentType = strtolower((string) $response->header('Content-Type'));
                    $format = str_contains($contentType, 'json') || str_starts_with($result, '{') || str_starts_with($result, '[')
                        ? 'JSON'
                        : (str_starts_with($result, '<') ? 'HTML/XML' : 'متن غیرعددی');
                    $this->lastErrorMessage = 'پاسخ پنل عددی نیست (قالب پاسخ: ' . $format . '، نوع محتوا: ' . ($contentType !== '' ? $contentType : 'نامشخص') . '). لطفاً گزارش پشتیبانی پنل 0098 را بررسی کنیم.';
                }

                Log::warning('0098SMS provider rejected the message', [
                    'provider_code' => $code ?? 'unknown',
                    'response_format' => $code === null ? $format : 'numeric',
                    'content_type' => substr((string) $response->header('Content-Type'), 0, 100),
                    'response_length' => strlen($result),
                ]);
                return false;
            }

            return true;
        } catch (\Throwable $exception) {
            // Never log the exception message: HTTP clients may include the credential-bearing URL.
            $this->lastErrorMessage = 'ارتباط با پنل پیامکی برقرار نشد؛ اتصال هاست و دسترسی اینترنت را بررسی کنید.';
            Log::warning('0098SMS request failed', ['exception' => $exception::class]);
            return false;
        }
    }

    private function send(Order $order, string $message): bool
    {
        $this->lastNotificationQueued = false;
        $user = $order->user;
        $mobile = $user?->verifiedMobile();
        $lookupMobile = $order->recipient_mobile ?: $order->mobile;
        $eventKey = 'order:'.$order->id.':notification:'.hash('sha256', $message);

        $delivery = app(NotificationDispatcher::class)->dispatch(
            $user,
            $mobile,
            $eventKey,
            $message,
            false,
            'bale',
            $lookupMobile
        );

        $this->lastNotificationQueued = $delivery['channel'] === 'queued';
        return (bool) $delivery['sent'];
    }

    private function orderReference(Order $order): string
    {
        return mb_substr((string) $order->order_number, 0, 37, 'UTF-8');
    }

    private function dispatchOnce(Order $order, string $sentColumn, string $claimedColumn, callable $send): bool
    {
        $claimed = DB::transaction(function () use ($order, $sentColumn, $claimedColumn) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->{$sentColumn}) {
                return false;
            }

            $claim = $locked->{$claimedColumn};
            if ($claim && $claim->gt(now()->subMinutes(10))) {
                return false;
            }

            $locked->forceFill([$claimedColumn => now()])->save();
            return true;
        });

        if (!$claimed) {
            return false;
        }

        $sent = (bool) $send();

        DB::transaction(function () use ($order, $sentColumn, $claimedColumn, $sent) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            if ($sent && !$this->lastNotificationQueued) {
                $locked->forceFill([$sentColumn => now(), $claimedColumn => null])->save();
            } else {
                // A queued message is accepted but not yet delivered. Keep the
                // sent timestamp empty so a later retry remains possible.
                $locked->forceFill([$claimedColumn => null])->save();
            }
        });

        return $sent;
    }

    public function sendOrderPaidOnce(Order $order): bool
    {
        return $this->dispatchOnce(
            $order,
            'sms_sent_at',
            'sms_claimed_at',
            fn () => $this->sendOrderPaid($order)
        );
    }

    public function sendProcessingUpdateOnce(Order $order): bool
    {
        return $this->dispatchOnce(
            $order,
            'processing_sms_sent_at',
            'processing_sms_claimed_at',
            fn () => $this->sendProcessingUpdate($order)
        );
    }

    public function sendShippingHandoffOnce(Order $order): bool
    {
        return $this->dispatchOnce(
            $order,
            'shipping_handoff_sms_sent_at',
            'shipping_handoff_sms_claimed_at',
            fn () => $this->sendShippingHandoff($order)
        );
    }

    public function sendShipmentUpdateOnce(Order $order): bool
    {
        return $this->dispatchOnce(
            $order,
            'shipment_sms_sent_at',
            'shipment_sms_claimed_at',
            fn () => $this->sendShipmentUpdate($order)
        );
    }

    public function sendDeliveryUpdateOnce(Order $order): bool
    {
        return $this->dispatchOnce(
            $order,
            'delivery_sms_sent_at',
            'delivery_sms_claimed_at',
            fn () => $this->sendDeliveryUpdate($order)
        );
    }

    public function sendOrderPaid(Order $order): bool
    {
        return $this->send($order, 'خرید ثبت شد. سفارش: ' . $this->orderReference($order));
    }

    public function sendProcessingUpdate(Order $order): bool
    {
        return $this->send($order, 'سفارش ' . $this->orderReference($order) . ': در حال بسته‌بندی');
    }

    public function sendShippingHandoff(Order $order): bool
    {
        return $this->send($order, 'سفارش ' . $this->orderReference($order) . ': تحویل واحد ارسال شد');
    }

    public function sendShipmentUpdate(Order $order): bool
    {
        return $this->send($order, 'سفارش ' . $this->orderReference($order) . ': ارسال شد');
    }

    public function sendDeliveryUpdate(Order $order): bool
    {
        return $this->send($order, 'سفارش ' . $this->orderReference($order) . ': تحویل شد');
    }
}
