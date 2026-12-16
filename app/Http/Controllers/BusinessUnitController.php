<?php

namespace App\Http\Controllers;

use App\Models\BusinessUnit;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class BusinessUnitController extends Controller
{
    public function index(): View
    {
        return view('admin.business-units.index', [
            'units' => BusinessUnit::withCount('users')->orderBy('name')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'unit_type' => ['nullable', 'string', 'max:30'],
            'fulfillment_priority' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);
        $base = Str::slug($data['name']) ?: 'unit';
        $code = $base;
        $suffix = 2;
        while (BusinessUnit::where('code', $code)->exists()) {
            $code = $base.'-'.$suffix++;
        }

        BusinessUnit::create([
            'name' => $data['name'],
            'code' => $code,
            'unit_type' => $data['unit_type'] ?? 'retail',
            'fulfillment_priority' => $data['fulfillment_priority'] ?? 100,
            'is_active' => true,
        ]);

        return back()->with('success', 'واحد تجاری ایجاد شد.');
    }

    public function update(Request $request, BusinessUnit $businessUnit)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'unit_type' => ['nullable', 'string', 'max:30'],
            'fulfillment_priority' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);
        $businessUnit->update([
            'name' => $data['name'],
            'unit_type' => $data['unit_type'] ?? 'retail',
            'fulfillment_priority' => $data['fulfillment_priority'] ?? 100,
        ]);

        return back()->with('success', 'نام واحد تجاری تغییر کرد.');
    }

    public function toggle(BusinessUnit $businessUnit)
    {
        $businessUnit->update(['is_active' => !$businessUnit->is_active]);

        return back()->with('success', $businessUnit->is_active ? 'واحد فعال شد.' : 'واحد غیرفعال شد.');
    }

    public function select(Request $request, BusinessUnit $businessUnit)
    {
        abort_unless($businessUnit->is_active, 404);

        $user = $request->user();
        abort_unless(
            $user->is_super_admin || $user->is_admin || $user->hasRole('admin') || $user->businessUnits()->whereKey($businessUnit->id)->exists(),
            403,
            'شما به این واحد تجاری دسترسی ندارید.'
        );

        $request->session()->put('active_business_unit_id', $businessUnit->id);

        return back()->with('success', 'واحد فعال پنل تغییر کرد.');
    }
}
