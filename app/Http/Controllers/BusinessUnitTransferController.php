<?php

namespace App\Http\Controllers;

use App\Models\BusinessUnit;
use App\Models\BusinessUnitStock;
use App\Models\BusinessUnitTransfer;
use App\Models\BusinessUnitTransferItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\UnitInventoryService;
use App\Services\Bale\BaleNotificationService;
use App\Services\UnitOrderLifecycleService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

class BusinessUnitTransferController extends Controller
{
    public function index(Request $request): View
    {
        $unitId = (int) $request->session()->get('active_business_unit_id', 0);
        abort_unless($unitId > 0, 403, 'ابتدا واحد فعال پنل را انتخاب کنید.');
        $unit = BusinessUnit::query()->where('is_active', true)->findOrFail($unitId);

        $transfers = BusinessUnitTransfer::query()
            ->with(['source', 'destination', 'order', 'items.product', 'items.variant'])
            ->where(fn ($query) => $query
                ->where('source_business_unit_id', $unit->id)
                ->orWhere('destination_business_unit_id', $unit->id))
            ->latest()
            ->paginate(30)
            ->withQueryString();

        $destinations = BusinessUnit::query()
            ->where('is_active', true)
            ->where('id', '!=', $unit->id)
            ->orderBy('name')
            ->get();

        $products = Product::query()
            ->where('is_active', true)
            ->with(['variants' => fn ($query) => $query->where('is_active', true)])
            ->orderBy('name')
            ->get();

        return view('admin.inventory.transfers', compact('unit', 'transfers', 'destinations', 'products'));
    }

    public function store(Request $request, UnitInventoryService $inventory)
    {
        $data = $request->validate([
            'destination_business_unit_id' => ['required', 'integer', 'exists:business_units,id'],
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'product_variant_id' => ['nullable', 'integer', 'exists:product_variants,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:1000000'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $sourceId = (int) $request->session()->get('active_business_unit_id', 0);
        $source = BusinessUnit::query()->where('is_active', true)->findOrFail($sourceId);
        $destination = BusinessUnit::query()
            ->where('is_active', true)
            ->findOrFail($data['destination_business_unit_id']);

        if ($source->id === $destination->id) {
            throw ValidationException::withMessages(['destination_business_unit_id' => 'واحد مقصد باید با واحد مبدأ متفاوت باشد.']);
        }

        $product = Product::query()->where('is_active', true)->findOrFail($data['product_id']);
        $variant = null;
        if (!empty($data['product_variant_id'])) {
            $variant = ProductVariant::query()
                ->where('product_id', $product->id)
                ->where('is_active', true)
                ->findOrFail($data['product_variant_id']);
        } elseif ($product->variants()->where('is_active', true)->exists()) {
            throw ValidationException::withMessages(['product_variant_id' => 'برای این محصول باید تنوع موردنظر را انتخاب کنید.']);
        }

        DB::transaction(function () use ($data, $source, $destination, $product, $variant, $inventory, $request) {
            $stock = BusinessUnitStock::query()
                ->where('business_unit_id', $source->id)
                ->where('product_id', $product->id)
                ->when($variant, fn ($query) => $query->where('product_variant_id', $variant->id), fn ($query) => $query->whereNull('product_variant_id'))
                ->lockForUpdate()
                ->first();

            $available = $inventory->availableInUnit($source->id, $product, $variant);
            if (!$stock || $available < (int) $data['quantity']) {
                throw ValidationException::withMessages(['quantity' => 'موجودی آزاد واحد مبدأ برای این انتقال کافی نیست.']);
            }

            $transfer = BusinessUnitTransfer::create([
                'transfer_number' => 'TR-'.now()->format('ymd').'-'.Str::upper(Str::random(8)),
                'order_id' => null,
                'source_business_unit_id' => $source->id,
                'destination_business_unit_id' => $destination->id,
                'status' => 'pending',
                'created_by' => $request->user()->id,
                'note' => $data['note'] ?? 'انتقال داخلی بین واحدها',
            ]);

            BusinessUnitTransferItem::create([
                'business_unit_transfer_id' => $transfer->id,
                'product_id' => $product->id,
                'product_variant_id' => $variant?->id,
                'quantity' => (int) $data['quantity'],
            ]);
        }, 3);

        return back()->with('success', 'حواله انتقال داخلی ایجاد شد و موجودی آن تا زمان ارسال از موجودی آزاد مبدأ کنار گذاشته شد.');
    }

    public function cancel(Request $request, BusinessUnitTransfer $businessUnitTransfer)
    {
        abort_unless(
            (int) $request->session()->get('active_business_unit_id') === (int) $businessUnitTransfer->source_business_unit_id,
            403,
            'برای لغو حواله باید واحد مبدأ را فعال کنید.'
        );

        DB::transaction(function () use ($businessUnitTransfer) {
            $locked = BusinessUnitTransfer::query()->whereKey($businessUnitTransfer->id)->lockForUpdate()->firstOrFail();
            if ($locked->order_id || $locked->status !== 'pending') {
                throw ValidationException::withMessages(['transfer' => 'فقط حواله دستی در انتظار ارسال قابل لغو است.']);
            }
            $locked->update(['status' => 'cancelled']);
        });

        return back()->with('success', 'حواله لغو شد و موجودی آن دوباره آزاد شد.');
    }

    public function dispatch(
        Request $request,
        BusinessUnitTransfer $businessUnitTransfer,
        UnitOrderLifecycleService $lifecycle
    ) {
        abort_unless(
            (int) $request->session()->get('active_business_unit_id') === (int) $businessUnitTransfer->source_business_unit_id,
            403,
            'برای ارسال حواله باید واحد مبدأ را در پنل فعال کنید.'
        );

        try {
            $updatedTransfer = $lifecycle->dispatchTransfer($businessUnitTransfer, $request->user()->id);
            if (!$updatedTransfer->order_id) {
                app(BaleNotificationService::class)->notifyTransferDispatched($updatedTransfer);
            }
        } catch (RuntimeException $exception) {
            return back()->withErrors(['transfer' => $exception->getMessage()]);
        }

        return back()->with('success', 'حواله با موفقیت ارسال شد.');
    }

    public function receive(
        Request $request,
        BusinessUnitTransfer $businessUnitTransfer,
        UnitOrderLifecycleService $lifecycle
    ) {
        abort_unless(
            (int) $request->session()->get('active_business_unit_id') === (int) $businessUnitTransfer->destination_business_unit_id,
            403,
            'برای دریافت حواله باید واحد مقصد را در پنل فعال کنید.'
        );

        try {
            $updatedTransfer = $lifecycle->receiveTransfer($businessUnitTransfer, $request->user()->id);
            if (!$updatedTransfer->order_id) {
                app(BaleNotificationService::class)->notifyTransferReceived($updatedTransfer);
            }
        } catch (RuntimeException $exception) {
            return back()->withErrors(['transfer' => $exception->getMessage()]);
        }

        return back()->with('success', 'حواله دریافت شد و موجودی واحد مقصد به‌روزرسانی شد.');
    }
}
