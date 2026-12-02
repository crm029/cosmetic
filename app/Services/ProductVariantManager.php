<?php
namespace App\Services;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
class ProductVariantManager {
 public function sync(Product $product,array $rows): void {
  $existing=$product->variants()->lockForUpdate()->get()->keyBy('id');
  $kept=[];
  foreach($rows as $index=>$row){
   if(!is_array($row))continue;
   $id=!empty($row['id'])?(int)$row['id']:null;
   if($id&&!$existing->has($id))throw ValidationException::withMessages(["variants.$index.id"=>'تنوع انتخاب‌شده متعلق به این محصول نیست.']);
   $attributes=[];
   $raw=trim((string)($row['attributes_text']??''));
   foreach(preg_split('/[,،\n]+/u',$raw) as $pair){
    $parts=explode(':',$pair,2);
    if(count($parts)===2&&trim($parts[0])!=='')$attributes[trim($parts[0])]=trim($parts[1]);
   }
   $measurementValue=($row['measurement_value']??'')===''?null:(float)$row['measurement_value'];
   $measurementUnit=trim((string)($row['measurement_unit']??''));
   if($measurementValue!==null&&$measurementUnit!==''){
    $attributes['مقدار']=rtrim(rtrim(number_format($measurementValue,3,'.',''),'0'),'.');
    $attributes['واحد']=['ml'=>'میلی‌لیتر','g'=>'گرم','mg'=>'میلی‌گرم'][$measurementUnit];
   }
   $sku=trim((string)($row['sku']??''))?:null;
   if($sku&&ProductVariant::where('sku',$sku)->when($id,fn($q)=>$q->where('id','!=',$id))->exists())throw ValidationException::withMessages(["variants.$index.sku"=>'این کد SKU قبلاً برای تنوع دیگری ثبت شده است.']);
   $payload=[
    'product_id'=>$product->id,'name'=>trim((string)$row['name']),
    'attributes'=>$attributes?:null,'sku'=>$sku,
    'price'=>($row['price']??'')===''?null:(int)$row['price'],
    'compare_price'=>($row['compare_price']??'')===''?null:(int)$row['compare_price'],
    'stock'=>(int)$row['stock'],'is_active'=>filter_var($row['is_active']??false,FILTER_VALIDATE_BOOLEAN),
    'sort_order'=>(int)$index,
   ];
   if($payload['compare_price']!==null&&($payload['price']===null||$payload['compare_price']<=$payload['price']))throw ValidationException::withMessages(["variants.$index.compare_price"=>'قیمت قبل از تخفیف باید از قیمت فروش بیشتر باشد.']);
   if($id){
    $variant=$existing->get($id);$previous=(int)$variant->stock;
    $reserved=(int)DB::table('stock_reservations')->where('product_variant_id',$id)->whereNull('released_at')->whereNull('consumed_at')->where('expires_at','>',now())->sum('quantity');
    if($payload['stock']<$reserved)throw ValidationException::withMessages(["variants.$index.stock"=>'موجودی این تنوع نمی‌تواند از تعداد رزروشده کمتر باشد.']);
    $variant->update($payload);$kept[]=$id;
   } else {
    $variant=ProductVariant::create($payload);$previous=0;
   }
   if($previous!==$payload['stock'])StockMovement::create(['product_id'=>$product->id,'product_variant_id'=>$variant->id,'admin_user_id'=>auth()->id(),'type'=>$id?'adjustment':'initial','quantity'=>$payload['stock']-$previous,'previous_stock'=>$previous,'new_stock'=>$payload['stock'],'note'=>$id?'اصلاح موجودی تنوع از پنل مدیریت':'موجودی اولیه تنوع محصول']);
  }
  foreach($existing as $id=>$variant){
   if(in_array((int)$id,$kept,true))continue;
   $reserved=(int)DB::table('stock_reservations')->where('product_variant_id',$id)->whereNull('released_at')->whereNull('consumed_at')->where('expires_at','>',now())->sum('quantity');
   if($reserved>0)throw ValidationException::withMessages(['variants'=>'تنوعی که در سفارش در انتظار پرداخت رزرو شده قابل حذف نیست.']);
   $variant->delete();
  }
 }
}