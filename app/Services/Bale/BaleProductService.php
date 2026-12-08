<?php

namespace App\Services\Bale;

use App\Models\Product;
use App\Models\User;
use App\Services\BaleBotService;

class BaleProductService
{
    public function prompt(BaleBotService $bot, User $user, string|int $chatId): void
    {
        abort_unless($user->hasPermission('catalog.view'), 403);
        $bot->sendMessage($chatId, 'نام محصول یا کد SKU را ارسال کن تا جست‌وجو کنم.');
    }

    public function search(BaleBotService $bot, User $user, string|int $chatId, string $term): void
    {
        abort_unless($user->hasPermission('catalog.view'), 403);
        $term = mb_substr($term, 0, 100);
        $products = Product::where('is_active', true)
            ->where(fn ($query) => $query->where('name', 'like', '%'.$term.'%')->orWhere('sku', 'like', '%'.$term.'%'))
            ->limit(8)->get();

        $lines = $products->map(fn (Product $product) =>
            $product->name.' | '.($product->sku ?: 'بدون SKU').' | '.($product->price === null ? 'استعلام قیمت' : number_format($product->price).' تومان').' | موجودی: '.(int) $product->stock
        );
        $buttons = $products->map(fn (Product $product) => [[
            'text' => ($user->hasPermission('catalog.manage') ? 'ویرایش ' : 'مشاهده ').$product->name,
            'url' => $user->hasPermission('catalog.manage')
                ? route('admin.products.edit', $product, true)
                : route('products.show', $product, true),
        ]])->all();

        $bot->sendMessage($chatId, $lines->isEmpty() ? 'محصولی با این نام یا کد پیدا نشد.' : "نتیجه جست‌وجو:\n".implode("\n", $lines->all()), $buttons ? ['inline_keyboard' => $buttons] : []);
    }
}
