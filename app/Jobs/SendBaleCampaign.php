<?php

namespace App\Jobs;

use App\Models\IntegrationSetting;
use App\Services\BaleBotService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class SendBaleCampaign implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 60;

    public function __construct(public int $campaignId)
    {
    }

    public function handle(BaleBotService $bot): void
    {
        if (!IntegrationSetting::current()->bale_bot_enabled) return;

        $campaign = DB::table('bale_campaigns')->where('id', $this->campaignId)->first();
        if (!$campaign || in_array($campaign->status, ['completed', 'cancelled', 'no_recipients'], true)) return;

        DB::table('bale_campaigns')->where('id', $this->campaignId)->update([
            'status' => 'sending',
            'started_at' => $campaign->started_at ?: now(),
            'updated_at' => now(),
        ]);

        $optedOutIds = DB::table('bale_subscribers')
            ->where('marketing_opt_in', false)
            ->pluck('id');

        if ($optedOutIds->isNotEmpty()) {
            DB::table('bale_campaign_recipients')
                ->where('campaign_id', $this->campaignId)
                ->whereIn('subscriber_id', $optedOutIds)
                ->whereIn('status', ['pending', 'retry'])
                ->update(['status' => 'skipped', 'updated_at' => now()]);
        }

        $recipients = DB::table('bale_campaign_recipients')
            ->join('bale_subscribers', 'bale_subscribers.id', '=', 'bale_campaign_recipients.subscriber_id')
            ->where('bale_campaign_recipients.campaign_id', $this->campaignId)
            ->whereIn('bale_campaign_recipients.status', ['pending', 'retry'])
            ->where('bale_campaign_recipients.attempts', '<', 3)
            ->where('bale_subscribers.marketing_opt_in', true)
            ->whereNotNull('bale_subscribers.started_at')
            ->select('bale_campaign_recipients.*', 'bale_subscribers.bale_user_id')
            ->orderBy('bale_campaign_recipients.id')
            ->limit(20)
            ->get();

        foreach ($recipients as $recipient) {
            try {
                // Re-check consent immediately before each send.
                $stillSubscribed = DB::table('bale_subscribers')
                    ->where('id', $recipient->subscriber_id)
                    ->where('marketing_opt_in', true)
                    ->exists();

                if (!$stillSubscribed) {
                    DB::table('bale_campaign_recipients')->where('id', $recipient->id)->update([
                        'status' => 'skipped',
                        'updated_at' => now(),
                    ]);
                    continue;
                }

                if ($campaign->image_url) {
                    $bot->sendPhoto($recipient->bale_user_id, $campaign->image_url, $campaign->message);
                } else {
                    $bot->sendMessage($recipient->bale_user_id, $campaign->message);
                }

                DB::table('bale_campaign_recipients')->where('id', $recipient->id)->update([
                    'status' => 'sent',
                    'sent_at' => now(),
                    'last_error' => null,
                    'attempts' => $recipient->attempts + 1,
                    'updated_at' => now(),
                ]);
                DB::table('bale_campaigns')->where('id', $this->campaignId)->increment('sent_count');
            } catch (\Throwable $exception) {
                $attempts = $recipient->attempts + 1;
                DB::table('bale_campaign_recipients')->where('id', $recipient->id)->update([
                    'status' => $attempts >= 3 ? 'failed' : 'retry',
                    'attempts' => $attempts,
                    'last_error' => mb_substr($exception->getMessage(), 0, 1000),
                    'updated_at' => now(),
                ]);
                if ($attempts >= 3) {
                    DB::table('bale_campaigns')->where('id', $this->campaignId)->increment('failed_count');
                }
            }
        }

        $remaining = DB::table('bale_campaign_recipients')
            ->join('bale_subscribers', 'bale_subscribers.id', '=', 'bale_campaign_recipients.subscriber_id')
            ->where('bale_campaign_recipients.campaign_id', $this->campaignId)
            ->whereIn('bale_campaign_recipients.status', ['pending', 'retry'])
            ->where('bale_campaign_recipients.attempts', '<', 3)
            ->where('bale_subscribers.marketing_opt_in', true)
            ->exists();

        if ($remaining) {
            self::dispatch($this->campaignId)->onQueue('bale')->delay(now()->addSeconds(2));
        } else {
            DB::table('bale_campaigns')->where('id', $this->campaignId)->update([
                'status' => 'completed',
                'finished_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
