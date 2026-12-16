<?php
namespace App\Services;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;
use RuntimeException;
class StockReservationService {
 private function key($productId,$variantId): string { return ($variantId?'v'.$variantId:'p'.$productId); }
 public function availableQuantity(Product $product, ?ProductVariant $variant = null): int {
  $stock=(int)($variant?->stock ?? $product->stock);
  $reserved=(int)DB::table('stock_reservations')->where('product_id',$product->id)
   ->when($variant,fn($query)=>$query->where('product_variant_id',$variant->id),fn($query)=>$query->whereNull('product_variant_id'))
   ->whereNull('released_at')->whereNull('consumed_at')->where('expires_at','>',now())->sum('quantity');
  return max(0,$stock-$reserved);
 }
 public function reserveForOrder(Order $order): void {
  $allItems = $order->items()->get();
  if ($allItems->isEmpty()) return;

  $unitStockKeys = DB::table('business_unit_stocks')
   ->whereIn('product_id', $allItems->pluck('product_id')->filter()->unique())
   ->get(['product_id', 'product_variant_id'])
   ->mapWithKeys(fn ($row) => [$this->key($row->product_id, $row->product_variant_id) => true]);

  $unitItems = $allItems->filter(fn ($item) => $unitStockKeys->has($this->key($item->product_id, $item->product_variant_id)));
  if ($unitItems->isNotEmpty() && $unitItems->count() !== $allItems->count()) {
   throw new RuntimeException('سبد خرید شامل کالاهایی است که هنوز موجودی آن‌ها به واحدها منتقل نشده؛ سفارش را پس از تکمیل انتقال موجودی ثبت کنید.');
  }
  if ($unitItems->isNotEmpty()) {
   app(OrderUnitAllocationService::class)->reserve($order, $order->pickup_business_unit_id);
  }

  $items = $allItems
   ->reject(fn ($item) => $unitStockKeys->has($this->key($item->product_id, $item->product_variant_id)))
   ->groupBy(fn ($item) => $this->key($item->product_id, $item->product_variant_id));
  if ($items->isEmpty()) return;
  $productIds=$items->flatMap(fn($rows)=>$rows)->pluck('product_id')->filter()->unique()->sort()->values();
  $products=Product::whereIn('id',$productIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
  $variantIds=$items->flatMap(fn($rows)=>$rows)->pluck('product_variant_id')->filter()->unique()->sort()->values();
  $variants=ProductVariant::whereIn('id',$variantIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
  $now=now();
  $existing=DB::table('stock_reservations')->where('order_id',$order->id)->whereNull('business_unit_id')->whereNull('released_at')->whereNull('consumed_at')->where('expires_at','>',$now)->get()->groupBy(fn($r)=>$this->key($r->product_id,$r->product_variant_id))->map(fn($rows)=>(int)$rows->sum('quantity'));
  $required=$items->map(fn($rows)=>(int)$rows->sum('quantity'));
  if($existing->sortKeys()->all()===$required->sortKeys()->all())return;
  DB::table('stock_reservations')->where('order_id',$order->id)->whereNull('business_unit_id')->whereNull('released_at')->whereNull('consumed_at')->update(['released_at'=>$now,'updated_at'=>$now]);
  $others=DB::table('stock_reservations')->whereNull('business_unit_id')->whereIn('product_id',$productIds)->where('order_id','!=',$order->id)->whereNull('released_at')->whereNull('consumed_at')->where('expires_at','>',$now)->get()->groupBy(fn($r)=>$this->key($r->product_id,$r->product_variant_id))->map(fn($rows)=>(int)$rows->sum('quantity'));
  foreach($items as $key=>$rows){
   $first=$rows->first();$product=$products->get($first->product_id);$variant=$first->product_variant_id?$variants->get($first->product_variant_id):null;
   if(!$product||($first->product_variant_id&&!$variant))throw new RuntimeException('یکی از محصولات یا تنوع‌های سفارش دیگر در دسترس نیست.');
   $stock=$variant?(int)$variant->stock:(int)$product->stock;
   if($stock-(int)($others[$key]??0)<(int)$rows->sum('quantity'))throw new RuntimeException('موجودی '.$product->name.' برای این سفارش کافی نیست. لطفاً سبد خرید را اصلاح کنید.');
  }
  $expiresAt=$now->copy()->addMinutes(max(5,(int)config('services.inventory.reservation_minutes',30)));
  foreach($items as $rows){$first=$rows->first();DB::table('stock_reservations')->insert(['order_id'=>$order->id,'product_id'=>$first->product_id,'product_variant_id'=>$first->product_variant_id,'quantity'=>(int)$rows->sum('quantity'),'expires_at'=>$expiresAt,'created_at'=>$now,'updated_at'=>$now]);}
 }
 public function releaseForOrder(Order $order): void {
  $now=now();
  DB::table('stock_reservations')->where('order_id',$order->id)->whereNull('released_at')->whereNull('consumed_at')->update(['released_at'=>$now,'updated_at'=>$now]);
  DB::table('business_unit_transfers')->where('order_id',$order->id)->where('status','pending')->update(['status'=>'cancelled','updated_at'=>$now]);
  DB::table('order_item_fulfillments')->where('order_id',$order->id)->whereIn('status',['reserved','transfer_pending'])->update(['status'=>'cancelled','updated_at'=>$now]);
 }
 public function releaseExpired(): int {
  $now=now();return DB::table('stock_reservations')->whereNull('released_at')->whereNull('consumed_at')->where('expires_at','<=',$now)->update(['released_at'=>$now,'updated_at'=>$now]);
 }
}