<?php

namespace App\Services\Bale;

use App\Models\AdminAuditLog;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\BaleBotService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BaleInventoryService
{
    public function lowStock(BaleBotService $bot, User $user, string|int $chatId): void
    {
        abort_unless($user->hasPermission('inventory.view'), 403);
        $products = Product::where('is_active', true)
            ->where(fn ($query) => $query
                ->where(fn ($base) => $base->whereDoesntHave('variants', fn ($variant) => $variant->where('is_active', true))->where('stock', '<=', 5))
                ->orWhereHas('variants', fn ($variant) => $variant->where('is_active', true)->where('stock', '<=', 5)))
            ->with(['variants' => fn ($query) => $query->where('is_active', true)->where('stock', '<=', 5)])
            ->orderBy('name')->limit(15)->get();

        $lines = [];
        $buttons = [];
        foreach ($products as $product) {
            if ($product->variants->isNotEmpty()) {
                foreach ($product->variants as $variant) {
                    $lines[] = $product->name.' · '.$variant->name.' | موجودی: '.(int) $variant->stock;
                    if ($user->hasPermission('inventory.manage')) {
                        $buttons[] = [[
                            'text' => 'اصلاح '.$product->name.' · '.$variant->name,
                            'callback_data' => 'inventory.adjust.'.$product->id.'.'.$variant->id,
                        ]];
                    }
                }
            } else {
                $lines[] = $product->name.' | '.($product->sku ?: 'بدون SKU').' | موجودی: '.(int) $product->stock;
                if ($user->hasPermission('inventory.manage')) {
                    $buttons[] = [[
                        'text' => 'اصلاح موجودی '.$product->name,
                        'callback_data' => 'inventory.adjust.'.$product->id.'.0',
                    ]];
                }
            }
        }

        $bot->sendMessage(
            $chatId,
            $lines ? "هشدار موجودی کم:\n".implode("\n", $lines) : 'محصولی با موجودی ۵ یا کمتر پیدا نشد.',
            $buttons ? ['inline_keyboard' => $buttons] : []
        );
    }

    public function promptAdjustment(BaleBotService $bot, User $user, string|int $chatId): void
    {
        abort_unless($user->hasPermission('inventory.manage'), 403);
        DB::table('bale_subscribers')->where('bale_user_id', (string) $chatId)->update([
            'conversation_state' => 'inventory.search',
            'conversation_data' => json_encode([], JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
        $bot->sendMessage($chatId, 'نام محصول یا کد SKU را برای اصلاح موجودی ارسال کن:', [
            'inline_keyboard' => [[['text' => '↩️ انصراف و بازگشت به منو', 'callback_data' => 'conversation.cancel']]],
        ]);
    }

    public function startAdjustment(BaleBotService $bot, User $user, string|int $chatId, int $productId, int $variantId = 0): void
    {
        abort_unless($user->hasPermission('inventory.manage'), 403);
        $product = Product::where('is_active', true)->with('variants')->findOrFail($productId);
        $variant = $variantId ? $product->variants->first(fn ($item) => (int) $item->id === $variantId && $item->is_active) : null;
        abort_if($variantId && !$variant, 404);
        abort_if(!$variant && $product->variants->where('is_active', true)->isNotEmpty(), 422, 'برای این محصول باید تنوع انتخاب شود.');

        DB::table('bale_subscribers')->where('bale_user_id', (string) $chatId)->update([
            'conversation_state' => 'inventory.direction',
            'conversation_data' => json_encode([
                'product_id' => $product->id,
                'variant_id' => $variant?->id,
            ], JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);

        $name = $product->name.($variant ? ' · '.$variant->name : '');
        $stock = (int) ($variant ? $variant->stock : $product->stock);
        $bot->sendMessage($chatId, "اصلاح موجودی: {$name}\nموجودی فعلی: {$stock}\nنوع تغییر را انتخاب کن:", [
            'inline_keyboard' => [
                [['text' => '➕ افزایش موجودی', 'callback_data' => 'inventory.direction.add']],
                [['text' => '➖ کاهش موجودی', 'callback_data' => 'inventory.direction.remove']],
                [['text' => '↩️ انصراف و بازگشت به منو', 'callback_data' => 'conversation.cancel']],
            ],
        ]);
    }

    public function chooseDirection(BaleBotService $bot, User $user, string|int $chatId, string $direction): void
    {
        abort_unless($user->hasPermission('inventory.manage'), 403);
        abort_unless(in_array($direction, ['add', 'remove'], true), 422);
        $subscriber = DB::table('bale_subscribers')->where('bale_user_id', (string) $chatId)->first();
        abort_unless($subscriber && $subscriber->conversation_state === 'inventory.direction', 409);
        $data = (array) json_decode($subscriber->conversation_data ?: '{}', true);
        $data['direction'] = $direction;
        DB::table('bale_subscribers')->where('id', $subscriber->id)->update([
            'conversation_state' => 'inventory.quantity',
            'conversation_data' => json_encode($data, JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
        $bot->sendMessage($chatId, 'تعداد موردنظر را به‌صورت عدد صحیح ارسال کن:', ['inline_keyboard' => [[['text' => '↩️ انصراف و بازگشت به منو', 'callback_data' => 'conversation.cancel']]]]);
    }

    public function handleInput(BaleBotService $bot, User $user, string|int $chatId, string $text): bool
    {
        abort_unless($user->hasPermission('inventory.manage'), 403);
        $subscriber = DB::table('bale_subscribers')->where('bale_user_id', (string) $chatId)->first();
        if (!$subscriber || !str_starts_with((string) $subscriber->conversation_state, 'inventory.')) return false;

        $data = (array) json_decode($subscriber->conversation_data ?: '{}', true);
        if ($subscriber->conversation_state === 'inventory.search') {
            $term = mb_substr(trim($text), 0, 100);
            if ($term === '') {
                $bot->sendMessage($chatId, 'نام محصول یا کد SKU را ارسال کن:', [
                    'inline_keyboard' => [[['text' => '↩️ انصراف و بازگشت به منو', 'callback_data' => 'conversation.cancel']]],
                ]);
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
                            ->orWhereHas('variants', fn ($variant) => $variant->where('is_active', true)->where('name', 'like', '%'.$term.'%')))
                        ->with(['variants' => fn ($query) => $query->where('is_active', true)])
                        ->orderBy('name')->limit(8)->get();
            }

            if ($products->isEmpty()) {
                $bot->sendMessage($chatId, 'محصولی پیدا نشد. نام یا SKU دیگری ارسال کن:', [
                    'inline_keyboard' => [[['text' => '↩️ انصراف و بازگشت به منو', 'callback_data' => 'conversation.cancel']]],
                ]);
                return true;
            }

            $lines = [];
            $buttons = [];
            foreach ($products as $product) {
                if ($product->variants->isNotEmpty()) {
                    foreach ($product->variants as $variant) {
                        $lines[] = $product->name.' · '.$variant->name.' | SKU: '.($variant->sku ?: '—').' | موجودی: '.(int) $variant->stock;
                        $buttons[] = [['text' => 'اصلاح '.$product->name.' · '.$variant->name.' ('.$variant->stock.')', 'callback_data' => 'inventory.adjust.'.$product->id.'.'.$variant->id]];
                    }
                } else {
                    $lines[] = $product->name.' | SKU: '.($product->sku ?: '—').' | موجودی: '.(int) $product->stock;
                    $buttons[] = [['text' => 'اصلاح '.$product->name.' ('.$product->stock.')', 'callback_data' => 'inventory.adjust.'.$product->id.'.0']];
                }
            }
            $buttons[] = [['text' => '↩️ انصراف و بازگشت به منو', 'callback_data' => 'conversation.cancel']];
            $bot->sendMessage($chatId, "نتایج جست‌وجو؛ محصول یا تنوع موردنظر را انتخاب کن:\n".implode("\n", $lines), ['inline_keyboard' => $buttons]);
            return true;
        }

        if ($subscriber->conversation_state === 'inventory.quantity') {
            $normalized = strtr(trim($text), ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);
            if (!preg_match('/^[0-9]{1,7}$/', $normalized) || (int) $normalized < 1 || (int) $normalized > 1000000) {
                $bot->sendMessage($chatId, 'تعداد معتبر نیست. یک عدد صحیح بین ۱ تا ۱٬۰۰۰٬۰۰۰ ارسال کن.');
                return true;
            }
            $data['quantity'] = (int) $normalized;
            DB::table('bale_subscribers')->where('id', $subscriber->id)->update([
                'conversation_state' => 'inventory.note',
                'conversation_data' => json_encode($data, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
            $bot->sendMessage($chatId, 'توضیح علت این تغییر را بنویس. ثبت توضیح اجباری است:', ['inline_keyboard' => [[['text' => '↩️ انصراف و بازگشت به منو', 'callback_data' => 'conversation.cancel']]]]);
            return true;
        }

        if ($subscriber->conversation_state === 'inventory.note') {
            $note = trim($text);
            if (mb_strlen($note) < 3 || mb_strlen($note) > 500) {
                $bot->sendMessage($chatId, 'توضیح باید حداقل ۳ و حداکثر ۵۰۰ نویسه باشد. دوباره ارسال کن:');
                return true;
            }

            try {
                DB::transaction(function () use ($data, $note, $user) {
                $product = Product::whereKey((int) $data['product_id'])->lockForUpdate()->firstOrFail();
                $variant = null;
                if (!empty($data['variant_id'])) {
                    $variant = ProductVariant::where('product_id', $product->id)
                        ->whereKey((int) $data['variant_id'])
                        ->where('is_active', true)
                        ->lockForUpdate()
                        ->firstOrFail();
                }

                $previous = (int) ($variant ? $variant->stock : $product->stock);
                $delta = (int) $data['quantity'] * (($data['direction'] ?? '') === 'add' ? 1 : -1);
                $next = $previous + $delta;
                $reserved = (int) DB::table('stock_reservations')
                    ->where('product_id', $product->id)
                    ->when($variant, fn ($query) => $query->where('product_variant_id', $variant->id), fn ($query) => $query->whereNull('product_variant_id'))
                    ->whereNull('released_at')
                    ->whereNull('consumed_at')
                    ->where('expires_at', '>', now())
                    ->sum('quantity');

                if ($next < $reserved || $next < 0) {
                    throw ValidationException::withMessages(['stock' => 'موجودی جدید نمی‌تواند از رزروهای فعال کمتر یا منفی باشد.']);
                }

                if ($variant) $variant->update(['stock' => $next]);
                else $product->update(['stock' => $next]);

                StockMovement::create([
                    'product_id' => $product->id,
                    'product_variant_id' => $variant?->id,
                    'admin_user_id' => $user->id,
                    'type' => 'adjustment',
                    'source' => 'bale',
                    'quantity' => $delta,
                    'previous_stock' => $previous,
                    'new_stock' => $next,
                    'note' => $note,
                ]);

                AdminAuditLog::create([
                    'user_id' => $user->id,
                    'source' => 'bale',
                    'action' => 'inventory.adjusted',
                    'subject_type' => Product::class,
                    'subject_id' => $product->id,
                    'metadata' => [
                        'variant_id' => $variant?->id,
                        'quantity' => $delta,
                        'previous_stock' => $previous,
                        'new_stock' => $next,
                        'note' => $note,
                    ],
                ]);
                });
            } catch (ValidationException $exception) {
                $message = collect($exception->errors())->flatten()->first() ?: 'اصلاح موجودی انجام نشد.';
                $bot->sendMessage($chatId, $message);
                return true;
            }

            DB::table('bale_subscribers')->where('id', $subscriber->id)->update([
                'conversation_state' => null,
                'conversation_data' => null,
                'updated_at' => now(),
            ]);
            $bot->sendMessage($chatId, 'اصلاح موجودی ثبت شد و نام ثبت‌کننده، زمان، مقدار قبل و بعد و توضیحات در گزارش موجودی ذخیره شد. ✅');
            return true;
        }

        return false;
    }
}
