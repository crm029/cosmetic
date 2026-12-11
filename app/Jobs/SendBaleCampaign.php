<?php

namespace App\Jobs;

use App\Models\IntegrationSetting;
use App\Models\Product;
use App\Models\User;
use App\Services\NotificationDispatcher;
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
        if (!IntegrationSetting::current()->bale_bot_enabled && !User::where('sms_marketing_opt_in', true)->exists()) return;

        $campaign = DB::table('bale_campaigns')->where('id', $this->campaignId)->first();
        if (!$campaign || in_array($campaign->status, ['completed', 'cancelled', 'no_recipients'], true)) return;

        DB::table('bale_campaigns')->where('id', $this->campaignId)->update([
            'status' => 'sending',
            'started_at' => $campaign->started_at ?: now(),
            'updated_at' => now(),
        ]);

        $details = '';
        if ($campaign->discount_label) {
            $details .= "\nتخفیف ویژه: ".$campaign->discount_label;
        }
        if ($campaign->product_id) {
            $product = Product::where('is_active', true)->find($campaign->product_id);
            if ($product) {
                $details .= "\n\n".$product->name
                    ."\nقیمت: ".number_format($product->price)." تومان"
                    ."\nمشاهده و خرید: ".route('products.show', $product, true);
            }
        }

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
            $recipientEventKey = 'campaign:'.$this->campaignId.':recipient:'.$recipient->id;
            $priorDelivery = DB::table('notification_deliveries')
                ->where('event_key', $recipientEventKey)->where('status', 'sent')->first();
            if ($priorDelivery) {
                DB::table('bale_campaign_recipients')->where('id', $recipient->id)->update([
                    'status' => 'sent',
                    'sent_at' => $priorDelivery->sent_at ?: now(),
                    'last_error' => null,
                    'updated_at' => now(),
                ]);
                continue;
            }

            try {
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
                    $bot->sendPhoto($recipient->bale_user_id, $campaign->image_url, mb_substr($campaign->message, 0, 1000));
                    if ($details !== '') $bot->sendMessage($recipient->bale_user_id, trim($details));
                } else {
                    $bot->sendMessage($recipient->bale_user_id, trim($campaign->message.$details));
                }

                $subscriberForLog = DB::table('bale_subscribers')->where('id', $recipient->subscriber_id)->first();
                DB::table('notification_deliveries')->updateOrInsert(
                    ['event_key' => $recipientEventKey, 'channel' => 'bale'],
                    [
                        'status' => 'sent',
                        'user_id' => $subscriberForLog?->user_id,
                        'mobile_suffix' => $subscriberForLog?->mobile ? substr($subscriberForLog->mobile, -3) : null,
                        'attempts' => max(1, (int) $recipient->attempts + 1),
                        'last_error' => null,
                        'sent_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]
                );
                DB::table('notification_deliveries')->insertOrIgnore([
                    'event_key' => $recipientEventKey,
                    'channel' => 'sms',
                    'status' => 'skipped',
                    'user_id' => $subscriberForLog?->user_id,
                    'mobile_suffix' => $subscriberForLog?->mobile ? substr($subscriberForLog->mobile, -3) : null,
                    'attempts' => 0,
                    'last_error' => 'bale_delivered',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('bale_campaign_recipients')->where('id', $recipient->id)->update([
                    'status' => 'sent',
                    'sent_at' => now(),
                    'last_error' => null,
                    'attempts' => $recipient->attempts + 1,
                    'updated_at' => now(),
                ]);
                DB::table('bale_campaigns')->where('id', $this->campaignId)->increment('sent_count');
            } catch (\Throwable $exception) {
                $subscriber = DB::table('bale_subscribers')->where('id', $recipient->subscriber_id)->first();
                $user = $subscriber?->user_id ? User::find($subscriber->user_id) : null;
                $fallback = app(NotificationDispatcher::class)->dispatch(
                    $user,
                    $subscriber?->mobile,
                    'campaign:'.$this->campaignId.':recipient:'.$recipient->id,
                    trim($campaign->message.$details),
                    true,
                    'sms'
                );

                if ($fallback['sent']) {
                    DB::table('bale_campaign_recipients')->where('id', $recipient->id)->update([
                        'status' => 'sent',
                        'sent_at' => now(),
                        'last_error' => null,
                        'attempts' => $recipient->attempts + 1,
                        'updated_at' => now(),
                    ]);
                    DB::table('bale_campaigns')->where('id', $this->campaignId)->increment('sent_count');
                    continue;
                }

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

        // Also reach customers who explicitly opted in to SMS marketing but are
        // not subscribed to Bale marketing. The event key prevents repeat sends
        // when this queued job is dispatched again for another batch.
        $smsOnlyUsers = User::query()
            ->where('sms_marketing_opt_in', true)
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('bale_subscribers')
                    ->whereColumn('bale_subscribers.user_id', 'users.id')
                    ->where('bale_subscribers.marketing_opt_in', true);
            })
            ->get(['id', 'mobile']);

        foreach ($smsOnlyUsers as $user) {
            $userEventKey = 'campaign:'.$this->campaignId.':user:'.$user->id;
            if (DB::table('notification_deliveries')->where('event_key', $userEventKey)->where('status', 'sent')->exists()) {
                continue;
            }

            $delivery = app(NotificationDispatcher::class)->dispatch(
                $user,
                $user->mobile,
                $userEventKey,
                trim($campaign->message.$details),
                true,
                'sms'
            );

            if ($delivery['sent']) {
                DB::table('bale_campaigns')->where('id', $this->campaignId)->increment('sent_count');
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
            self::dispatch($this->campaignId)->onQueue('bale');
        } else {
            DB::table('bale_campaigns')->where('id', $this->campaignId)->update([
                'status' => 'completed',
                'finished_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
