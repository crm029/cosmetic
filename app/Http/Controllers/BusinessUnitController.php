<?php

namespace App\\Http\\Controllers;

use App\\Models\\BusinessUnit;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Str;
use Illuminate\\Validation\\Rule;
use Illuminate\\View\\View;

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
        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);
        $base = Str::slug($data['name']) ?: 'unit';
        $code = $base;
        $suffix = 2;
        while (BusinessUnit::where('code', $code)->exists()) {
            $code = $base.'-'.$suffix++;
        }

        BusinessUnit::create(['name' => $data['name'], 'code' => $code, 'is_active' => true]);

        return back()->with('success', 'واحد تجاری ایجاد شد.');
    }

    public function update(Request $request, BusinessUnit $businessUnit)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);
        $businessUnit->update(['name' => $data['name']]);

        return back()->with('success', 'نام واحد تجاری تغییر کرد.');
    }

    public function toggle(BusinessUnit $businessUnit)
    {
        $businessUnit->update(['is_active' => !$businessUnit->is_active]);

        return back()->with('success', $businessUnit->is_active ? 'واحد فعال شد.' : 'واحد غیرفعال شد.');
    }
}
