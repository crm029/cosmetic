<?php

namespace App\Http\Controllers;

use App\Models\AdminAuditLog;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Services\OrderFulfillmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CardTransferController extends Controller
{
    public function upload(Request $request, Order $order)
    {
        abort_unless($order->payment_method === 'card_to_card', 404);
        abort_unless($order->payment_status === 'unpaid' && $order->status !== 'cancelled', 409);

        $data = $request->validate([
            'receipt' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ]);

        abort_if($order->receipt_status === 'pending', 409, 'رسید این سفارش در حال بررسی است.');

        $file = $data['receipt'];
        $path = $file->storeAs(
            'payment-receipts/'.$order->id,
            Str::uuid()->toString().'.'.strtolower($file->getClientOriginalExtension()),
            'local'
        );

        try {
            DB::transaction(function () use ($request, $order, $path) {
                $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
                abort_unless(
                    $locked->payment_method === 'card_to_card'
                    && $locked->payment_status === 'unpaid'
                    && $locked->status !== 'cancelled',
                    409
                );
                abort_if($locked->receipt_status === 'pending', 409, 'رسید این سفارش در حال بررسی است.');

                $oldPath = $locked->receipt_path;
                $locked->update([
                    'receipt_path' => $path,
                    'receipt_status' => 'pending',
                    'receipt_reviewed_by' => null,
                    'receipt_reviewed_at' => null,
                    'receipt_review_note' => null,
                ]);

                if ($oldPath) {
                    Storage::disk('local')->delete($oldPath);
                }

                AdminAuditLog::create([
                    'user_id' => $locked->user_id,
                    'source' => 'web',
                    'action' => 'payment_receipt.uploaded',
                    'subject_type' => Order::class,
                    'subject_id' => $locked->id,
                    'metadata' => ['order_number' => $locked->order_number],
                    'ip_address' => $request->ip(),
                ]);
            });
        } catch (\Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw $exception;
        }

        app(\App\Services\Bale\BaleNotificationService::class)->notifyReceiptUploaded($order->fresh());

        return back()->with('success', 'رسید دریافت شد و پس از بررسی کارشناسان نتیجه اعلام می‌شود.');
    }

    public function download(Order $order)
    {
        abort_unless(
            $order->payment_method === 'card_to_card'
            && $order->receipt_path
            && Storage::disk('local')->exists($order->receipt_path),
            404
        );

        return Storage::disk('local')->download(
            $order->receipt_path,
            'receipt-'.$order->order_number.'.'.pathinfo($order->receipt_path, PATHINFO_EXTENSION)
        );
    }

    public function previewForBale(Order $order)
    {
        abort_unless(
            $order->payment_method === 'card_to_card'
            && $order->receipt_path
            && $order->receipt_status === 'pending'
            && Storage::disk('local')->exists($order->receipt_path),
            404
        );

        $mime = Storage::disk('local')->mimeType($order->receipt_path) ?: 'application/octet-stream';
        abort_unless(in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], true), 404);

        return response()->file(Storage::disk('local')->path($order->receipt_path), [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function review(Request $request, Order $order, OrderFulfillmentService $fulfillment)
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);

        return DB::transaction(function () use ($request, $order, $data, $fulfillment) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            abort_unless($locked->payment_method === 'card_to_card', 422);
            abort_unless(
                $locked->payment_status === 'unpaid'
                && $locked->receipt_path
                && $locked->receipt_status === 'pending',
                409
            );

            $approved = $data['decision'] === 'approve';
            $locked->update([
                'receipt_status' => $approved ? 'approved' : 'rejected',
                'receipt_reviewed_by' => $request->user()->id,
                'receipt_reviewed_at' => now(),
                'receipt_review_note' => $data['note'] ?? null,
                ...($approved ? ['payment_status' => 'paid', 'paid_at' => now()] : []),
            ]);

            if ($approved) {
                OrderStatusHistory::create([
                    'order_id' => $locked->id,
                    'from_status' => $locked->status,
                    'to_status' => $locked->status,
                    'actor_type' => 'admin',
                    'admin_user_id' => $request->user()->id,
                    'note' => 'رسید کارت‌به‌کارت بررسی و پرداخت تأیید شد.',
                ]);

                $fulfillment->deductStock($locked->fresh());
                $orderId = $locked->id;
                DB::afterCommit(function () use ($orderId) {
                    $fresh = Order::with('user')->find($orderId);
                    if (!$fresh) return;
                    $sms = app(\App\Services\SmsService::class);
                    $sms->sendOrderPaidOnce($fresh);
                    $sms->sendProcessingUpdateOnce($fresh);
                });
            } else {
                $orderId = $locked->id;
                $reason = $data['note'] ?? 'بدون توضیح';
                DB::afterCommit(function () use ($orderId, $reason) {
                    $fresh = Order::with('user')->find($orderId);
                    if (!$fresh) return;
                    app(\App\Services\NotificationDispatcher::class)->dispatch(
                        $fresh->user,
                        $fresh->recipient_mobile ?: $fresh->mobile,
                        'order:'.$fresh->id.':receipt-rejected:'.optional($fresh->receipt_reviewed_at)->timestamp,
                        'رسید پرداخت سفارش '.$fresh->order_number.' تأیید نشد. دلیل: '.$reason,
                        false,
                        'bale',
                        $fresh->recipient_mobile ?: $fresh->mobile
                    );
                });
            }

            AdminAuditLog::create([
                'user_id' => $request->user()->id,
                'source' => 'web',
                'action' => $approved ? 'payment_receipt.approved' : 'payment_receipt.rejected',
                'subject_type' => Order::class,
                'subject_id' => $locked->id,
                'metadata' => [
                    'order_number' => $locked->order_number,
                    'note' => $data['note'] ?? null,
                ],
                'ip_address' => $request->ip(),
            ]);

            return redirect()->route('admin.orders.show', $locked)
                ->with('success', $approved ? 'پرداخت تأیید شد.' : 'رسید رد شد.');
        });
    }
}
