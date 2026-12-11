<?php

namespace App\Services\Bale;

use App\Models\AdminAuditLog;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\BaleBotService;
use Illuminate\Support\Facades\DB;

class BaleProductService
{
    public function prompt(BaleBotService $bot, User $user, string|int $chatId): void
    {
        abort_unless($user->hasPermission('catalog.view') || $user->hasPermission('catalog.manage'), 403);
        DB::table('bale_subscribers')->where('bale_user_id', (string) $chatId)->update([
            'conversation_state' => 'product.search',
            'conversation_data' => json_encode(['mode' => 'view'], JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
        $bot->sendMessage($chatId, 'نام محصول یا کد SKU را ارسال کن تا جست‌وجو کنم. برای خروج «لغو عملیات» را بزن.');
    }

    public function search(BaleBotService $bot, User $user, string|int $chatId, string $term): void
    {
        abort_unless($user->hasPermission('catalog.view'), 403);
        $term = mb_substr(trim($term), 0, 100);
        if ($term === '') {
            $bot->sendMessage($chatId, 'عبارت جست‌وجو خالی است؛ نام محصول یا SKU را ارسال کن.');
            return;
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

        $lines = [];
        $buttons = [];
        foreach ($products as $product) {
            if ($product->variants->isNotEmpty()) {
                $lines[] = $product->name.' | دارای تنوع';
                foreach ($product->variants as $variant) {
                    $price = $variant->price === null ? 'استعلام قیمت' : number_format($variant->price).' تومان';
                    $availability = (int) $variant->stock > 0 ? 'موجود' : 'ناموجود';
                    $lines[] = '  • '.$variant->name.' | SKU: '.($variant->sku ?: '—').' | '.$price.' | موجودی: '.(int) $variant->stock.' ('.$availability.')';
                }
            } else {
                $price = $product->price === null ? 'استعلام قیمت' : number_format($product->price).' تومان';
                $availability = (int) $product->stock > 0 ? 'موجود' : 'ناموجود';
                $lines[] = $product->name.' | '.($product->sku ?: 'بدون SKU').' | '.$price.' | موجودی: '.(int) $product->stock.' ('.$availability.')';
            }

            $row = [];
            if ($user->hasPermission('catalog.manage')) {
                $row[] = ['text' => 'ویرایش سریع '.$product->name, 'callback_data' => 'products.edit.'.$product->id];
            }
            $row[] = ['text' => 'مشاهده محصول', 'url' => route('products.show', $product, true)];
            $buttons[] = $row;
        }

        $bot->sendMessage(
            $chatId,
            empty($lines) ? 'محصولی با این نام یا کد پیدا نشد.' : "نتیجه جست‌وجو:\n".implode("\n", $lines),
            $buttons ? ['inline_keyboard' => $buttons] : []
        );
    }

    public function startEdit(BaleBotService $bot, User $user, string|int $chatId, int $productId): void
    {
        abort_unless($user->hasPermission('catalog.manage'), 403);
        $product = Product::findOrFail($productId);
        $bot->sendMessage($chatId, 'ویرایش سریع محصول: '.$product->name.'\nفیلدی را برای تغییر انتخاب کن:', [
            'inline_keyboard' => [
                [['text' => 'برند', 'callback_data' => 'products.field.'.$product->id.'.brand']],
                [['text' => 'قیمت فروش', 'callback_data' => 'products.field.'.$product->id.'.price']],
                [['text' => 'توضیح کوتاه', 'callback_data' => 'products.field.'.$product->id.'.short_description']],
                [['text' => 'توضیحات کامل', 'callback_data' => 'products.field.'.$product->id.'.description']],
                [['text' => 'وضعیت انتشار', 'callback_data' => 'products.active.'.$product->id]],
                [['text' => 'بازکردن صفحه کامل ویرایش سایت', 'url' => route('admin.products.edit', $product, true)]],
            ],
        ]);
    }

    public function chooseField(BaleBotService $bot, User $user, string|int $chatId, int $productId, string $field): void
    {
        abort_unless($user->hasPermission('catalog.manage'), 403);
        abort_unless(in_array($field, ['brand', 'price', 'short_description', 'description'], true), 422);
        $product = Product::findOrFail($productId);
        DB::table('bale_subscribers')->where('bale_user_id', (string) $chatId)->update([
            'conversation_state' => 'product.edit',
            'conversation_data' => json_encode(['product_id' => $product->id, 'field' => $field], JSON_UNESCAPED_UNICODE),
            'updated_at' => now(),
        ]);
        $labels = ['brand' => 'برند', 'price' => 'قیمت فروش به تومان', 'short_description' => 'توضیح کوتاه', 'description' => 'توضیحات کامل'];
        $bot->sendMessage($chatId, 'مقدار جدید «'.$labels[$field].'» برای '.$product->name.' را ارسال کن:');
    }

    public function toggleActive(BaleBotService $bot, User $user, string|int $chatId, int $productId): void
    {
        abort_unless($user->hasPermission('catalog.manage'), 403);
        $product = Product::findOrFail($productId);
        $product->update(['is_active' => !$product->is_active]);
        AdminAuditLog::create([
            'user_id' => $user->id,
            'source' => 'bale',
            'action' => 'product.quick_edit',
            'subject_type' => Product::class,
            'subject_id' => $product->id,
            'metadata' => ['field' => 'is_active', 'value' => (bool) $product->is_active],
        ]);
        $bot->sendMessage($chatId, 'وضعیت انتشار محصول «'.$product->name.'» '.($product->is_active ? 'فعال' : 'غیرفعال').' شد.');
    }

    public function handleEditInput(BaleBotService $bot, User $user, string|int $chatId, string $value): bool
    {
        abort_unless($user->hasPermission('catalog.manage'), 403);
        $subscriber = DB::table('bale_subscribers')->where('bale_user_id', (string) $chatId)->first();
        if (!$subscriber || $subscriber->conversation_state !== 'product.edit') return false;
        $data = (array) json_decode($subscriber->conversation_data ?: '{}', true);
        $product = Product::findOrFail((int) ($data['product_id'] ?? 0));
        $field = (string) ($data['field'] ?? '');

        if ($field === 'brand') {
            $value = trim($value);
            if (mb_strlen($value) > 120) {
                $bot->sendMessage($chatId, 'نام برند نباید بیشتر از ۱۲۰ نویسه باشد. دوباره ارسال کن:');
                return true;
            }
            $product->update(['brand' => $value ?: null]);
        } elseif ($field === 'price') {
            $normalized = strtr($value, ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);
            $digits = preg_replace('/[^0-9]/', '', $normalized);
            if ($digits === '' || (int) $digits > 1000000000000) {
                $bot->sendMessage($chatId, 'قیمت معتبر نیست. مبلغ را به تومان و با عدد ارسال کن:');
                return true;
            }
            $product->update(['price' => (int) $digits]);
            $value = (string) $digits;
        } elseif ($field === 'short_description' || $field === 'description') {
            $value = trim($value);
            $max = $field === 'short_description' ? 500 : 10000;
            if (mb_strlen($value) > $max) {
                $bot->sendMessage($chatId, 'متن بیش از حد طولانی است. دوباره کوتاه‌تر ارسال کن:');
                return true;
            }
            $product->update([$field => $value ?: null]);
        } else {
            $bot->sendMessage($chatId, 'فیلد ویرایش معتبر نیست. دوباره از جست‌وجوی محصول شروع کن.');
            return true;
        }

        AdminAuditLog::create([
            'user_id' => $user->id,
            'source' => 'bale',
            'action' => 'product.quick_edit',
            'subject_type' => Product::class,
            'subject_id' => $product->id,
            'metadata' => ['field' => $field, 'value' => $value],
        ]);

        DB::table('bale_subscribers')->where('id', $subscriber->id)->update([
            'conversation_state' => null,
            'conversation_data' => null,
            'updated_at' => now(),
        ]);
        $bot->sendMessage($chatId, 'تغییر محصول «'.$product->name.'» ذخیره شد. ✅');
        return true;
    }
}
