<?php

namespace App\Jobs;

use App\Models\IntegrationSetting;
use App\Services\Bale\BaleUpdateDispatcher;
use App\Services\BaleBotService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class ProcessBaleUpdate implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 20;

    public function __construct(public int $updateId, public array $update, public ?string $ipAddress = null)
    {
    }

    public function handle(BaleUpdateDispatcher $dispatcher, BaleBotService $bot): void
    {
        $settings = IntegrationSetting::current();
        if (!$settings->bale_bot_enabled) return;

        $dispatcher->dispatch($this->update, $bot, $this->ipAddress);

        DB::table('bale_updates')->where('update_id', $this->updateId)->update([
            'processed_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
