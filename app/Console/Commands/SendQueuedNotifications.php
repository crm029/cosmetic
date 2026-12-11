<?php

namespace App\Console\Commands;

use App\Services\SmsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class SendQueuedNotifications extends Command
{
    protected $signature = 'notifications:send-queued {--limit=100}';

    protected $description = 'Send customer SMS notifications queued during quiet hours';

    public function handle(SmsService $sms): int
    {
        $now = now('Asia/Tehran');

        // Never send queued or retried SMS during the 22:00-08:00 quiet window.
        // This also prevents a failed daytime retry from leaking into the night.
        $hour = (int) $now->format('G');
        if ($hour >= 22 || $hour < 8) {
            return self::SUCCESS;
        }
        $rows = DB::table('notification_deliveries')
            ->where('channel', 'sms')
            ->where(function ($query) use ($now) {
                $query->where(function ($queued) use ($now) {
                    $queued->where('status', 'queued')->where('available_at', '<=', $now);
                })->orWhere(function ($stale) use ($now) {
                    $stale->where('status', 'sending')
                        ->whereNotNull('payload')
                        ->where('updated_at', '<=', $now->copy()->subMinutes(15));
                });
            })
            ->orderBy('available_at')
            ->limit(max(1, min(500, (int) $this->option('limit'))))
            ->get();

        foreach ($rows as $row) {
            $claimed = DB::table('notification_deliveries')
                ->where('id', $row->id)
                ->whereIn('status', ['queued', 'sending'])
                ->update([
                    'status' => 'sending',
                    'attempts' => DB::raw('attempts + 1'),
                    'updated_at' => now(),
                ]);

            if (!$claimed) {
                continue;
            }

            try {
                $payload = json_decode(Crypt::decryptString((string) $row->payload), true, 512, JSON_THROW_ON_ERROR);
                $mobile = (string) ($payload['mobile'] ?? '');
                $message = (string) ($payload['message'] ?? '');

                if (!$sms->sendMessageToMobile($mobile, $message)) {
                    throw new \RuntimeException($sms->lastErrorMessage() ?: 'SMS delivery failed.');
                }

                DB::table('notification_deliveries')->where('id', $row->id)->update([
                    'status' => 'sent',
                    'payload' => null,
                    'last_error' => null,
                    'sent_at' => now(),
                    'updated_at' => now(),
                ]);

                $this->info('Sent notification '.$row->event_key);
            } catch (Throwable $exception) {
                $attempts = (int) $row->attempts + 1;
                $failed = $attempts >= 5;
                $retryMinutes = [5, 15, 30, 60][$attempts - 1] ?? 60;

                DB::table('notification_deliveries')->where('id', $row->id)->update([
                    'status' => $failed ? 'failed' : 'queued',
                    'available_at' => $failed ? null : now('Asia/Tehran')->addMinutes($retryMinutes),
                    'last_error' => mb_substr($exception::class, 0, 500),
                    'updated_at' => now(),
                ]);

                Log::warning('Queued customer notification could not be delivered.', [
                    'event_key' => $row->event_key,
                    'attempt' => $attempts,
                    'exception' => $exception::class,
                ]);
            }
        }

        return self::SUCCESS;
    }
}
