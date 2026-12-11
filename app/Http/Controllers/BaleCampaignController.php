<?php

namespace App\Http\Controllers;

use App\Jobs\SendBaleCampaign;
use App\Models\AdminAuditLog;
use App\Models\Product;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BaleCampaignController extends Controller
{
    public function index()
    {
        $campaigns = DB::table('bale_campaigns')->latest()->paginate(20);
        $subscribers = DB::table('bale_subscribers')->where('marketing_opt_in', true)->whereNotNull('started_at')->count()
            + User::query()
                ->where('sms_marketing_opt_in', true)
                ->whereNotExists(function ($query) {
                    $query->select(DB::raw(1))
                        ->from('bale_subscribers')
                        ->whereColumn('bale_subscribers.user_id', 'users.id')
                        ->where('bale_subscribers.marketing_opt_in', true)
                        ->whereNotNull('bale_subscribers.started_at');
                })
                ->count();
        $products = Product::where('is_active', true)->orderBy('name')->get(['id', 'name', 'price']);

        return view('admin.bale.campaigns', compact('campaigns', 'subscribers', 'products'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'message' => ['required', 'string', 'max:3000'],
            'product_id' => ['nullable', 'integer', 'exists:products,id'],
            'discount_label' => ['nullable', 'string', 'max:120'],
            'image_url' => ['nullable', 'url', 'max:2048'],
            'scheduled_at' => ['nullable', 'date', 'after_or_equal:now'],
        ]);

        if (!empty($data['image_url']) && !str_starts_with(strtolower($data['image_url']), 'https://')) {
            throw ValidationException::withMessages(['image_url' => 'نشانی تصویر باید امن و با HTTPS باشد.']);
        }

        $campaignId = DB::transaction(function () use ($data, $request) {
            $id = DB::table('bale_campaigns')->insertGetId([
                'title' => $data['title'],
                'message' => $data['message'],
                'product_id' => $data['product_id'] ?? null,
                'discount_label' => $data['discount_label'] ?? null,
                'image_url' => $data['image_url'] ?? null,
                'status' => !empty($data['scheduled_at']) && now()->lt($data['scheduled_at']) ? 'scheduled' : 'queued',
                'scheduled_at' => $data['scheduled_at'] ?? now(),
                'created_by' => $request->user()->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $subscribers = DB::table('bale_subscribers')
                ->where('marketing_opt_in', true)
                ->whereNotNull('started_at')
                ->pluck('id');

            foreach ($subscribers->chunk(500) as $chunk) {
                $rows = $chunk->map(fn ($subscriberId) => [
                    'campaign_id' => $id,
                    'subscriber_id' => $subscriberId,
                    'status' => 'pending',
                    'created_at' => now(),
                    'updated_at' => now(),
                ])->all();
                DB::table('bale_campaign_recipients')->insert($rows);
            }

            return $id;
        });

        $campaign = DB::table('bale_campaigns')->where('id', $campaignId)->first();
        $pending = DB::table('bale_campaign_recipients')->where('campaign_id', $campaignId)->count();
        $smsOnlyCount = User::query()
            ->where('sms_marketing_opt_in', true)
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('bale_subscribers')
                    ->whereColumn('bale_subscribers.user_id', 'users.id')
                    ->where('bale_subscribers.marketing_opt_in', true)
                    ->whereNotNull('bale_subscribers.started_at');
            })
            ->count();
        $totalRecipients = $pending + $smsOnlyCount;

        if ($totalRecipients === 0) {
            DB::table('bale_campaigns')->where('id', $campaignId)->update([
                'status' => 'no_recipients',
                'finished_at' => now(),
            ]);
        } else {
            SendBaleCampaign::dispatch($campaignId)
                ->onQueue('bale')
                ->delay(\Illuminate\Support\Carbon::parse($campaign->scheduled_at));
        }

        AdminAuditLog::create([
            'user_id' => $request->user()->id,
            'source' => 'web',
            'action' => 'bale.campaign.created',
            'subject_type' => 'bale_campaign',
            'subject_id' => $campaignId,
            'metadata' => ['recipient_count' => $totalRecipients, 'bale_recipients' => $pending, 'sms_only_recipients' => $smsOnlyCount, 'scheduled_at' => $campaign->scheduled_at],
            'ip_address' => $request->ip(),
        ]);

        return back()->with('success', $totalRecipients
            ? 'کمپین ثبت شد و فقط برای کاربرانی ارسال می‌شود که دریافت پیام تبلیغاتی را در بله یا پیامک تأیید کرده‌اند.'
            : 'کمپین ثبت شد؛ هنوز هیچ کاربری دریافت پیام تبلیغاتی را در بله یا پیامک فعال نکرده است.');
    }
}
