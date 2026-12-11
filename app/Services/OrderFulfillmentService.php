<?php
namespace App\Services;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\LoyaltyPointTransaction;
use Illuminate\Support\Facades\DB;
class OrderFulfillmentService {
 private function changeStatus(Order $order,string $status,string $note): void {
  $previous=$order->status;if($previous===$status)return;$order->update(['status'=>$status]);
  OrderStatusHistory::create(['order_id'=>$order->id,'from_status'=>$previous,'to_status'=>$status,'actor_type'=>'system','note'=>$note]);
 }
 private function key($productId,$variantId): string { return ($variantId?'v'.$variantId:'p'.$productId); }
 public function deductStock(Order $order): bool {
  $result = DB::transaction(function()use($order){
   $lockedOrder=Order::whereKey($order->id)->lockForUpdate()->first();if(!$lockedOrder)return false;
   if($lockedOrder->stock_deducted_at)return true;
   if($lockedOrder->payment_status!=='paid'||$lockedOrder->status==='refund_required')return false;
   if($lockedOrder->status==='cancelled'){$this->changeStatus($lockedOrder,'refund_required','پرداخت پس از لغو سفارش تأیید شد؛ بازپرداخت لازم است.');return false;}
   $items=$lockedOrder->items()->get()->groupBy(fn($item)=>$this->key($item->product_id,$item->product_variant_id));
   if($items->isEmpty()){$this->changeStatus($lockedOrder,'paid_stock_issue','کسر موجودی سفارش با مشکل مواجه شد و نیاز به بررسی دارد.');return false;}
   $productIds=$items->flatMap(fn($rows)=>$rows)->pluck('product_id')->filter()->unique()->sort()->values();
   $products=Product::whereIn('id',$productIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
   $variantIds=$items->flatMap(fn($rows)=>$rows)->pluck('product_variant_id')->filter()->unique()->sort()->values();
   $variants=ProductVariant::whereIn('id',$variantIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
   $reservations=DB::table('stock_reservations')->where('order_id',$lockedOrder->id)->get();
   $active=DB::table('stock_reservations')->where('order_id',$lockedOrder->id)->whereNull('released_at')->whereNull('consumed_at')->where('expires_at','>',now())->get()->groupBy(fn($r)=>$this->key($r->product_id,$r->product_variant_id))->map(fn($rows)=>(int)$rows->sum('quantity'));
   $required=$items->map(fn($rows)=>(int)$rows->sum('quantity'));
   $activeMatches=$active->sortKeys()->all()===$required->sortKeys()->all();
   $hasUnexpectedActive=$active->keys()->diff($required->keys())->isNotEmpty();
   foreach($active as $key=>$quantity){
    if(!isset($required[$key])||(int)$quantity>(int)$required[$key]){$hasUnexpectedActive=true;break;}
   }
   if($hasUnexpectedActive){
    DB::table('stock_reservations')->where('order_id',$lockedOrder->id)->whereNull('released_at')->whereNull('consumed_at')->update(['released_at'=>now(),'updated_at'=>now()]);
    $this->changeStatus($lockedOrder,'paid_stock_issue','رزرو فعال اضافی یا ناسازگار با اقلام سفارش شناسایی شد.');return false;
   }
   $otherReservations=DB::table('stock_reservations')->whereIn('product_id',$productIds)->where('order_id','!=',$lockedOrder->id)->whereNull('released_at')->whereNull('consumed_at')->where('expires_at','>',now())->get()->groupBy(fn($r)=>$this->key($r->product_id,$r->product_variant_id))->map(fn($rows)=>(int)$rows->sum('quantity'));
   foreach($items as $key=>$rows){
    $first=$rows->first();$product=$products->get($first->product_id);$variant=$first->product_variant_id?$variants->get($first->product_variant_id):null;
    $stock=$variant?(int)$variant->stock:(int)($product?->stock??0);
    $reserved=(int)($otherReservations[$key]??0);
    if(!$product||($first->product_variant_id&&!$variant)||$stock-$reserved<(int)$rows->sum('quantity')){
     DB::table('stock_reservations')->where('order_id',$lockedOrder->id)->whereNull('released_at')->whereNull('consumed_at')->update(['released_at'=>now(),'updated_at'=>now()]);
     $this->changeStatus($lockedOrder,'paid_stock_issue','موجودی آزاد یکی از تنوع‌های سفارش کافی نیست.');return false;
    }
   }
   foreach($items as $rows){
    $first=$rows->first();$quantity=(int)$rows->sum('quantity');$product=$products->get($first->product_id);
    if($first->product_variant_id){$variant=$variants->get($first->product_variant_id);$previous=(int)$variant->stock;$variant->stock=$previous-$quantity;$variant->save();}
    else{$previous=(int)$product->stock;$product->stock=$previous-$quantity;$product->save();}
    $new=$previous-$quantity;
    StockMovement::create(['product_id'=>$product->id,'product_variant_id'=>$first->product_variant_id,'order_id'=>$lockedOrder->id,'type'=>'sale','quantity'=>-$quantity,'previous_stock'=>$previous,'new_stock'=>$new,'note'=>'کسر موجودی بابت سفارش '.$lockedOrder->order_number]);
   }
   if($activeMatches){DB::table('stock_reservations')->where('order_id',$lockedOrder->id)->whereNull('released_at')->whereNull('consumed_at')->where('expires_at','>',now())->update(['consumed_at'=>now(),'updated_at'=>now()]);}
   else{DB::table('stock_reservations')->where('order_id',$lockedOrder->id)->whereNull('released_at')->whereNull('consumed_at')->update(['released_at'=>now(),'updated_at'=>now()]);}
   $lockedOrder->update(['stock_deducted_at'=>now()]);
   if($lockedOrder->user_id){
    $eligibleAmount=max(0,(int)$lockedOrder->subtotal-(int)$lockedOrder->discount_amount);$points=intdiv($eligibleAmount,10000);
    if($points>0&&!LoyaltyPointTransaction::where('order_id',$lockedOrder->id)->where('type','earned')->exists()){
     $user=\App\Models\User::whereKey($lockedOrder->user_id)->lockForUpdate()->first();
     if($user){$user->increment('loyalty_points',$points);LoyaltyPointTransaction::create(['user_id'=>$user->id,'order_id'=>$lockedOrder->id,'type'=>'earned','points'=>$points,'description'=>'امتیاز خرید سفارش '.$lockedOrder->order_number]);}
    }
   }
   $this->changeStatus($lockedOrder,'processing','پرداخت و کسر موجودی سفارش با موفقیت تأیید شد.');return true;
  });
  if ($result) {
   $orderId = $order->id;
   DB::afterCommit(function () use ($orderId) {
    $freshOrder = Order::with('items')->find($orderId);
    if ($freshOrder) {
     try {
      app(\App\Services\Bale\BaleNotificationService::class)->notifyOrderPaid($freshOrder);
     } catch (\Throwable $exception) {
      report($exception);
     }
     try {
      $sms = app(\App\Services\SmsService::class);
      $sms->sendOrderPaidOnce($freshOrder);
      $sms->sendProcessingUpdateOnce($freshOrder);
     } catch (\Throwable $exception) {
      report($exception);
     }
    }
   });
  }
  return $result;
 }
}