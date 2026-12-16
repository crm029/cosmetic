<?php

namespace App\Http\Controllers;

use App\Models\AdminAuditLog;
use App\Models\BusinessUnitStock;
use App\Models\PosSale;
use App\Models\PosSaleItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Services\StockReservationService;
use App\Services\UnitInventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PosController extends Controller
{
    public function index(): View
    {
        $user = request()->user();
        $canViewAllSales = $user->is_super_admin || $user->is_admin || $user->hasRole('admin');

        $salesQuery = PosSale::with('seller')->latest();
        $activeUnitId = (int) request()->session()->get('active_business_unit_id', 0);
        if ($activeUnitId > 0) {
            $salesQuery->where('business_unit_id', $activeUnitId);
        }

        if (! $canViewAllSales) {
            $salesQuery->where('seller_user_id', $user->id);
        }

        return view('admin.pos.index', [
            'sales' => $salesQuery->limit(20)->get(),
            'canViewAllSales' => $canViewAllSales,
        ]);
    }

    public function searchProducts(
        Request $request,
        StockReservationService $reservations,
        UnitInventoryService $inventory
    ) {
        $activeUnitId = (int) $request->session()->get('active_business_unit_id', 0);
        $data = $request->validate(['q' => ['required', 'string', 'min:1', 'max:100']]);
        $term = trim($data['q']);

        $products = Product::query()
            ->where('is_active', true)
            ->where(function ($query) use ($term) {
                $query->where('name', 'like', '%'.$term.'%')
                    ->orWhere('sku', 'like', '%'.$term.'%');
            })
            ->with(['variants' => fn ($query) => $query->where('is_active', true)])
            ->orderBy('name')
            ->limit(25)
            ->get();

        return response()->json($products->map(fn ($product) => [
            'id' => $product->id,
            'name' => $product->name,
            'sku' => $product->sku,
            'price' => $product->price,
            'stock' => $product->stock,
            'available_stock' => $inventory->hasUnitStock($product)
                ? ($activeUnitId > 0 ? $inventory->availableInUnit($activeUnitId, $product) : 0)
                : $reservations->availableQuantity($product),
            'variants' => $product->variants->map(fn ($variant) => [
                'id' => $variant->id,
                'name' => $variant->name,
                'sku' => $variant->sku,
                'price' => $variant->price,
                'stock' => $variant->stock,
                'available_stock' => $inventory->hasUnitStock($product, $variant)
                    ? ($activeUnitId > 0 ? $inventory->availableInUnit($activeUnitId, $product, $variant) : 0)
                    : $reservations->availableQuantity($product, $variant),
            ])->values(),
        ])->values());
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'customer_name' => ['nullable', 'string', 'max:120'],
            'customer_mobile' => ['nullable', 'regex:/^09[0-9]{9}$/'],
            'payment_method' => ['required', 'in:cash,card'],
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:100'],
        ]);

        $sale = DB::transaction(function () use ($data, $request) {
            $activeUnitId = (int) $request->session()->get('active_business_unit_id', 0);
            $inventory = app(UnitInventoryService::class);
            $groups = collect($data['items'])->groupBy(fn ($item) =>
                $item['product_id'].':'.((int) ($item['variant_id'] ?? 0))
            );
            $productIds = $groups->map(fn ($rows) => (int) $rows->first()['product_id'])->unique()->sort()->values();
            $variantIds = $groups->map(fn ($rows) => (int) ($rows->first()['variant_id'] ?? 0))->filter()->unique()->sort()->values();

            $products = Product::whereIn('id', $productIds)->where('is_active', true)
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            if ($products->count() !== $productIds->count()) {
                throw ValidationException::withMessages(['items' => 'یکی از محصولات غیرفعال یا حذف شده است.']);
            }

            $variants = ProductVariant::whereIn('id', $variantIds)->where('is_active', true)
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            $lines = [];
            $unitManagedFlags = [];
            $subtotal = 0;
            foreach ($groups as $rows) {
                $first = $rows->first();
                $product = $products->get((int) $first['product_id']);
                $variantId = (int) ($first['variant_id'] ?? 0);
                $variant = $variantId ? $variants->get($variantId) : null;
                if ($variantId && (!$variant || (int) $variant->product_id !== (int) $product->id)) {
                    throw ValidationException::withMessages(['items' => 'تنوع انتخاب‌شده متعلق به این محصول نیست یا فعال نیست.']);
                }
                if (!$variant && $product->variants()->where('is_active', true)->exists()) {
                    throw ValidationException::withMessages(['items' => 'برای '.$product->name.' باید تنوع انتخاب شود.']);
                }

                $quantity = (int) $rows->sum('quantity');
                $unitManaged = $inventory->hasUnitStock($product, $variant);
                $unitStock = null;

                if ($unitManaged) {
                    if ($activeUnitId < 1) {
                        throw ValidationException::withMessages(['items' => 'برای فروش از موجودی واحدی، ابتدا واحد فعال پنل را انتخاب کنید.']);
                    }

                    $unitStock = BusinessUnitStock::query()
                        ->where('business_unit_id', $activeUnitId)
                        ->where('product_id', $product->id)
                        ->when($variant, fn ($query) => $query->where('product_variant_id', $variant->id), fn ($query) => $query->whereNull('product_variant_id'))
                        ->lockForUpdate()
                        ->first();

                    $available = $unitStock ? $inventory->availableInUnit($activeUnitId, $product, $variant) : 0;
                } else {
                    $available = app(StockReservationService::class)->availableQuantity($product, $variant);
                }

                if ($available < $quantity) {
                    throw ValidationException::withMessages(['items' => 'موجودی آزاد '.$product->name.' در واحد فعال برای فروش حضوری کافی نیست.']);
                }

                $unitManagedFlags[] = $unitManaged;

                $price = $variant ? $variant->price : $product->price;
                if ($price === null) {
                    throw ValidationException::withMessages(['items' => 'قیمت '.$product->name.' مشخص نشده است.']);
                }

                $subtotal += (int) $price * $quantity;
                $lines[] = compact('product', 'variant', 'quantity', 'price', 'unitManaged', 'unitStock');
            }

            if (count(array_unique($unitManagedFlags)) > 1) {
                throw ValidationException::withMessages(['items' => 'در یک فاکتور نمی‌توان موجودی واحدی و موجودی قدیمی را با هم ترکیب کرد؛ ابتدا انتقال موجودی را کامل کنید.']);
            }

            $saleBusinessUnitId = ($unitManagedFlags[0] ?? false) ? $activeUnitId : null;
            $receipt = app(\App\Services\PosOrderSyncService::class)->generateNumber();
            $sale = PosSale::create([
                'receipt_number' => $receipt,
                'seller_user_id' => $request->user()->id,
                'business_unit_id' => $saleBusinessUnitId,
                'customer_name' => $data['customer_name'] ?? null,
                'customer_mobile' => $data['customer_mobile'] ?? null,
                'payment_method' => $data['payment_method'],
                'subtotal' => $subtotal,
                'discount_amount' => 0,
                'total' => $subtotal,
                'status' => 'completed',
            ]);

            foreach ($lines as $line) {
                $product = $line['product'];
                $variant = $line['variant'];
                $quantity = $line['quantity'];
                if ($line['unitManaged']) {
                    $stockRow = BusinessUnitStock::query()
                        ->where('business_unit_id', $activeUnitId)
                        ->where('product_id', $product->id)
                        ->when($variant, fn ($query) => $query->where('product_variant_id', $variant->id), fn ($query) => $query->whereNull('product_variant_id'))
                        ->lockForUpdate()
                        ->firstOrFail();
                    $previous = (int) $stockRow->quantity;
                    $next = $previous - $quantity;
                    $stockRow->update(['quantity' => $next]);
                } else {
                    $previous = (int) ($variant ? $variant->stock : $product->stock);
                    $next = $previous - $quantity;
                    if ($variant) $variant->update(['stock' => $next]);
                    else $product->update(['stock' => $next]);
                }

                PosSaleItem::create([
                    'pos_sale_id' => $sale->id,
                    'product_id' => $product->id,
                    'product_variant_id' => $variant?->id,
                    'product_name' => $product->name,
                    'variant_name' => $variant?->name,
                    'sku' => $variant?->sku ?: $product->sku,
                    'quantity' => $quantity,
                    'unit_price' => $line['price'],
                    'line_total' => $line['price'] * $quantity,
                ]);

                StockMovement::create([
                    'product_id' => $product->id,
                    'product_variant_id' => $variant?->id,
                    'admin_user_id' => $request->user()->id,
                    'business_unit_id' => $line['unitManaged'] ? $activeUnitId : null,
                    'type' => 'sale',
                    'quantity' => -$quantity,
                    'previous_stock' => $previous,
                    'new_stock' => $next,
                    'note' => 'فروش حضوری '.$receipt,
                ]);
            }

            app(\App\Services\PosOrderSyncService::class)->createOrder($sale->load('items'), $request->user(), 'ثبت فروش حضوری از پنل سایت');

            AdminAuditLog::create([
                'user_id' => $request->user()->id,
                'source' => 'web',
                'action' => 'pos.sale.created',
                'subject_type' => PosSale::class,
                'subject_id' => $sale->id,
                'metadata' => ['receipt_number' => $receipt, 'total' => $subtotal, 'payment_method' => $data['payment_method']],
                'ip_address' => $request->ip(),
            ]);

            return $sale;
        });

        $sale->load(['items', 'seller']);
        $details = "🧾 فروش حضوری ثبت شد\nفاکتور: {$sale->receipt_number}\nفروشنده: ".($sale->seller?->name ?: 'کاربر')."\n";
        $details .= $sale->items->map(fn ($item) => $item->product_name.($item->variant_name ? ' · '.$item->variant_name : '').' × '.$item->quantity.' | '.number_format($item->unit_price).' تومان')->implode("\n");
        $details .= "\nمبلغ نهایی: ".number_format($sale->total)." تومان";
        app(\App\Services\Bale\BaleNotificationService::class)->notifyStoreManager($details);
        app(\App\Services\Bale\BaleNotificationService::class)->notifySuperAdmins('فاکتور '.$sale->receipt_number.' صادر شد.');

        return redirect()->route('admin.pos')->with('success', 'فروش حضوری ثبت شد؛ رسید '.$sale->receipt_number.' | مبلغ '.number_format($sale->total).' تومان');
    }
}
