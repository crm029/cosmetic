<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\PosSale;
use App\Models\User;
use RuntimeException;

class PosOrderSyncService
{
    public function generateNumber(): string
    {
        for ($attempt = 0; $attempt < 50; $attempt++) {
            $number = (string) random_int(10000000, 99999999);
            if (!Order::where('order_number', $number)->exists()
                && !PosSale::where('receipt_number', $number)->exists()) {
                return $number;
            }
        }

        throw new RuntimeException('ساخت شماره فاکتور عددی و یکتا ممکن نشد؛ دوباره تلاش کنید.');
    }

    public function createOrder(PosSale $sale, User $seller, string $note): Order
    {
        $sale->loadMissing('items');
        $number = (string) $sale->receipt_number;

        $order = Order::create([
            'user_id' => null,
            'seller_user_id' => $seller->id,
            'order_number' => $number,
            'customer_name' => $sale->customer_name ?: 'مشتری حضوری',
            'recipient_name' => $sale->customer_name ?: 'مشتری حضوری',
            'mobile' => $sale->customer_mobile ?: 'ثبت نشده',
            'recipient_mobile' => $sale->customer_mobile ?: 'ثبت نشده',
            'recipient_is_customer' => true,
            'email' => null,
            'shipping_method' => 'pickup',
            'pickup_business_unit_id' => $sale->business_unit_id,
            'shipping_address' => 'فروش حضوری',
            'postal_code' => null,
            'subtotal' => $sale->subtotal,
            'shipping_amount' => 0,
            'discount_amount' => $sale->discount_amount,
            'total' => $sale->total,
            'status' => 'delivered',
            'payment_status' => 'paid',
            'payment_method' => $sale->payment_method,
            'payment_channel' => 'in_person',
            'paid_at' => $sale->created_at ?: now(),
            'delivered_at' => $sale->created_at ?: now(),
            'stock_deducted_at' => now(),
            'notes' => $note,
        ]);

        foreach ($sale->items as $item) {
            OrderItem::create([
                'order_id' => $order->id,
                'product_id' => $item->product_id,
                'product_variant_id' => $item->product_variant_id,
                'product_name' => $item->product_name,
                'variant_name' => $item->variant_name,
                'variant_sku' => $item->sku,
                'unit_price' => $item->unit_price,
                'quantity' => $item->quantity,
                'line_total' => $item->line_total,
            ]);
        }

        OrderStatusHistory::create([
            'order_id' => $order->id,
            'admin_user_id' => $seller->id,
            'from_status' => null,
            'to_status' => 'delivered',
            'actor_type' => 'admin',
            'note' => $note,
        ]);

        return $order;
    }
}
