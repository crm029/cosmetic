<?php

namespace App\Http\Controllers;

use App\Models\BusinessUnit;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InventoryReportController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'source' => ['nullable', 'in:web,bale,system'],
            'type' => ['nullable', 'in:initial,adjustment,sale,order,transfer_in,transfer_out'],
            'business_unit_id' => ['nullable', 'integer', 'exists:business_units,id'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $movements = StockMovement::with(['product', 'variant', 'admin', 'order', 'businessUnit'])
            ->when(!empty($filters['q']), function ($query) use ($filters) {
                $term = '%'.$filters['q'].'%';
                $query->whereHas('product', fn ($product) => $product->where('name', 'like', $term)->orWhere('sku', 'like', $term));
            })
            ->when(!empty($filters['source']), fn ($query) => $query->where('source', $filters['source']))
            ->when(!empty($filters['business_unit_id']), fn ($query) => $query->where('business_unit_id', $filters['business_unit_id']))
            ->when(!empty($filters['type']), fn ($query) => $query->where('type', $filters['type']))
            ->when(!empty($filters['from']), fn ($query) => $query->whereDate('created_at', '>=', $filters['from']))
            ->when(!empty($filters['to']), fn ($query) => $query->whereDate('created_at', '<=', $filters['to']))
            ->latest()
            ->paginate(40)
            ->withQueryString();

        return view('admin.reports.inventory', [
            'movements' => $movements,
            'filters' => $filters,
            'products' => Product::orderBy('name')->get(['id', 'name']),
            'businessUnits' => BusinessUnit::orderBy('name')->get(['id', 'name']),
        ]);
    }
}
