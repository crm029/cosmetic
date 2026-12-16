<?php

namespace App\Http\Controllers;

use App\Models\AdminAuditLog;
use App\Models\BusinessUnit;
use App\Models\BusinessUnitStock;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UnitInventoryManagementController extends Controller
{
    public function index(Request $request): View
    {
        $unitId = (int) $request->session()->get('active_business_unit_id', 0);
        abort_unless($unitId > 0, 403, 'ابتدا واحد فعال را از پنل انتخاب کنید.');
        $unit = BusinessUnit::query()->where('is_active', true)->findOrFail($unitId);

        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $products = Product::query()
            ->with(['variants' => fn ($query) => $query->where('is_active', true)])
            ->where('is_active', true)
            ->when(!empty($filters['q']), function ($query) use ($filters) {
                $term = '%'.$filters['q'].'%';
                $query->where(fn ($search) => $search->where('name', 'like', $term)->orWhere('sku', 'like', $term));
            })
            ->orderBy('name')
            ->paginate(30)
            ->withQueryString();

        $stocks = BusinessUnitStock::query()
            ->where('business_unit_id', $unit->id)
            ->whereIn('product_id', $products->pluck('id'))
            ->get()
            ->keyBy(fn ($row) => $row->product_id.':'.($row->product_variant_id ?: 0));

        $managedProductIds = BusinessUnitStock::query()
            ->whereIn('product_id', $products->pluck('id'))
            ->pluck('product_id')
            ->unique()
            ->flip();

        $reservations = DB::table('stock_reservations')
            ->where('business_unit_id', $unit->id)
            ->whereIn('product_id', $products->pluck('id'))
            ->whereNull('released_at')
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->get()
            ->groupBy(fn ($row) => $row->product_id.':'.($row->product_variant_id ?: 0))
            ->map(fn ($rows) => (int) $rows->sum('quantity'));

        $pendingTransfers = DB::table('business_unit_transfer_items as items')
            ->join('business_unit_transfers as transfers', 'transfers.id', '=', 'items.business_unit_transfer_id')
            ->whereNull('transfers.order_id')
            ->where('transfers.source_business_unit_id', $unit->id)
            ->where('transfers.status', 'pending')
            ->whereIn('items.product_id', $products->pluck('id'))
            ->get(['items.product_id', 'items.product_variant_id', 'items.quantity'])
            ->groupBy(fn ($row) => $row->product_id.':'.($row->product_variant_id ?: 0))
            ->map(fn ($rows) => (int) $rows->sum('quantity'));

        foreach ($pendingTransfers as $key => $quantity) {
            $reservations[$key] = (int) ($reservations[$key] ?? 0) + $quantity;
        }

        foreach ($products as $product) {
            $baseKey = $product->id.':0';
            $baseStock = $stocks->get($baseKey);
            $product->unit_stock = $baseStock;
            $product->unit_available = $baseStock
                ? max(0, (int) $baseStock->quantity - (int) ($reservations[$baseKey] ?? 0))
                : 0;
            $product->is_unit_managed = $managedProductIds->has($product->id);

            foreach ($product->variants as $variant) {
                $key = $product->id.':'.$variant->id;
                $row = $stocks->get($key);
                $variant->is_unit_managed = BusinessUnitStock::query()
                    ->where('product_id', $product->id)
                    ->where('product_variant_id', $variant->id)
                    ->exists();
                $variant->unit_stock = $row;
                $variant->unit_available = $row
                    ? max(0, (int) $row->quantity - (int) ($reservations[$key] ?? 0))
                    : 0;
            }
        }

        return view('admin.inventory.units', compact('unit', 'products', 'filters'));
    }

    public function initialize(Request $request, Product $product)
    {
        $unitId = (int) $request->session()->get('active_business_unit_id', 0);
        $unit = BusinessUnit::query()->where('is_active', true)->findOrFail($unitId);

        DB::transaction(function () use ($product, $unit) {
            $locked = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();
            $variants = $locked->variants()->where('is_active', true)->lockForUpdate()->get();
            if ($variants->isNotEmpty()) {
                $migrated = 0;
                foreach ($variants as $variant) {
                    $alreadyManaged = BusinessUnitStock::query()
                        ->where('product_id', $locked->id)
                        ->where('product_variant_id', $variant->id)
                        ->exists();
                    if ($alreadyManaged) continue;

                    $quantity = (int) $variant->stock;
                    BusinessUnitStock::create([
                        'business_unit_id' => $unit->id,
                        'product_id' => $locked->id,
                        'product_variant_id' => $variant->id,
                        'stockable_key' => BusinessUnitStock::keyFor($locked->id, $variant->id),
                        'quantity' => $quantity,
                    ]);
                    $variant->update(['stock' => 0]);
                    if ($quantity > 0) {
                        $this->recordMovement($locked, $variant, $unit, $quantity, 0, $quantity, 'انتقال موجودی قدیمی به واحد '.$unit->name);
                    }
                    $migrated++;
                }
                if ($migrated === 0) {
                    throw ValidationException::withMessages([
                        'stock' => 'همه تنوع‌های فعال قبلاً واحدی شده‌اند؛ برای افزودن موجودی از فرم اصلاح استفاده کنید.',
                    ]);
                }
            } else {
                if (BusinessUnitStock::query()->where('product_id', $locked->id)->exists()) {
                    throw ValidationException::withMessages([
                        'stock' => 'این محصول قبلاً به موجودی واحدی منتقل شده است؛ برای واحدهای دیگر از فرم اصلاح موجودی استفاده کنید.',
                    ]);
                }
                $quantity = (int) $locked->stock;
                BusinessUnitStock::create([
                    'business_unit_id' => $unit->id,
                    'product_id' => $locked->id,
                    'stockable_key' => BusinessUnitStock::keyFor($locked->id),
                    'quantity' => $quantity,
                ]);
                $locked->update(['stock' => 0]);
                if ($quantity > 0) {
                    $this->recordMovement($locked, null, $unit, $quantity, 0, $quantity, 'انتقال موجودی قدیمی به واحد '.$unit->name);
                }
            }
        });

        return back()->with('success', 'موجودی قدیمی محصول به واحد فعال منتقل شد.');
    }

    public function adjust(Request $request, Product $product)
    {
        $data = $request->validate([
            'variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'direction' => ['required', 'in:add,remove'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'note' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $unitId = (int) $request->session()->get('active_business_unit_id', 0);
        $unit = BusinessUnit::query()->where('is_active', true)->findOrFail($unitId);

        DB::transaction(function () use ($data, $product, $unit, $request) {
            $locked = Product::query()->whereKey($product->id)->lockForUpdate()->firstOrFail();
            $hasVariants = $locked->variants()->where('is_active', true)->exists();

            if ($hasVariants && empty($data['variant_id'])) {
                throw ValidationException::withMessages(['variant_id' => 'برای این محصول باید یک تنوع انتخاب شود.']);
            }
            if (!$hasVariants && !empty($data['variant_id'])) {
                throw ValidationException::withMessages(['variant_id' => 'این محصول تنوع فعال ندارد.']);
            }

            $variant = null;
            if (!empty($data['variant_id'])) {
                $variant = ProductVariant::query()
                    ->where('product_id', $locked->id)
                    ->where('is_active', true)
                    ->whereKey($data['variant_id'])
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            $itemAlreadyManaged = BusinessUnitStock::query()
                ->where('product_id', $locked->id)
                ->when($variant, fn ($query) => $query->where('product_variant_id', $variant->id), fn ($query) => $query->whereNull('product_variant_id'))
                ->exists();
            if (!$itemAlreadyManaged && (($variant ? (int) $variant->stock : (int) $locked->stock) > 0)) {
                throw ValidationException::withMessages(['stock' => 'ابتدا موجودی قدیمی این کالا یا تنوع را با گزینه «انتقال موجودی به این واحد» منتقل کنید.']);
            }

            $stockableKey = BusinessUnitStock::keyFor($locked->id, $variant?->id);
            $stock = BusinessUnitStock::query()
                ->where('business_unit_id', $unit->id)
                ->where('stockable_key', $stockableKey)
                ->lockForUpdate()
                ->first();

            if (!$stock) {
                $stock = BusinessUnitStock::create([
                    'business_unit_id' => $unit->id,
                    'product_id' => $locked->id,
                    'product_variant_id' => $variant?->id,
                    'stockable_key' => $stockableKey,
                    'quantity' => 0,
                ]);
            }

            $previous = (int) $stock->quantity;
            $delta = (int) $data['quantity'] * ($data['direction'] === 'add' ? 1 : -1);
            $next = $previous + $delta;

            $reserved = (int) DB::table('stock_reservations')
                ->where('business_unit_id', $unit->id)
                ->where('product_id', $locked->id)
                ->when($variant, fn ($query) => $query->where('product_variant_id', $variant->id), fn ($query) => $query->whereNull('product_variant_id'))
                ->whereNull('released_at')
                ->whereNull('consumed_at')
                ->where('expires_at', '>', now())
                ->sum('quantity');

            if ($next < $reserved) {
                throw ValidationException::withMessages(['quantity' => 'موجودی جدید نمی‌تواند از تعداد رزروشده این واحد کمتر باشد.']);
            }
            if ($next < 0) {
                throw ValidationException::withMessages(['quantity' => 'موجودی این واحد برای این کاهش کافی نیست.']);
            }

            $stock->update(['quantity' => $next]);
            $this->recordMovement($locked, $variant, $unit, $delta, $previous, $next, $data['note']);

            AdminAuditLog::create([
                'user_id' => auth()->id(),
                'source' => 'web',
                'action' => 'inventory.adjusted',
                'subject_type' => Product::class,
                'subject_id' => $locked->id,
                'metadata' => [
                    'business_unit_id' => $unit->id,
                    'variant_id' => $variant?->id,
                    'quantity' => $delta,
                    'previous_stock' => $previous,
                    'new_stock' => $next,
                    'note' => $data['note'],
                ],
                'ip_address' => $request->ip(),
            ]);
        });

        return back()->with('success', 'موجودی واحد فعال با موفقیت اصلاح شد.');
    }

    private function recordMovement(Product $product, ?ProductVariant $variant, BusinessUnit $unit, int $delta, int $previous, int $next, string $note): void
    {
        StockMovement::create([
            'product_id' => $product->id,
            'product_variant_id' => $variant?->id,
            'business_unit_id' => $unit->id,
            'admin_user_id' => auth()->id(),
            'type' => 'adjustment',
            'source' => 'web',
            'quantity' => $delta,
            'previous_stock' => $previous,
            'new_stock' => $next,
            'note' => $note,
        ]);
    }
}
