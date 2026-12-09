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

    public function sendMessageToMobile(string $mobile, string $message, bool $requireEnabled = true): bool
    {
        $settings = $this->settings();

        if (($requireEnabled && !$settings->sms_enabled) || !$settings->smsReady()) {
            return false;
        }

        if (!preg_match('/^09[0-9]{9}$/', $mobile)
            || str_contains($message, "\n")
            || str_contains($message, "\r")
            || mb_strlen($message, 'UTF-8') > 64) {
            Log::warning('0098SMS message rejected by local validation.');
            return false;
        }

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
                Log::warning('0098SMS HTTP request failed', ['status' => $response->status()]);
                return false;
            }

            $result = trim($response->body());
            if ($result !== '0') {
                Log::warning('0098SMS provider rejected the message', [
                    'provider_code' => preg_match('/^([0-9]{1,2})$/', $result) ? $result : 'unknown',
                ]);
                return false;
            }

            return true;
        } catch (\Throwable $exception) {
            // Never log the exception message: HTTP clients may include the credential-bearing URL.
            Log::warning('0098SMS request failed', ['exception' => $exception::class]);
            return false;
        }
    }

    private function send(Order $order, string $message): bool
    {
        if (!filled($order->recipient_mobile)) {
            return false;
        }

        return $this->sendMessageToMobile($order->recipient_mobile, $message);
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
            if ($sent) {
                $locked->forceFill([$sentColumn => now(), $claimedColumn => null])->save();
            } else {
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
