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

class CardTransferController extends Controller
{
    public function upload(Request $request, Order $order)
    {
        abort_unless($order->payment_method === 'card_to_card' && $order->payment_status === 'unpaid', 404);
        abort_if($order->status !== 'pending', 409);
        $data = $request->validate([
            'receipt' => ['required','file','mimes:jpg,jpeg,png,webp,pdf','max:5120'],
        ]);
        $path = $data['receipt']->storeAs(
            'payment-receipts',
            Str::uuid()->toString().'.'.$data['receipt']->extension(),
            'local'
        );
        $oldPath = $order->receipt_path;
        $order->update(['receipt_path'=>$path,'receipt_status'=>'pending','receipt_review_note'=>null]);
        if ($oldPath) Storage::disk('local')->delete($oldPath);
        AdminAuditLog::create([
            'user_id'=>$order->user_id,
            'source'=>'web',
            'action'=>'payment_receipt.uploaded',
            'subject_type'=>Order::class,
            'subject_id'=>$order->id,
            'metadata'=>['order_number'=>$order->order_number],
            'ip_address'=>$request->ip(),
        ]);
        return back()->with('success','رسید دریافت شد و پس از بررسی کارشناسان تأیید می‌شود.');
    }

    public function download(Order $order)
    {
        abort_unless($order->receipt_path && Storage::disk('local')->exists($order->receipt_path),404);
        return Storage::disk('local')->download($order->receipt_path,'receipt-'.$order->order_number);
    }

    public function review(Request $request, Order $order, OrderFulfillmentService $fulfillment)
    {
        $data=$request->validate([
            'decision'=>['required','in:approve,reject'],
            'note'=>['nullable','string','max:1000'],
        ]);
        return DB::transaction(function () use ($request,$order,$data,$fulfillment) {
            $locked=Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->payment_method==='card_to_card' && $locked->payment_status==='unpaid' && $locked->receipt_path && $locked->receipt_status==='pending',409);
            $approved=$data['decision']==='approve';
            $locked->update([
                'receipt_status'=>$approved?'approved':'rejected',
                'receipt_reviewed_by'=>$request->user()->id,
                'receipt_reviewed_at'=>now(),
                'receipt_review_note'=>$data['note']??null,
                ...($approved?['payment_status'=>'paid','paid_at'=>now()]:[]),
            ]);
            if($approved){
                OrderStatusHistory::create([
                    'order_id'=>$locked->id,'from_status'=>$locked->status,'to_status'=>$locked->status,
                    'actor_type'=>'admin','admin_user_id'=>$request->user()->id,
                    'note'=>'رسید کارت‌به‌کارت بررسی و پرداخت تأیید شد.',
                ]);
                $fulfillment->deductStock($locked->fresh());
            }
            AdminAuditLog::create([
                'user_id'=>$request->user()->id,'source'=>'web',
                'action'=>$approved?'payment_receipt.approved':'payment_receipt.rejected',
                'subject_type'=>Order::class,'subject_id'=>$locked->id,
                'metadata'=>['order_number'=>$locked->order_number,'note'=>$data['note']??null],
                'ip_address'=>$request->ip(),
            ]);
            return redirect()->route('admin.orders.show',$locked)->with('success',$approved?'پرداخت تأیید شد.':'رسید رد شد.');
        });
    }
}
