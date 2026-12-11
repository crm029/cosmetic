<?php

namespace App\Services\Bale;

use App\Models\AdminAuditLog;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\User;
use App\Services\BaleBotService;
use App\Services\OrderFulfillmentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

class BaleReceiptService
{
    public function pending(BaleBotService $bot, User $user, string|int $chatId): void
    {
        abort_unless($user->hasPermission('receipts.review'), 403);
        $orders = Order::where('payment_method', 'card_to_card')
            ->where('payment_status', 'unpaid')
            ->where('receipt_status', 'pending')
            ->latest()->limit(10)->get();

        if ($orders->isEmpty()) {
            $bot->sendMessage($chatId, 'رسید پرداختی در صف بررسی وجود ندارد.');
            return;
        }

        foreach ($orders as $order) {
            $url = URL::temporarySignedRoute('bale.receipt.preview', now()->addMinutes(10), ['order' => $order->id]);
            $caption = "رسید سفارش {$order->order_number}\nمشتری: {$order->customer_name}\nمبلغ: ".number_format($order->total)." تومان";
            $extension = strtolower(pathinfo((string) $order->receipt_path, PATHINFO_EXTENSION));
            if ($extension === 'pdf') {
                $bot->sendMessage($chatId, $caption."\nمشاهده رسید PDF: {$url}");
            } elseif ($order->receipt_path && Storage::disk('local')->exists($order->receipt_path)) {
                $bot->sendPhoto($chatId, $url, $caption);
            } else {
                $bot->sendMessage($chatId, $caption."\nفایل رسید در دسترس نیست.");
            }

            $bot->sendMessage($chatId, 'نتیجه بررسی رسید سفارش '.$order->order_number.' را انتخاب کن:', [
                'inline_keyboard' => [
                    [['text' => '✅ تأیید پرداخت', 'callback_data' => 'receipts.approve.'.$order->id]],
                    [['text' => '❌ رد رسید', 'callback_data' => 'receipts.reject.'.$order->id]],
                ],
            ]);
        }
    }

    public function reviewFromBale(BaleBotService $bot, User $user, string|int $chatId, int $orderId, string $decision, OrderFulfillmentService $fulfillment): void
    {
        abort_unless($user->hasPermission('receipts.review'), 403);
        abort_unless(in_array($decision, ['approve', 'reject'], true), 422);

        $result = DB::transaction(function () use ($user, $orderId, $decision, $fulfillment) {
            $locked = Order::whereKey($orderId)->lockForUpdate()->firstOrFail();
            abort_unless(
                $locked->payment_method === 'card_to_card'
                && $locked->payment_status === 'unpaid'
                && $locked->receipt_path
                && $locked->receipt_status === 'pending',
                409
            );

            $approved = $decision === 'approve';
            $locked->update([
                'receipt_status' => $approved ? 'approved' : 'rejected',
                'receipt_reviewed_by' => $user->id,
                'receipt_reviewed_at' => now(),
                'receipt_review_note' => $approved ? 'رسید از طریق ربات بله تأیید شد.' : 'رسید از طریق ربات بله رد شد.',
                ...($approved ? ['payment_status' => 'paid', 'paid_at' => now()] : []),
            ]);

            $stockDeducted = null;
            if ($approved) {
                OrderStatusHistory::create([
                    'order_id' => $locked->id,
                    'from_status' => $locked->status,
                    'to_status' => $locked->status,
                    'actor_type' => 'admin',
                    'admin_user_id' => $user->id,
                    'note' => 'رسید کارت‌به‌کارت از طریق بله بررسی و پرداخت تأیید شد.',
                ]);
                $stockDeducted = $fulfillment->deductStock($locked->fresh());
            }

            AdminAuditLog::create([
                'user_id' => $user->id,
                'source' => 'bale',
                'action' => $approved ? 'payment_receipt.approved' : 'payment_receipt.rejected',
                'subject_type' => Order::class,
                'subject_id' => $locked->id,
                'metadata' => [
                    'order_number' => $locked->order_number,
                    'decision' => $decision,
                    'stock_deducted' => $stockDeducted,
                ],
            ]);

            return [
                'order' => $locked->fresh(),
                'stock_deducted' => $stockDeducted,
            ];
        });

        $order = $result['order'];

        if ($decision === 'approve' && !$result['stock_deducted']) {
            $reason = $order->status === 'refund_required'
                ? 'سفارش قبلاً لغو شده و باید بازپرداخت آن بررسی شود.'
                : 'کسر موجودی انجام نشد و سفارش برای بررسی مدیر علامت‌گذاری شد.';

            $bot->sendMessage($chatId, 'پرداخت سفارش '.$order->order_number.' تأیید شد، اما سفارش برای آماده‌سازی ارسال نشد. '.$reason);
            return;
        }

        $bot->sendMessage($chatId, $decision === 'approve'
            ? 'پرداخت سفارش '.$order->order_number.' تأیید شد و سفارش برای آماده‌سازی ارسال شد. ✅'
            : 'رسید سفارش '.$order->order_number.' رد شد. ❌');
    }
}
