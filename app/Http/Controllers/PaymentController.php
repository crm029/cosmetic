<?php
namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Services\ZarinpalService;
use App\Services\SmsService;
use App\Services\OrderFulfillmentService;
use App\Services\StockReservationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

class PaymentController extends Controller
{
    private function result(?Order $order = null, string $status = 'error', string $message = '', ?string $referenceId = null)
    {
        return response()->view('payment.result', [
            'order' => $order,
            'resultStatus' => $status,
            'resultMessage' => $message,
            'referenceId' => $referenceId,
            'receiptUrl' => $order ? URL::temporarySignedRoute('orders.receipt', now()->addDay(), ['order' => $order->order_number]) : null,
            'retryUrl' => $order && $order->payment_status === 'unpaid' && $order->status === 'pending'
                ? URL::temporarySignedRoute('orders.guest-retry', now()->addDay(), ['order' => $order->order_number])
                : null,
            'seoTitle' => 'نتیجه پرداخت | طاها کازمتیک',
            'seoDescription' => 'مشاهده نتیجه پرداخت و وضعیت سفارش در طاها کازمتیک.',
            'noIndex' => true,
            'canonicalUrl' => route('payment.callback'),
            'socialImage' => null,
        ]);
    }

    public function callback(
        Request $request,
        ZarinpalService $gateway,
        SmsService $sms,
        OrderFulfillmentService $fulfillment,
        StockReservationService $reservations
    ) {
        $authority = (string) $request->query('Authority', '');
        $status = (string) $request->query('Status', '');
        $order = Order::where('payment_authority', $authority)->first();

        if (!$order || $authority === '') {
            return $this->result(null, 'error', 'اطلاعات سفارش برای بررسی این پرداخت پیدا نشد. اگر مبلغی از حساب شما کسر شده، با پشتیبانی فروشگاه تماس بگیرید.');
        }

        if (strtoupper($status) !== 'OK') {
            $alreadyPaid = DB::transaction(function () use ($order, $reservations, $authority) {
                $locked = Order::whereKey($order->id)->lockForUpdate()->first();
                if (!$locked) return false;
                if ($locked->payment_status === 'paid' || $locked->payment_status === 'refunded') return true;
                if ($locked->payment_authority === $authority) {
                    $reservations->releaseForOrder($locked);
                    $locked->update(['payment_authority' => null]);
                }
                return false;
            });

            if ($alreadyPaid) {
                $order->refresh();
                return $this->result($order, 'success', 'پرداخت این سفارش قبلاً با موفقیت تأیید شده است.', $order->payment_ref_id);
            }

            return $this->result($order->fresh(), 'cancelled', 'پرداخت توسط شما لغو شد یا درگاه آن را ناموفق اعلام کرد. مبلغی بابت این تلاش ثبت نشده است؛ در صورت کسر وجه، با پشتیبانی تماس بگیرید.');
        }

        try {
            $verifiedData = null;
            if (!in_array($order->payment_status, ['paid', 'refunded'], true)) {
                $verifiedData = $gateway->verify($order);
                if ($verifiedData === null) {
                    DB::transaction(function () use ($order, $reservations, $authority) {
                        $locked = Order::whereKey($order->id)->lockForUpdate()->first();
                        if ($locked && $locked->payment_status !== 'paid' && $locked->payment_authority === $authority) {
                            $reservations->releaseForOrder($locked);
                            $locked->update(['payment_authority' => null]);
                        }
                    });

                    return $this->result($order->fresh(), 'error', 'درگاه پرداخت را تأیید نکرد. می‌توانید از طریق پیگیری سفارش، وضعیت آن را بررسی کنید.');
                }
            }

            $settlement = DB::transaction(function () use ($order, $verifiedData) {
                $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

                if (!in_array($locked->payment_status, ['paid', 'refunded'], true)) {
                    $previousStatus = $locked->status;
                    $changes = [
                        'payment_status' => 'paid',
                        'payment_ref_id' => (string) ($verifiedData['ref_id'] ?? ''),
                        'paid_at' => $locked->paid_at ?? now(),
                    ];

                    if ($locked->status === 'cancelled') {
                        $changes['status'] = 'refund_required';
                    } elseif ($locked->status === 'pending') {
                        $changes['status'] = 'processing';
                    }

                    $locked->update($changes);

                    if (isset($changes['status']) && $changes['status'] !== $previousStatus) {
                        OrderStatusHistory::create([
                            'order_id' => $locked->id,
                            'from_status' => $previousStatus,
                            'to_status' => $changes['status'],
                            'actor_type' => 'payment_gateway',
                            'note' => 'وضعیت سفارش پس از تأیید پرداخت توسط درگاه به‌روزرسانی شد.',
                        ]);
                    }
                }

                $locked->refresh();

                return [
                    'status' => $locked->status,
                    'paid' => in_array($locked->payment_status, ['paid', 'refunded'], true),
                    'payment_status' => $locked->payment_status,
                    'reference_id' => $locked->payment_ref_id,
                ];
            });

            $order->refresh();

            if (!$settlement['paid']) {
                return $this->result($order, 'error', 'وضعیت پرداخت هنوز نهایی نشده است. لطفاً با پشتیبانی تماس بگیرید.');
            }

            if ($settlement['payment_status'] === 'refunded') {
                return $this->result($order, 'refunded', 'این سفارش قبلاً بازپرداخت شده است.', $settlement['reference_id']);
            }

            if ($settlement['status'] === 'refund_required') {
                return $this->result($order, 'warning', 'پرداخت موفق بود؛ اما سفارش قبلاً لغو شده است. بازپرداخت وجه نیازمند بررسی پشتیبانی است.', $settlement['reference_id']);
            }

            $sms->sendOrderPaidOnce($order->fresh());

            if (!$fulfillment->deductStock($order->fresh())) {
                return $this->result($order->fresh(), 'warning', 'پرداخت با موفقیت تأیید شد؛ اما ثبت نهایی موجودی نیازمند بررسی پشتیبانی است. شماره سفارش را نگه دارید.', $settlement['reference_id']);
            }

            if ($settlement['status'] === 'processing') {
                $sms->sendProcessingUpdateOnce($order->fresh());
            }

            session()->forget('cart');

            return $this->result($order->fresh(), 'success', 'پرداخت با موفقیت تأیید شد و سفارش شما ثبت نهایی گردید.', $settlement['reference_id']);
        } catch (\Throwable $e) {
            report($e);

            return $this->result(
                $order->fresh(),
                'error',
                'بررسی پرداخت با خطا روبه‌رو شد. اگر مبلغی از حساب شما کسر شده، شماره سفارش را برای پیگیری نزد خود نگه دارید.'
            );
        }
    }
}
