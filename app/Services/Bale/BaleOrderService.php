<?php

namespace App\Services\Bale;

use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\User;
use App\Services\BaleBotService;
use App\Services\OrderFulfillmentService;
use App\Services\StockReservationService;
use App\Services\SmsService;
use RuntimeException;
use Illuminate\Support\Facades\DB;

class BaleOrderService
{
    public function pending(BaleBotService $bot, User $user, string|int $chatId): void
    {
        abort_unless($user->hasPermission('orders.view'), 403);
        $orders = Order::where('payment_status', 'paid')
            ->whereIn('status', ['processing', 'handed_to_shipping', 'paid_stock_issue'])
            ->latest()->limit(10)->get();

        $isManager = $user->is_super_admin || $user->hasRole('admin');
        $lines = $orders->map(fn (Order $order) =>
            $order->order_number.' | '.$order->customer_name.' | '.$order->status.($isManager ? ' | '.number_format($order->total).' تومان' : '')
        );
        $buttons = $orders->map(fn (Order $order) => [[
            'text' => 'جزئیات '.$order->order_number,
            'callback_data' => 'orders.detail.'.$order->id,
        ]])->all();

        $bot->sendMessage($chatId, $lines->isEmpty() ? 'سفارش آماده‌سازی یا ارسال در صف وجود ندارد.' : "سفارش‌های عملیاتی (جدیدترین ابتدا):\n".implode("\n", $lines->all()), $buttons ? ['inline_keyboard' => $buttons] : []);
    }

    public function detail(BaleBotService $bot, User $user, string|int $chatId, int $orderId): void
    {
        abort_unless($user->hasPermission('orders.view'), 403);
        $order = Order::with('items')->findOrFail($orderId);
        $isManager = $user->is_super_admin || $user->hasRole('admin');
        $lines = $order->items->map(function ($item) use ($isManager) {
            $line = $item->product_name.($item->variant_name ? ' · '.$item->variant_name : '').' × '.$item->quantity;
            if ($isManager) $line .= ' | '.number_format($item->line_total).' تومان';
            return $line;
        });

        $message = "📦 سفارش {$order->order_number}\nمشتری: {$order->customer_name}\nموبایل: ".($order->recipient_mobile ?: $order->mobile ?: 'ثبت نشده')
            ."\nآدرس: ".($order->shipping_address ?: 'ثبت نشده')
            ."\nکد پستی: ".($order->postal_code ?: 'ثبت نشده')
            ."\nشرکت ارسال: ".($order->shipping_carrier ?: 'ثبت نشده')
            ."\nکد رهگیری: ".($order->tracking_code ?: 'ثبت نشده')
            ."\nوضعیت: {$order->status}\nاقلام:\n".implode("\n", $lines->all());
        if ($isManager) $message .= "\nمبلغ کل: ".number_format($order->total)." تومان";

        $buttons = [];
        if ($order->payment_status === 'paid' && $order->status === 'paid_stock_issue' && !$order->stock_deducted_at && $user->hasPermission('inventory.manage')) {
            $buttons[] = [['text' => '🔄 تلاش مجدد کسر موجودی', 'callback_data' => 'orders.stock.retry.'.$order->id]];
        }

        foreach ($this->allowedNextStatuses($order) as $status => $label) {
            if ($user->hasPermission('orders.manage')) {
                $buttons[] = [['text' => $label, 'callback_data' => 'orders.status.'.$order->id.'.'.$status]];
            }
        }
        $bot->sendMessage($chatId, $message, $buttons ? ['inline_keyboard' => $buttons] : []);
    }

    public function updateStatus(BaleBotService $bot, User $user, string|int $chatId, int $orderId, string $status, SmsService $sms, ?string $shippingCarrier = null, ?string $trackingCode = null): void
    {
        abort_unless($user->hasPermission('orders.manage'), 403);

        if ($status === 'shipped' && (!$shippingCarrier || !$trackingCode)) {
            $this->promptShipmentDetails($bot, $user, $chatId, $orderId);
            return;
        }

        $order = DB::transaction(function () use ($user, $orderId, $status, $shippingCarrier, $trackingCode) {
            $locked = Order::whereKey($orderId)->lockForUpdate()->firstOrFail();
            abort_unless($locked->payment_status === 'paid' && $locked->stock_deducted_at, 409);
            $allowed = $this->allowedNextStatuses($locked);
            abort_unless(array_key_exists($status, $allowed), 422, 'این تغییر وضعیت در مرحله فعلی مجاز نیست.');

            $previous = $locked->status;
            $changes = ['status' => $status];
            if ($status === 'shipped') {
                $changes['shipped_at'] = $locked->shipped_at ?: now();
                $changes['shipping_carrier'] = $shippingCarrier;
                $changes['tracking_code'] = $trackingCode;
            }
            if ($status === 'delivered') $changes['delivered_at'] = $locked->delivered_at ?: now();
            $locked->update($changes);

            if ($previous !== $status) {
                OrderStatusHistory::create([
                    'order_id' => $locked->id,
                    'admin_user_id' => $user->id,
                    'from_status' => $previous,
                    'to_status' => $status,
                    'actor_type' => 'admin',
                    'note' => 'وضعیت سفارش از ربات بله تغییر کرد.',
                ]);
            }
            return $locked->fresh();
        });

        if ($status === 'processing') $sms->sendProcessingUpdateOnce($order);
        if ($status === 'handed_to_shipping') $sms->sendShippingHandoffOnce($order);
        if ($status === 'shipped') $sms->sendShipmentUpdateOnce($order);
        if ($status === 'delivered') $sms->sendDeliveryUpdateOnce($order);

        $bot->sendMessage($chatId, 'وضعیت سفارش '.$order->order_number.' به «'.$status.'» تغییر کرد. ✅');
        $this->detail($bot, $user, $chatId, $order->id);
    }

    private function promptShipmentDetails(BaleBotService $bot, User $user, string|int $chatId, int $orderId): void
    {
        $order = Order::findOrFail($orderId);
        abort_unless(
            $order->payment_status === 'paid'
            && $order->stock_deducted_at
            && array_key_exists('shipped', $this->allowedNextStatuses($order)),
            409,
            'این سفارش در مرحله ثبت ارسال نیست.'
        );

        DB::table('bale_subscribers')->where('bale_user_id', (string) $user->bale_user_id)->update([
            'conversation_state' => 'orders.shipment',
            'conversation_data' => json_encode(['order_id' => $order->id], JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);

        $bot->sendMessage($chatId, "برای ثبت ارسال سفارش {$order->order_number}، نام شرکت ارسال و کد رهگیری را با علامت | جدا کن.\nمثال: پست | 123456789", [
            'inline_keyboard' => [[['text' => '❌ لغو', 'callback_data' => 'conversation.cancel']]],
        ]);
    }

    public function handleShipmentInput(BaleBotService $bot, User $user, string|int $chatId, string $text, SmsService $sms): void
    {
        abort_unless($user->hasPermission('orders.manage'), 403);

        $subscriber = DB::table('bale_subscribers')->where('bale_user_id', (string) $user->bale_user_id)->first();
        abort_unless($subscriber && $subscriber->conversation_state === 'orders.shipment', 409);

        $data = (array) json_decode($subscriber->conversation_data ?: '{}', true);
        $orderId = (int) ($data['order_id'] ?? 0);
        abort_unless($orderId > 0, 409);

        $parts = explode('|', $text, 2);
        $carrier = trim($parts[0] ?? '');
        $tracking = trim($parts[1] ?? '');

        if ($carrier === '' || $tracking === '' || strlen($carrier) > 100 || strlen($tracking) > 120) {
            $bot->sendMessage($chatId, 'اطلاعات کامل یا معتبر نیست. دوباره با قالب «شرکت ارسال | کد رهگیری» بفرست.\nمثال: پست | 123456789', [
                'inline_keyboard' => [[['text' => '❌ لغو', 'callback_data' => 'conversation.cancel']]],
            ]);
            return;
        }

        $this->updateStatus($bot, $user, $chatId, $orderId, 'shipped', $sms, $carrier, $tracking);

        DB::table('bale_subscribers')->where('bale_user_id', (string) $user->bale_user_id)->update([
            'conversation_state' => null,
            'conversation_data' => null,
            'updated_at' => now(),
        ]);
    }

    public function retryStock(BaleBotService $bot, User $user, string|int $chatId, int $orderId, OrderFulfillmentService $fulfillment, StockReservationService $reservations, SmsService $sms): void
    {
        abort_unless($user->hasPermission('inventory.manage'), 403);

        $order = Order::findOrFail($orderId);
        abort_unless(
            $order->payment_status === 'paid'
            && $order->status === 'paid_stock_issue'
            && !$order->stock_deducted_at,
            409,
            'این سفارش در وضعیت نیازمند تطبیق موجودی نیست.'
        );

        try {
            $deducted = DB::transaction(function () use ($orderId, $reservations, $fulfillment) {
                $locked = Order::whereKey($orderId)->lockForUpdate()->firstOrFail();
                abort_unless(
                    $locked->payment_status === 'paid'
                    && $locked->status === 'paid_stock_issue'
                    && !$locked->stock_deducted_at,
                    409,
                    'وضعیت سفارش تغییر کرده است؛ جزئیات را دوباره بررسی کن.'
                );

                $reservations->reserveForOrder($locked);

                return $fulfillment->deductStock($locked);
            });
        } catch (RuntimeException $exception) {
            $reservations->releaseForOrder($order);
            $bot->sendMessage($chatId, 'کسر موجودی سفارش '.$order->order_number.' انجام نشد: '.$exception->getMessage());
            $this->detail($bot, $user, $chatId, $orderId);
            return;
        }

        if (!$deducted) {
            $bot->sendMessage($chatId, 'موجودی سفارش '.$order->order_number.' هنوز قابل تطبیق نیست. وضعیت سفارش برای بررسی مدیر حفظ شد.');
            $this->detail($bot, $user, $chatId, $orderId);
            return;
        }

        $fresh = $order->fresh();
        $sms->sendOrderPaidOnce($fresh);
        $sms->sendProcessingUpdateOnce($fresh);

        $bot->sendMessage($chatId, 'موجودی سفارش '.$fresh->order_number.' با موفقیت کسر شد و سفارش به مرحله آماده‌سازی برگشت. ✅');
        $this->detail($bot, $user, $chatId, $orderId);
    }

    private function allowedNextStatuses(Order $order): array
    {
        if (in_array($order->status, ['cancelled', 'refund_required', 'paid_stock_issue'], true)) return [];
        return match ($order->status) {
            'pending' => ['processing' => 'شروع بسته‌بندی'],
            'processing' => $order->shipping_method === 'pickup'
                ? ['delivered' => 'تحویل حضوری انجام شد']
                : ['handed_to_shipping' => 'تحویل واحد ارسال'],
            'handed_to_shipping' => ['shipped' => 'ثبت ارسال مرسوله'],
            'shipped' => ['delivered' => 'ثبت تحویل سفارش'],
            default => [],
        };
    }
}
