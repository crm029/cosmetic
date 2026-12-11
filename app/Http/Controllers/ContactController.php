<?php

namespace App\Http\Controllers;

use App\Models\StoreSetting;
use App\Models\SupportTicket;
use App\Services\Bale\BaleNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ContactController extends Controller
{
    public function index(): View
    {
        return view('contact.index', [
            'seoTitle' => 'ارتباط با ما | '.StoreSetting::current()->store_name,
            'seoDescription' => 'برای پرسش، پیشنهاد یا پیگیری با فروشگاه در ارتباط باشید.',
        ]);
    }

    public function store(Request $request, BaleNotificationService $notifications): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'mobile' => ['nullable', 'regex:/^09[0-9]{9}$/'],
            'email' => ['nullable', 'email', 'max:190'],
            'subject' => ['nullable', 'string', 'max:150'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            'website' => ['prohibited'],
        ]);

        unset($data['website']);

        $ticket = SupportTicket::create([
            'user_id' => $request->user()?->id,
            'source' => 'website',
            'customer_name' => $data['name'],
            'mobile' => $data['mobile'] ?? null,
            'email' => $data['email'] ?? null,
            'subject' => $data['subject'] ?? null,
            'message' => $data['message'],
            'status' => 'open',
        ]);

        $notifications->notifyStoreManager(
            "🎫 تیکت پشتیبانی جدید ثبت شد.\nشماره: #{$ticket->id}\nنام: {$ticket->customer_name}\nموضوع: ".($ticket->subject ?: 'بدون موضوع')
        );

        return redirect()->route('contact.index')->with('success', 'درخواست پشتیبانی شما با شماره #'.$ticket->id.' ثبت شد. مدیر فروشگاه از ثبت آن مطلع شد.');
    }
}
