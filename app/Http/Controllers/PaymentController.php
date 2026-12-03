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
use Illuminate\Support\Facades\Log;

class PaymentController extends Controller
{
    private function result(
        ?Order $order = null,
        string $status = 'error',
        string $message = '',
        ?string $referenceId = null
    ) {
        return response()->view('payment.result', [
            'order' => $order,
            'resultStatus' => $status,
            'resultMessage' => $message,
            'referenceId' => $referenceId,
            'receiptUrl' => $order
                ? URL::temporarySignedRoute(
                    'orders.receipt',
                    now()->addDay(),
                    ['order' => $order->order_number]
                )
                : null,
            'retryUrl' => $order
                && $order->payment_status === 'unpaid'
                && $order->status === 'pending'
                    ? URL::temporarySignedRoute(
                        'orders.guest-retry',
                        now()->addDay(),
                        ['order' => $order->order_number]
                    )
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
        Log::info('PAYMENT CALLBACK: بازگشت از درگاه دریافت شد', [
            'authority_exists' => $request->filled('Authority'),
            'gateway_status' => $request->query('Status'),
        ]);

        $authority = (string) $request->query('Authority', '');
        $status = (string) $request->query('Status', '');

        $order = Order::where('payment_authority', $authority)->first();

        if (!$order || $authority === '') {
            Log::warning('PAYMENT CALLBACK: سفارش متناظر با Authority پیدا نشد');

            return $this->result(
                null,
                'error',
                'اطلاعات سفارش برای بررسی این پرداخت پیدا نشد. اگر مبلغی از حساب شما کسر شده، با پشتیبانی فروشگاه تماس بگیرید.'
            );
        }

        Log::info('PAYMENT CALLBACK: سفارش متناظر پیدا شد', [
            'order_number' => $order->order_number,
            'payment_status' => $order->payment_status,
            'order_status' => $order->status,
        ]);

        if (strtoupper($status) !== 'OK') {
            Log::warning('PAYMENT CALLBACK: پرداخت توسط درگاه لغو یا ناموفق اعلام شد', [
                'order_number' => $order->order_number,
                'gateway_status' => $status,
            ]);

            $alreadyPaid = DB::transaction(function () use (
                $order,
                $reservations,
                $authority
            ) {
                $locked = Order::whereKey($order->id)
                    ->lockForUpdate()
                    ->first();

                if (!$locked) {
                    return false;
                }

                if (
                    $locked->payment_status === 'paid'
                    || $locked->payment_status === 'refunded'
                ) {
                    return true;
                }

                if ($locked->payment_authority === $authority) {
                    $reservations->releaseForOrder($locked);
                    $locked->update(['payment_authority' => null]);
                }

                return false;
            });

            if ($alreadyPaid) {
                Log::info('PAYMENT CALLBACK: سفارش قبلاً پرداخت شده است', [
                    'order_number' => $order->order_number,
                ]);

                $order->refresh();

                return $this->result(
                    $order,
                    'success',
                    'پرداخت این سفارش قبلاً با موفقیت تأیید شده است.',
                    $order->payment_ref_id
                );
            }

            Log::info('PAYMENT CALLBACK: رزرو موجودی سفارش آزاد شد', [
                'order_number' => $order->order_number,
            ]);

            return $this->result(
                $order->fresh(),
                'cancelled',
                'پرداخت توسط شما لغو شد یا درگاه آن را ناموفق اعلام کرد. مبلغی بابت این تلاش ثبت نشده است؛ در صورت کسر وجه، با پشتیبانی تماس بگیرید.'
            );
        }

        try {
            $verifiedData = null;

            if (!in_array($order->payment_status, ['paid', 'refunded'], true)) {
                Log::info('PAYMENT CALLBACK: شروع تأیید پرداخت با API زرین‌پال', [
                    'order_number' => $order->order_number,
                ]);

                $verifiedData = $gateway->verify($order);

                if ($verifiedData === null) {
                    Log::warning('PAYMENT CALLBACK: تأیید پرداخت ناموفق بود', [
                        'order_number' => $order->order_number,
                    ]);

                    DB::transaction(function () use (
                        $order,
                        $reservations,
                        $authority
                    ) {
                        $locked = Order::whereKey($order->id)
                            ->lockForUpdate()
                            ->first();

                        if (
                            $locked
                            && $locked->payment_status !== 'paid'
                            && $locked->payment_authority === $authority
                        ) {
                            $reservations->releaseForOrder($locked);
                            $locked->update(['payment_authority' => null]);
                        }
                    });

                    return $this->result(
                        $order->fresh(),
                        'error',
                        'درگاه پرداخت را تأیید نکرد. می‌توانید از طریق پیگیری سفارش، وضعیت آن را بررسی کنید.'
                    );
                }

                Log::info('PAYMENT CALLBACK: تأیید پرداخت از API موفق بود', [
                    'order_number' => $order->order_number,
                    'gateway_code' => $verifiedData['code'] ?? null,
                ]);

            } else {
                Log::info('PAYMENT CALLBACK: سفارش قبلاً پرداخت شده؛ تأیید مجدد انجام نشد', [
                    'order_number' => $order->order_number,
                ]);
            }

            Log::info('PAYMENT CALLBACK: شروع ثبت نهایی وضعیت پرداخت در دیتابیس', [
                'order_number' => $order->order_number,
            ]);

            $settlement = DB::transaction(function () use (
                $order,
                $verifiedData
            ) {
                $locked = Order::whereKey($order->id)
                    ->lockForUpdate()
                    ->firstOrFail();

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

                    if (
                        isset($changes['status'])
                        && $changes['status'] !== $previousStatus
                    ) {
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
                    'paid' => in_array(
                        $locked->payment_status,
                        ['paid', 'refunded'],
                        true
                    ),
                    'payment_status' => $locked->payment_status,
                    'reference_id' => $locked->payment_ref_id,
                ];
            });

            Log::info('PAYMENT CALLBACK: نتیجه ثبت نهایی پرداخت', [
                'order_number' => $order->order_number,
                'paid' => $settlement['paid'],
                'payment_status' => $settlement['payment_status'],
                'order_status' => $settlement['status'],
            ]);

            $order->refresh();

            if (!$settlement['paid']) {
                Log::error('PAYMENT CALLBACK: وضعیت پرداخت نهایی نشده است', [
                    'order_number' => $order->order_number,
                ]);

                return $this->result(
                    $order,
                    'error',
                    'وضعیت پرداخت هنوز نهایی نشده است. لطفاً با پشتیبانی تماس بگیرید.'
                );
            }

            if ($settlement['payment_status'] === 'refunded') {
                Log::info('PAYMENT CALLBACK: سفارش قبلاً بازپرداخت شده است', [
                    'order_number' => $order->order_number,
                ]);

                return $this->result(
                    $order,
                    'refunded',
                    'این سفارش قبلاً بازپرداخت شده است.',
                    $settlement['reference_id']
                );
            }

            if ($settlement['status'] === 'refund_required') {
                Log::warning('PAYMENT CALLBACK: پرداخت موفق اما سفارش لغوشده است', [
                    'order_number' => $order->order_number,
                ]);

                return $this->result(
                    $order,
                    'warning',
                    'پرداخت موفق بود؛ اما سفارش قبلاً لغو شده است. بازپرداخت وجه نیازمند بررسی پشتیبانی است.',
                    $settlement['reference_id']
                );
            }

            Log::info('PAYMENT CALLBACK: شروع ارسال پیامک پرداخت موفق', [
                'order_number' => $order->order_number,
            ]);

            $sms->sendOrderPaidOnce($order->fresh());

            Log::info('PAYMENT CALLBACK: اجرای کسر موجودی سفارش', [
                'order_number' => $order->order_number,
            ]);

            if (!$fulfillment->deductStock($order->fresh())) {
                Log::error('PAYMENT CALLBACK: کسر موجودی ناموفق بود', [
                    'order_number' => $order->order_number,
                ]);

                return $this->result(
                    $order->fresh(),
                    'warning',
                    'پرداخت با موفقیت تأیید شد؛ اما ثبت نهایی موجودی نیازمند بررسی پشتیبانی است. شماره سفارش را نگه دارید.',
                    $settlement['reference_id']
                );
            }

            Log::info('PAYMENT CALLBACK: کسر موجودی موفق بود', [
                'order_number' => $order->order_number,
            ]);

            if ($settlement['status'] === 'processing') {
                Log::info('PAYMENT CALLBACK: ارسال پیامک آماده‌سازی سفارش', [
                    'order_number' => $order->order_number,
                ]);

                $sms->sendProcessingUpdateOnce($order->fresh());
            }

            session()->forget('cart');

            Log::info('PAYMENT CALLBACK: سبد خرید پاک شد و پرداخت با موفقیت پایان یافت', [
                'order_number' => $order->order_number,
            ]);

            return $this->result(
                $order->fresh(),
                'success',
                'پرداخت با موفقیت تأیید شد و سفارش شما ثبت نهایی گردید.',
                $settlement['reference_id']
            );

        } catch (\Throwable $e) {
            Log::error('PAYMENT CALLBACK: خطای غیرمنتظره هنگام پردازش بازگشت درگاه', [
                'order_number' => $order->order_number,
                'exception' => get_class($e),
                'message' => $e->getMessage(),
            ]);

            report($e);

            return $this->result(
                $order->fresh(),
                'error',
                'بررسی پرداخت با خطا روبه‌رو شد. اگر مبلغی از حساب شما کسر شده، شماره سفارش را برای پیگیری نزد خود نگه دارید.'
            );
        }
    }
}