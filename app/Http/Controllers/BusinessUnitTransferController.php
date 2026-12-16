<?php

namespace App\Http\Controllers;

use App\Models\BusinessUnitTransfer;
use App\Services\UnitOrderLifecycleService;
use Illuminate\Http\Request;
use RuntimeException;

class BusinessUnitTransferController extends Controller
{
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
            $lifecycle->dispatchTransfer($businessUnitTransfer, $request->user()->id);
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
            $lifecycle->receiveTransfer($businessUnitTransfer, $request->user()->id);
        } catch (RuntimeException $exception) {
            return back()->withErrors(['transfer' => $exception->getMessage()]);
        }

        return back()->with('success', 'حواله دریافت شد و وضعیت تأمین سفارش به‌روزرسانی شد.');
    }
}
