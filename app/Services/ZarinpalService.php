<?php

namespace App\Services;

use App\Models\IntegrationSetting;
use App\Models\Order;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ZarinpalService
{
    private function settings(): IntegrationSetting
    {
        return IntegrationSetting::current();
    }

    private function environment(?Order $order = null): string
    {
        $environment = $order?->payment_gateway_environment;
        if (!in_array($environment, ['sandbox', 'production'], true)) {
            $environment = $this->settings()->zarinpal_environment;
        }

        return in_array($environment, ['sandbox', 'production'], true) ? $environment : 'sandbox';
    }

    private function baseUrl(?Order $order = null): string
    {
        if (app()->environment('testing') && filled(config('services.zarinpal.base_url'))) {
            return rtrim((string) config('services.zarinpal.base_url'), ' /');
        }

        return $this->environment($order) === 'production'
            ? 'https://payment.zarinpal.com/pg/v4/payment'
            : 'https://sandbox.zarinpal.com/pg/v4/payment';
    }

    private function merchantId(): string
    {
        $merchant = (string) $this->settings()->zarinpal_merchant_id;
        if ($merchant === '') {
            throw new RuntimeException('مرچنت‌آیدی زرین‌پال هنوز توسط سوپرادمین تنظیم نشده است.');
        }

        return $merchant;
    }

    public function requestPayment(Order $order): string
    {
        $settings = $this->settings();
        if (!$settings->zarinpal_enabled) {
            throw new RuntimeException('درگاه زرین‌پال در حال حاضر غیرفعال است.');
        }
        if (!$settings->zarinpalReady()) {
            throw new RuntimeException('اطلاعات اتصال زرین‌پال کامل نیست.');
        }

        $environment = $this->environment();
        $merchantId = $this->merchantId();
        $response = Http::acceptJson()->asJson()->timeout(20)->post($this->baseUrl().'/request.json', [
            'merchant_id' => $merchantId,
            'amount' => $order->total * 10,
            'description' => 'پرداخت سفارش '.$order->order_number,
            'callback_url' => route('payment.callback'),
            'metadata' => ['mobile' => $order->mobile, 'email' => $order->email],
        ])->throw()->json();

        $authority = (string) ($response['data']['authority'] ?? '');
        if ((int) ($response['data']['code'] ?? 0) !== 100 || $authority === '') {
            throw new RuntimeException($response['errors']['message'] ?? 'دریافت لینک پرداخت ناموفق بود.');
        }

        if ($environment === 'sandbox' && !str_starts_with($authority, 'S')) {
            throw new RuntimeException('پاسخ سندباکس زرین‌پال معتبر نیست؛ شناسه تراکنش آزمایشی باید با S شروع شود.');
        }

        $order->update([
            'payment_authority' => $authority,
            'payment_gateway_environment' => $environment,
            'payment_gateway_merchant_id' => $merchantId,
        ]);

        return $this->startPayUrl($order->fresh());
    }

    public function startPayUrl(Order $order): string
    {
        if (!$order->payment_authority) {
            throw new RuntimeException('برای این سفارش لینک پرداخت فعالی ثبت نشده است.');
        }

        $startPay = app()->environment('testing') && filled(config('services.zarinpal.startpay_url'))
            ? rtrim((string) config('services.zarinpal.startpay_url'), '/')
            : ($this->environment($order) === 'production'
                ? 'https://www.zarinpal.com/pg/StartPay'
                : 'https://sandbox.zarinpal.com/pg/StartPay');

        return $startPay.'/'.$order->payment_authority;
    }

    /**
     * Verify remains available for existing payments even if the gateway toggle
     * is switched off after the customer has left for the gateway.
     */
    public function verify(Order $order): ?array
    {
        if (!$order->payment_authority) {
            return null;
        }

        $response = Http::acceptJson()->asJson()->timeout(20)->post($this->baseUrl($order).'/verify.json', [
            'merchant_id' => filled($order->payment_gateway_merchant_id)
                ? (string) $order->payment_gateway_merchant_id
                : $this->merchantId(),
            'amount' => $order->total * 10,
            'authority' => $order->payment_authority,
        ])->throw()->json();

        $data = $response['data'] ?? [];

        return in_array((int) ($data['code'] ?? 0), [100, 101], true) ? $data : null;
    }

    /**
     * Read-only transaction status inquiry. Never marks an order as paid.
     */
    public function inquiry(Order $order): ?array
    {
        if (!$order->payment_authority) {
            return null;
        }

        $response = Http::acceptJson()->asJson()->timeout(20)->post($this->baseUrl($order).'/inquiry.json', [
            'merchant_id' => $this->merchantId(),
            'authority' => $order->payment_authority,
        ])->throw()->json();

        $data = $response['data'] ?? [];

        if (!isset($data['status']) || !is_string($data['status'])) {
            return null;
        }

        return $data;
    }
}
