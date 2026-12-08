<?php

namespace App\Http\Controllers;

use App\Models\IntegrationSetting;
use App\Services\Bale\BaleUpdateDispatcher;
use App\Services\BaleBotService;
use Illuminate\Http\Request;

class BaleWebhookController extends Controller
{
    public function register(BaleBotService $bot)
    {
        $settings = IntegrationSetting::current();

        abort_unless(
            filled($settings->bale_webhook_secret) && filled($settings->bale_bot_token),
            422,
            'ابتدا توکن و کلید محرمانه ربات را ذخیره کنید.'
        );

        $webhookUrl = route('integrations.bale.webhook', ['secret' => $settings->bale_webhook_secret], true);
        abort_unless(str_starts_with($webhookUrl, 'https://'), 422, 'نشانی وب‌هوک باید HTTPS باشد.');

        $bot->setWebhook($webhookUrl);

        return back()->with('success', 'وب‌هوک بله با موفقیت ثبت شد. اکنون وضعیت ربات را از بخش سرویس‌های آنلاین فعال کنید.');
    }

    public function handle(Request $request, string $secret, BaleUpdateDispatcher $dispatcher, BaleBotService $bot)
    {
        $settings = IntegrationSetting::current();

        abort_unless(
            $settings->bale_bot_enabled
            && filled($settings->bale_webhook_secret)
            && hash_equals((string) $settings->bale_webhook_secret, $secret),
            404
        );

        $update = $request->validate([
            'update_id' => ['nullable', 'integer'],
            'message' => ['nullable', 'array'],
            'callback_query' => ['nullable', 'array'],
        ]);

        $dispatcher->dispatch($request, $update, $bot);

        return response()->json(['ok' => true]);
    }
}
