<?php

namespace App\Services\Bale;

use App\Models\User;
use App\Services\BaleBotService;
use Illuminate\Support\Facades\Log;

class BaleNotificationService
{
    public function __construct(private readonly BaleBotService $bot)
    {
    }

    public function notifyStoreManager(string $message): void
    {
        $managers = User::query()
            ->where('is_active', true)
            ->where('is_super_admin', false)
            ->whereNotNull('bale_user_id')
            ->whereHas('roles', fn ($query) => $query->where('roles.name', 'admin'))
            ->get(['id', 'bale_user_id']);

        foreach ($managers as $manager) {
            try {
                $this->bot->sendMessage((string) $manager->bale_user_id, $message);
            } catch (\Throwable $exception) {
                Log::warning('Could not send manager Bale notification.', [
                    'user_id' => $manager->id,
                    'exception' => get_class($exception),
                ]);
            }
        }
    }

    public function notifySuperAdmins(string $message): void
    {
        $users = User::query()
            ->where('is_active', true)
            ->where('is_super_admin', true)
            ->whereNotNull('bale_user_id')
            ->get(['id', 'bale_user_id']);

        foreach ($users as $user) {
            try {
                $this->bot->sendMessage((string) $user->bale_user_id, $message);
            } catch (\Throwable $exception) {
                Log::warning('Could not send super-admin Bale notification.', [
                    'user_id' => $user->id,
                    'exception' => get_class($exception),
                ]);
            }
        }
    }
}
