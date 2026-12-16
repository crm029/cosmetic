<?php

namespace App\Services\Bale;

use App\Models\AdminAuditLog;
use App\Models\BusinessUnit;
use App\Models\BusinessUnitStock;
use App\Models\PosSale;
use App\Models\PosSaleItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\BaleBotService;
use App\Services\StockReservationService;
use App\Services\UnitInventoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BalePosService
{
    public function __construct(private readonly BaleNotificationService $notifications)
    {
    }

    public function start(BaleBotService $bot, User $user, string|int $chatId): void
    {
        $units = $this->allowedUnits($user);
        $hasMemberships = $user->businessUnits()->exists();
        $isGlobalManager = !$hasMemberships && ($user->is_admin || $user->hasRole('admin')) && $user->hasPermission('sales.create');

        if ($isGlobalManager) $units = BusinessUnit::query()->where('is_active', true)->orderBy('fulfillment_priority')->orderBy('id')->get();

        abort_unless($user->is_super_admin || $isGlobalManager || $units->isNotEmpty() || (!$hasMemberships && $user->hasPermission('sales.create')), 403);

        if ($units->count() > 1) {
            DB::table('bale_subscribers')->where('bale_user_id', (string) $chatId)->update([
                'conversation_state' => 'pos.choose_unit',
                'conversation_data' => json_encode([], JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);

            $buttons = $units->map(fn ($unit) => [[
                'text' => $unit->name,
                'callback_data' => 'pos.unit.'.$unit->id,
            ]])->values()->all();
            $buttons[] = [['text' => '↩️ انصراف و بازگشت به منو', 'callback_data' => 'conversation.cancel']];
            $bot->sendMessage($chatId, 'فروش حضوری را برای کدام واحد ثبت می‌کنی؟', ['inline_keyboard' => $buttons]);
            return;
        }

        $data = $units->isNotEmpty() ? ['business_unit_id' => $units->first()->id] : [];
        DB::table('bale_subscribers')->where('bale_user_id', (string) $chatId)->update([
            'conversation_state' => 'pos.search',
            'conversation_data' => json_encode($data, JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
        $bot->sendMessage($chatId, 'برای ثبت فروش حضوری، نام محصول یا کد SKU را ارسال کن:', ['inline_keyboard' => [[['text' => '↩️ انصراف و بازگشت به منو', 'callback_data' => 'conversation.cancel']]]]);
    }

    public function selectUnit(BaleBotService $bot, User $user, string|int $chatId, int $businessUnitId): void
    {
        $unit = BusinessUnit::query()->where('is_active', true)->findOrFail($businessUnitId);
        abort_unless(
            $user->is_super_admin
            || ($user->businessUnits()->exists() && $user->hasPermissionInUnit('sales.create', $unit))
            || (!$user->businessUnits()->exists() && ($user->is_admin || $user->hasRole('admin')) && $user->hasPermission('sales.create')),
            403
        );

        DB::table('bale_subscribers')->where('bale_user_id', (string) $chatId)->update([
            'conversation_state' => 'pos.search',
            'conversation_data' => json_encode(['business_unit_id' => $unit->id], JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);

        $bot->sendMessage($chatId, 'واحد انتخاب‌شده: '.$unit->name."\nحالا نام محصول یا کد SKU را ارسال کن:", ['inline_keyboard' => [[['text' => '↩️ انصراف و بازگشت به منو', 'callback_data' => 'conversation.cancel']]]]);
    }

    private function allowedUnits(User $user)
    {
        $units = BusinessUnit::query()->where('is_active', true)->orderBy('fulfillment_priority')->orderBy('id')->get();
        if ($user->is_super_admin) return $units;

        return $units->filter(fn ($unit) => $user->hasPermissionInUnit('sales.create', $unit))->values();
    }

    public function handleInput(BaleBotService $bot, User $user, string|int $chatId, string $text): bool
    {
        $subscriber = DB::table('bale_subscribers')->where('bale_user_id', (string) $chatId)->first();
        if (!$subscriber || !str_starts_with((string) $subscriber->conversation_state, 'pos.')) return false;
        $data = (array) json_decode($subscriber->conversation_data ?: '{}', true);
        if ($subscriber->conversation_state === 'pos.choose_unit') {
            $bot->sendMessage($chatId, 'لطفاً یکی از واحدهای نمایش‌داده‌شده را انتخاب کن.');
            return true;
        }
        $this->assertCanUsePos($user, $data);

        if ($subscriber->conversation_state === 'pos.search') {
            $term = mb_substr(trim($text), 0, 100);
            if ($term === '') {
                $bot->sendMessage($chatId, 'نام محصول یا SKU را ارسال کن:');
                return true;
            }
            $exactVariant = ProductVariant::query()
                ->where('sku', $term)
                ->where('is_active', true)
                ->whereHas('product', fn ($query) => $query->where('is_active', true))
                ->first();

            if ($exactVariant) {
                $products = Product::whereKey($exactVariant->product_id)
                    ->with(['variants' => fn ($query) => $query->whereKey($exactVariant->id)->where('is_active', true)])
                    ->get();
            } else {
                $exactProduct = Product::where('is_active', true)
                    ->where('sku', $term)
                    ->with(['variants' => fn ($query) => $query->where('is_active', true)])
                    ->first();

                $products = $exactProduct
                    ? collect([$exactProduct])
                    : Product::where('is_active', true)
                        ->where(fn ($query) => $query->where('name', 'like', '%'.$term.'%')
                            ->orWhereHas('variants', fn ($variant) => $variant->where('is_active', true)->where('name', 'like', '%'.$term.'%'))
                        )
                        ->with(['variants' => fn ($query) => $query->where('is_active', true)])
                        ->orderBy('name')->limit(8)->get();
            }

            if ($products->isEmpty()) {
                $bot->sendMessage($chatId, 'محصولی پیدا نشد. نام یا SKU دیگری ارسال کن:', ['inline_keyboard' => [[['text' => '↩️ انصراف و بازگشت به منو', 'callback_data' => 'conversation.cancel']]]]);
                return true;
            }

            $reservations = app(StockReservationService::class);
            $inventory = app(UnitInventoryService::class);
            $unitId = (int) ($data['business_unit_id'] ?? 0);
            $buttons = [];
            foreach ($products as $product) {
                if ($product->variants->isNotEmpty()) {
                    foreach ($product->variants as $variant) {
                        $price = $variant->price === null ? 'قیمت نامشخص' : number_format($variant->price).' تومان';
                        $available = $inventory->hasUnitStock($product, $variant)
                            ? ($unitId > 0 ? $inventory->availableInUnit($unitId, $product, $variant) : 0)
                            : $reservations->availableQuantity($product, $variant);
                        $buttons[] = [[
                            'text' => $product->name.' · '.$variant->name.' | SKU: '.($variant->sku ?: '—').' | '.$price.' | موجودی آزاد '.$available,
                            'callback_data' => 'pos.select.'.$product->id.'.'.$variant->id,
                        ]];
                    }
                } else {
                    $price = $product->price === null ? 'قیمت نامشخص' : number_format($product->price).' تومان';
                    $available = $inventory->hasUnitStock($product)
                        ? ($unitId > 0 ? $inventory->availableInUnit($unitId, $product) : 0)
                        : $reservations->availableQuantity($product);
                    $buttons[] = [[
                        'text' => $product->name.' | SKU: '.($product->sku ?: '—').' | '.$price.' | موجودی آزاد '.$available,
                        'callback_data' => 'pos.select.'.$product->id.'.0',
                    ]];
                }
            }
            $buttons[] = [['text' => '↩️ انصراف و بازگشت به منو', 'callback_data' => 'conversation.cancel']];
            $bot->sendMessage($chatId, 'محصول موردنظر را انتخاب کن:', ['inline_keyboard' => $buttons]);
            return true;
        }

        if ($subscriber->conversation_state === 'pos.quantity') {
            if (!preg_match('/^[0-9]{1,3}$/', trim($text)) || (int) $text < 1 || (int) $text > 100) {
                $bot->sendMessage($chatId, 'تعداد باید عددی بین ۱ تا ۱۰۰ باشد. دوباره ارسال کن:', ['inline_keyboard' => [[['text' => '↩️ انصراف و بازگشت به منو', 'callback_data' => 'conversation.cancel']]]]);
                return true;
            }
            $data['quantity'] = (int) $text;
            DB::table('bale_subscribers')->where('id', $subscriber->id)->update([
                'conversation_state' => 'pos.price_mode',
                'conversation_data' => json_encode($data, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
            $buttons = [];
            if (isset($data['website_price']) && $data['website_price'] !== null) {
                $buttons[] = [['text' => 'ثبت با قیمت سایت ('.number_format($data['website_price']).' تومان)', 'callback_data' => 'pos.price.website']];
            }
            $buttons[] = [['text' => 'ثبت با قیمت دیگر', 'callback_data' => 'pos.price.custom']];
            $buttons[] = [['text' => '↩️ انصراف و بازگشت به منو', 'callback_data' => 'conversation.cancel']];
            $bot->sendMessage($chatId, 'قیمت فروش را انتخاب کن:', ['inline_keyboard' => $buttons]);
            return true;
        }

        if ($subscriber->conversation_state === 'pos.custom_price') {
            $normalized = strtr($text, ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);
            $price = preg_replace('/[^0-9]/', '', $normalized);
            if ($price === '' || (int) $price < 0 || (int) $price > 1000000000000) {
                $bot->sendMessage($chatId, 'قیمت معتبر نیست. مبلغ نهایی هر واحد را به تومان و فقط با عدد ارسال کن:');
                return true;
            }
            $data['unit_price'] = (int) $price;
            DB::table('bale_subscribers')->where('id', $subscriber->id)->update([
                'conversation_state' => 'pos.payment_mode',
                'conversation_data' => json_encode($data, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
            $this->askPaymentMethod($bot, $chatId);
            return true;
        }

        return false;
    }

    public function selectProduct(BaleBotService $bot, User $user, string|int $chatId, int $productId, int $variantId = 0): void
    {
        $subscriber = DB::table('bale_subscribers')->where('bale_user_id', (string) $chatId)->first();
        $conversationData = (array) json_decode($subscriber?->conversation_data ?: '{}', true);
        $this->assertCanUsePos($user, $conversationData);
        $product = Product::with('variants')->where('is_active', true)->findOrFail($productId);
        $variant = $variantId ? $product->variants->firstWhere('id', $variantId) : null;
        abort_if($variantId && (!$variant || !$variant->is_active), 404);
        abort_if(!$variant && $product->variants->where('is_active', true)->isNotEmpty(), 422);

        $unitId = (int) ($conversationData['business_unit_id'] ?? 0);
        $inventory = app(UnitInventoryService::class);
        $available = $inventory->hasUnitStock($product, $variant)
            ? ($unitId > 0 ? $inventory->availableInUnit($unitId, $product, $variant) : 0)
            : app(StockReservationService::class)->availableQuantity($product, $variant);
        if ($available < 1) {
            $bot->sendMessage($chatId, 'موجودی آزاد این کالا برای فروش حضوری کافی نیست؛ ممکن است موجودی آن برای سفارش‌های اینترنتی رزرو شده باشد.');
            return;
        }

        $data = [
            'product_id' => $product->id,
            'variant_id' => $variant?->id,
            'product_name' => $product->name,
            'variant_name' => $variant?->name,
            'website_price' => $variant ? $variant->price : $product->price,
            'business_unit_id' => $unitId ?: null,
            'unit_managed' => $inventory->hasUnitStock($product, $variant),
        ];
        DB::table('bale_subscribers')->where('bale_user_id', (string) $chatId)->update([
            'conversation_state' => 'pos.quantity',
            'conversation_data' => json_encode($data, JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
        $name = $product->name.($variant ? ' · '.$variant->name : '');
        $sku = $variant?->sku ?: $product->sku ?: 'ثبت نشده';
        $price = $data['website_price'] === null ? 'قیمت سایت ثبت نشده' : number_format($data['website_price']).' تومان';
        $bot->sendMessage($chatId, "محصول: {$name}\nSKU: {$sku}\nقیمت سایت: {$price}\nموجودی آزاد: {$available}\nتعداد فروش را وارد کن:");
    }

    public function choosePrice(BaleBotService $bot, User $user, string|int $chatId, string $mode): void
    {
        $subscriber = DB::table('bale_subscribers')->where('bale_user_id', (string) $chatId)->first();
        abort_unless($subscriber && $subscriber->conversation_state === 'pos.price_mode', 409);
        $data = (array) json_decode($subscriber->conversation_data ?: '{}', true);
        $this->assertCanUsePos($user, $data);
        if ($mode === 'website') {
            abort_if(!isset($data['website_price']) || $data['website_price'] === null, 422);
            $data['unit_price'] = (int) $data['website_price'];
            DB::table('bale_subscribers')->where('id', $subscriber->id)->update([
                'conversation_state' => 'pos.payment_mode',
                'conversation_data' => json_encode($data, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
            $this->askPaymentMethod($bot, $chatId);
            return;
        }

        DB::table('bale_subscribers')->where('id', $subscriber->id)->update([
            'conversation_state' => 'pos.custom_price',
            'updated_at' => now(),
        ]);
        $bot->sendMessage($chatId, 'قیمت نهایی فروش هر واحد را به تومان وارد کن؛ می‌تواند کمتر یا بیشتر از قیمت سایت باشد:', ['inline_keyboard' => [[['text' => '↩️ انصراف و بازگشت به منو', 'callback_data' => 'conversation.cancel']]]]);
    }

    public function choosePayment(BaleBotService $bot, User $user, string|int $chatId, string $method): void
    {
        abort_unless(in_array($method, ['cash', 'card'], true), 422);
        $subscriber = DB::table('bale_subscribers')->where('bale_user_id', (string) $chatId)->first();
        abort_unless($subscriber && $subscriber->conversation_state === 'pos.payment_mode', 409);
        $data = (array) json_decode($subscriber->conversation_data ?: '{}', true);
        $this->assertCanUsePos($user, $data);
        $data['payment_method'] = $method;

        $sale = DB::transaction(function () use ($data, $user) {
            $product = Product::whereKey((int) $data['product_id'])->where('is_active', true)->lockForUpdate()->firstOrFail();
            $variant = null;
            if (!empty($data['variant_id'])) {
                $variant = ProductVariant::where('product_id', $product->id)->whereKey((int) $data['variant_id'])->where('is_active', true)->lockForUpdate()->firstOrFail();
            } elseif ($product->variants()->where('is_active', true)->exists()) {
                throw ValidationException::withMessages(['product' => 'برای این محصول باید تنوع انتخاب شود.']);
            }

            $quantity = (int) $data['quantity'];
            $unitId = (int) ($data['business_unit_id'] ?? 0);
            $inventory = app(UnitInventoryService::class);
            $unitManaged = $inventory->hasUnitStock($product, $variant);
            $unitStock = null;

            if ($unitManaged) {
                if ($unitId < 1) {
                    throw ValidationException::withMessages(['stock' => 'برای فروش این کالا باید ابتدا واحد فروش را انتخاب کنید.']);
                }
                $unitStock = BusinessUnitStock::query()
                    ->where('business_unit_id', $unitId)
                    ->where('product_id', $product->id)
                    ->when($variant, fn ($query) => $query->where('product_variant_id', $variant->id), fn ($query) => $query->whereNull('product_variant_id'))
                    ->lockForUpdate()
                    ->first();
                $available = $unitStock ? $inventory->availableInUnit($unitId, $product, $variant) : 0;
                $previous = (int) ($unitStock?->quantity ?? 0);
            } else {
                $previous = (int) ($variant ? $variant->stock : $product->stock);
                $reserved = (int) DB::table('stock_reservations')
                    ->whereNull('business_unit_id')
                    ->where('product_id', $product->id)
                    ->when($variant, fn ($query) => $query->where('product_variant_id', $variant->id), fn ($query) => $query->whereNull('product_variant_id'))
                    ->whereNull('released_at')->whereNull('consumed_at')->where('expires_at', '>', now())
                    ->sum('quantity');
                $available = max(0, $previous - $reserved);
            }

            if ($available < $quantity) {
                throw ValidationException::withMessages(['stock' => 'موجودی آزاد برای این فروش کافی نیست.']);
            }

            $unitPrice = (int) $data['unit_price'];
            $total = $unitPrice * $quantity;
            $receipt = app(\App\Services\PosOrderSyncService::class)->generateNumber();
            $sale = PosSale::create([
                'receipt_number' => $receipt,
                'seller_user_id' => $user->id,
                'business_unit_id' => $unitId ?: null,
                'payment_method' => $data['payment_method'],
                'subtotal' => $total,
                'discount_amount' => 0,
                'total' => $total,
                'status' => 'completed',
            ]);

            $next = $previous - $quantity;
            if ($unitManaged) {
                $unitStock->update(['quantity' => $next]);
            } elseif ($variant) {
                $variant->update(['stock' => $next]);
            } else {
                $product->update(['stock' => $next]);
            }

            PosSaleItem::create([
                'pos_sale_id' => $sale->id,
                'product_id' => $product->id,
                'product_variant_id' => $variant?->id,
                'product_name' => $product->name,
                'variant_name' => $variant?->name,
                'sku' => $variant?->sku ?: $product->sku,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'line_total' => $total,
            ]);

            StockMovement::create([
                'product_id' => $product->id,
                'product_variant_id' => $variant?->id,
                'admin_user_id' => $user->id,
                'business_unit_id' => $unitManaged ? $unitId : null,
                'type' => 'sale',
                'source' => 'bale',
                'quantity' => -$quantity,
                'previous_stock' => $previous,
                'new_stock' => $next,
                'note' => 'فروش حضوری از بله '.$receipt,
            ]);

            app(\App\Services\PosOrderSyncService::class)->createOrder($sale->load('items'), $user, 'ثبت فروش حضوری از ربات بله');

            AdminAuditLog::create([
                'user_id' => $user->id,
                'source' => 'bale',
                'action' => 'pos.sale.created',
                'subject_type' => PosSale::class,
                'subject_id' => $sale->id,
                'metadata' => ['receipt_number' => $receipt, 'total' => $total, 'payment_method' => $data['payment_method']],
            ]);

            return $sale->load('items', 'seller');
        });

        DB::table('bale_subscribers')->where('bale_user_id', (string) $chatId)->update([
            'conversation_state' => null,
            'conversation_data' => null,
            'updated_at' => now(),
        ]);

        $itemLines = $sale->items->map(fn ($item) => $item->product_name.($item->variant_name ? ' · '.$item->variant_name : '').' × '.$item->quantity.' | '.number_format($item->unit_price).' تومان');
        $details = "🧾 فروش حضوری ثبت شد\nفاکتور: {$sale->receipt_number}\nفروشنده: {$user->name}\n".implode("\n", $itemLines->all())."\nمبلغ نهایی: ".number_format($sale->total)." تومان";
        $this->notifications->notifyAdminsAndSuperAdmins($details);
        $bot->sendMessage($chatId, $details."\nموجودی انبار به‌روزرسانی شد. ✅");
    }

    private function assertCanUsePos(User $user, array $data): void
    {
        $unitId = (int) ($data['business_unit_id'] ?? 0);
        if ($unitId > 0) {
            $unit = BusinessUnit::query()->where('is_active', true)->findOrFail($unitId);
            abort_unless(
                $user->is_super_admin
                || ($user->businessUnits()->exists() && $user->hasPermissionInUnit('sales.create', $unit))
                || (!$user->businessUnits()->exists() && ($user->is_admin || $user->hasRole('admin')) && $user->hasPermission('sales.create')),
                403
            );
            return;
        }

        abort_unless($user->is_super_admin || (!$user->businessUnits()->exists() && $user->hasPermission('sales.create')), 403);
    }

    private function askPaymentMethod(BaleBotService $bot, string|int $chatId): void
    {
        $bot->sendMessage($chatId, 'روش پرداخت را انتخاب کن:', [
            'inline_keyboard' => [
                [['text' => 'نقدی', 'callback_data' => 'pos.payment.cash']],
                [['text' => 'کارت‌خوان', 'callback_data' => 'pos.payment.card']],
                [['text' => '↩️ انصراف و بازگشت به منو', 'callback_data' => 'conversation.cancel']],
            ],
        ]);
    }
}
