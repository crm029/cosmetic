<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessBaleUpdate;
use App\Models\IntegrationSetting;
use App\Services\BaleBotService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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

    public function handle(Request $request, string $secret)
    {
        $settings = IntegrationSetting::current();

        abort_unless(
            $settings->bale_bot_enabled
            && filled($settings->bale_webhook_secret)
            && hash_equals((string) $settings->bale_webhook_secret, $secret),
            404
        );

        $update = $request->validate([
            'update_id' => ['required', 'integer', 'min:1'],
            'message' => ['nullable', 'array'],
            'callback_query' => ['nullable', 'array'],
        ]);

        $inserted = DB::table('bale_updates')->insertOrIgnore([
            'update_id' => (int) $update['update_id'],
            'payload' => json_encode($update, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($inserted) {
            ProcessBaleUpdate::dispatch(
                (int) $update['update_id'],
                $update,
                $request->ip()
            )->onQueue('bale');
        }

        return response()->json(['ok' => true]);
    }
}
