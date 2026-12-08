<?php

namespace App\Services\Bale;

use App\Models\Product;
use App\Models\User;
use App\Services\BaleBotService;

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

        $lines = $products->flatMap(function (Product $product) {
            if ($product->variants->isNotEmpty()) {
                return $product->variants->map(fn ($variant) => $product->name.' · '.$variant->name.' | موجودی: '.(int) $variant->stock);
            }
            return [$product->name.' | '.($product->sku ?: 'بدون SKU').' | موجودی: '.(int) $product->stock];
        });

        $buttons = $user->hasPermission('inventory.manage') ? $products->map(fn (Product $product) => [[
            'text' => 'اصلاح موجودی '.$product->name,
            'url' => route('admin.products.stock', $product, true),
        ]])->all() : [];

        $bot->sendMessage($chatId, $lines->isEmpty() ? 'محصولی با موجودی ۵ یا کمتر پیدا نشد.' : "هشدار موجودی کم:\n".implode("\n", $lines->all()), $buttons ? ['inline_keyboard' => $buttons] : []);
    }
}
