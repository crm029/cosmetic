<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\SmsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class SendDeferredSmsNotification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public array $backoff = [60, 300, 900, 1800];

    public function __construct(
        public readonly string $eventKey,
        public readonly string $mobile,
        public readonly string $message
    ) {
    }

    public function handle(SmsService $sms): void
    {
        $row = DB::table('notification_deliveries')
            ->where('event_key', $this->eventKey)
            ->where('channel', 'sms')
            ->first();

        if (!$row || $row->status === 'sent') {
            return;
        }

        // Queued notifications may outlive account changes. Re-check ownership
        // immediately before delivery so stale jobs cannot message an unverified number.
        $user = $row->user_id ? User::find($row->user_id) : null;
        if (!$user || $user->verifiedMobile() !== $this->mobile) {
            DB::table('notification_deliveries')
                ->where('event_key', $this->eventKey)
                ->where('channel', 'sms')
                ->where('status', 'queued')
                ->update([
                    'status' => 'failed',
                    'last_error' => 'mobile_not_verified',
                    'payload' => null,
                    'updated_at' => now(),
                ]);
            return;
        }

        if (!$sms->sendMessageToMobile($this->mobile, $this->message)) {
            throw new RuntimeException($sms->lastErrorMessage() ?: 'Deferred SMS delivery failed.');
        }

        DB::table('notification_deliveries')
            ->where('event_key', $this->eventKey)
            ->where('channel', 'sms')
            ->update([
                'status' => 'sent',
                'attempts' => DB::raw('attempts + 1'),
                'last_error' => null,
                'sent_at' => now(),
                'updated_at' => now(),
            ]);
    }

    public function failed(Throwable $exception): void
    {
        DB::table('notification_deliveries')
            ->where('event_key', $this->eventKey)
            ->where('channel', 'sms')
            ->where('status', 'queued')
            ->update([
                'status' => 'failed',
                'attempts' => DB::raw('attempts + 1'),
                'last_error' => mb_substr($exception::class, 0, 500),
                'updated_at' => now(),
            ]);
    }
}
