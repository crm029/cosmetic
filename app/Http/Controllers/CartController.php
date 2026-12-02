<?php
namespace App\Http\Controllers;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
class CartController extends Controller {
 private function key(int $productId,?int $variantId): string { return $variantId ? $productId.':'.$variantId : (string)$productId; }
 private function parseKey(string|int $key): array { $parts=explode(':',(string)$key,2); return [(int)$parts[0],isset($parts[1])?(int)$parts[1]:0]; }
 private function available(Product $product,?ProductVariant $variant): int {
  $query=DB::table('stock_reservations')->where('product_id',$product->id)->whereNull('released_at')->whereNull('consumed_at')->where('expires_at','>',now());
  if($variant)$query->where('product_variant_id',$variant->id); else $query->whereNull('product_variant_id');
  return max(0,(int)($variant?$variant->stock:$product->stock)-(int)$query->sum('quantity'));
 }
 public function index(Request $request): View {
  $cart=$request->session()->get('cart',[]);$normalized=[];$lines=[];$total=0;$needsReselect=false;
  foreach($cart as $key=>$quantity){
   [$productId,$variantId]=$this->parseKey($key);$product=Product::with('variants')->find($productId);
   if(!$product||!$product->is_active)continue;
   $variant=$variantId?$product->variants->firstWhere('id',$variantId):null;
   if($product->variants->isNotEmpty()&&!$variant){$needsReselect=true;continue;}
   if($variantId&&(!$variant||!$variant->is_active))continue;
   $price=$variant?$variant->price:$product->price;if($price===null)continue;
   $normalized[$this->key($productId,$variant?->id)]=(int)$quantity;
   $qty=(int)$quantity;$line=$price*$qty;$total+=$line;
   $lines[]=['product'=>$product,'variant'=>$variant,'quantity'=>$qty,'unit_price'=>$price,'line_total'=>$line,'available_stock'=>$this->available($product,$variant),'cart_key'=>$key];
  }
  if($normalized!==$cart)$request->session()->put('cart',$normalized);
  if($needsReselect)$request->session()->flash('cart_warning','تنوع یکی از محصولات تغییر کرده بود؛ آن قلم از سبد حذف شد. لطفاً تنوع جدید را از صفحه محصول انتخاب کن.');
  return view('cart.index',compact('lines','total'));
 }
 public function add(Request $request,Product $product) {
  abort_unless($product->is_active,404);
  $data=$request->validate([
   'quantity'=>['nullable','integer','min:1','max:20'],
   'variant_id'=>['nullable','integer','exists:product_variants,id'],
   'intent'=>['nullable','in:add,buy_now'],
  ]);
  $fail=function(string $message)use($request){
   return $request->expectsJson()?response()->json(['message'=>$message],422):back()->withErrors(['cart'=>$message]);
  };
  $variant=null;
  if(!empty($data['variant_id']))$variant=ProductVariant::where('product_id',$product->id)->where('is_active',true)->findOrFail($data['variant_id']);
  if($product->variants()->exists()&&!$variant)return $fail('لطفاً ابتدا نوع یا حجم محصول را انتخاب کنید.');
  $price=$variant?$variant->price:$product->price;
  if($price===null)return $fail('برای استعلام قیمت این محصول با فروشگاه تماس بگیرید.');
  $quantity=(int)($data['quantity']??1);$cart=$request->session()->get('cart',[]);$key=$this->key($product->id,$variant?->id);$new=(int)($cart[$key]??0)+$quantity;
  if($new>20)return $fail('حداکثر تعداد هر تنوع در سبد خرید ۲۰ عدد است.');
  if($new>$this->available($product,$variant))return $fail('تعداد انتخاب‌شده بیشتر از موجودی آزاد این تنوع است.');
  $cart[$key]=$new;$request->session()->put('cart',$cart);
  if(($data['intent']??'add')==='buy_now')return redirect()->route('cart.index')->with('success','محصول به سبد خرید اضافه شد.');
  if($request->expectsJson())return response()->json(['message'=>'محصول به سبد خرید اضافه شد.','cart_count'=>array_sum($cart)]);
  return redirect()->route('cart.index')->with('success','محصول به سبد خرید اضافه شد.');
 }
 public function update(Request $request,Product $product): RedirectResponse {
  $data=$request->validate(['quantity'=>['required','integer','min:1','max:20'],'variant_id'=>['nullable','integer','exists:product_variants,id']]);
  $variant=null;if(!empty($data['variant_id']))$variant=ProductVariant::where('product_id',$product->id)->findOrFail($data['variant_id']);
  $key=$this->key($product->id,$variant?->id);$cart=$request->session()->get('cart',[]);
  if(!$product->is_active||($variant&&!$variant->is_active)){unset($cart[$key]);$request->session()->put('cart',$cart);return back()->withErrors(['cart'=>'این تنوع دیگر برای فروش فعال نیست.']);}
  if(($variant?$variant->price:$product->price)===null)return back()->withErrors(['cart'=>'این محصول فعلاً فقط با استعلام قیمت عرضه می‌شود.']);
  if($data['quantity']>$this->available($product,$variant))return back()->withErrors(['cart'=>'موجودی آزاد این تنوع کافی نیست.']);
  $cart[$key]=$data['quantity'];$request->session()->put('cart',$cart);return back()->with('success','سبد خرید به‌روزرسانی شد.');
 }
 public function remove(Request $request,Product $product): RedirectResponse {
  $data=$request->validate(['variant_id'=>['nullable','integer']]);$variantId=!empty($data['variant_id'])?(int)$data['variant_id']:null;$key=$this->key($product->id,$variantId);$cart=$request->session()->get('cart',[]);if(!$variantId)unset($cart[$product->id]);unset($cart[$key]);$request->session()->put('cart',$cart);return back()->with('success','محصول از سبد حذف شد.');
 }
}