<?php

namespace App\\Http\\Controllers;

use App\\Models\\ContactMessage;
use App\\Models\\StoreSetting;
use App\\Services\\Bale\\BaleNotificationService;
use Illuminate\\Http\\RedirectResponse;
use Illuminate\\Http\\Request;
use Illuminate\\View\\View;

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

        $message = ContactMessage::create([
            'name' => $data['name'],
            'mobile' => $data['mobile'] ?? null,
            'email' => $data['email'] ?? null,
            'subject' => $data['subject'] ?? null,
            'message' => $data['message'],
            'is_read' => false,
        ]);

        $notifications->notifyStoreManager(
            "✉️ پیام جدید از فرم تماس سایت ثبت شد.\\nشماره: #{$message->id}\\nنام: {$message->name}\\nموضوع: ".($message->subject ?: 'بدون موضوع')
        );

        return redirect()->route('contact.index')->with('success', 'پیام شما با موفقیت ثبت شد. از اینکه با ما در ارتباط هستید سپاسگزاریم.');
    }
}
