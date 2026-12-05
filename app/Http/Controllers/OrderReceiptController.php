<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\IntegrationSetting;
use Illuminate\Http\Request;
use Illuminate\View\View;

class OrderReceiptController extends Controller
{
    public function show(Request $request, Order $order): View
    {
        $order->load(['items', 'statusHistory']);

        return view('orders.receipt', [
            'order' => $order,
            'integrationSettings' => IntegrationSetting::current(),
            'seoTitle' => 'فاکتور سفارش '.$order->order_number.' | طاها کازمتیک',
            'seoDescription' => 'فاکتور و مراحل پیگیری سفارش در طاها کازمتیک.',
            'noIndex' => true,
            'canonicalUrl' => $request->url(),
            'socialImage' => null,
        ]);
    }
}
