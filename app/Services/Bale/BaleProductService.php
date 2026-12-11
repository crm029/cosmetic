<?php

namespace App\Services\Bale;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\BaleBotService;
use Illuminate\Support\Facades\DB;

class BaleProductService
{
    public function prompt(BaleBotService $bot, User $user, string|int $chatId): void
    {
        abort_unless($user->hasPermission('catalog.view'), 403);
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
