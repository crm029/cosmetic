<?php

namespace App\Services;

use App\Models\IntegrationSetting;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class BaleBotService
{
    private ?IntegrationSetting $settings = null;

    private function settings(): IntegrationSetting
    {
        return $this->settings ??= IntegrationSetting::current();
    }

    private function request(string $method, array $payload = [], bool $requireEnabled = true): array
    {
        $settings = $this->settings();

        if (($requireEnabled && !$settings->bale_bot_enabled) || !filled($settings->bale_bot_token)) {
            throw new RuntimeException('ربات بله فعال یا پیکربندی نشده است.');
        }

        $response = Http::acceptJson()
            ->asJson()
            ->connectTimeout(3)
            ->timeout(7)
            ->post('https://tapi.bale.ai/bot'.$settings->bale_bot_token.'/'.$method, $payload);

        if (!$response->successful() || !$response->json('ok')) {
            throw new RuntimeException('خطای API بله (HTTP '.$response->status().'): '.mb_substr((string) ($response->json('description') ?: $response->body()), 0, 500));
        }

        return (array) $response->json('result', []);
    }

    public function getMe(): array
    {
        return $this->request('getMe', [], false);
    }

    public function setWebhook(string $url): array
    {
        return $this->request('setWebhook', ['url' => $url], false);
    }

    public function sendMessage(string|int $chatId, string $text, array $replyMarkup = []): array
    {
        $payload = ['chat_id' => $chatId, 'text' => mb_substr($text, 0, 4000)];
        if ($replyMarkup) $payload['reply_markup'] = $replyMarkup;

        return $this->request('sendMessage', $payload);
    }

    public function sendPhoto(string|int $chatId, string $photoUrl, string $caption = ''): array
    {
        if (!str_starts_with(strtolower($photoUrl), 'https://')) {
            throw new RuntimeException('نشانی تصویر باید HTTPS باشد.');
        }

        return $this->request('sendPhoto', [
            'chat_id' => $chatId,
            'photo' => $photoUrl,
            'caption' => mb_substr($caption, 0, 1000),
        ]);
    }

    public function answerCallback(string $callbackId, string $text = ''): void
    {
        $payload = ['callback_query_id' => $callbackId];
        if ($text !== '') $payload['text'] = mb_substr($text, 0, 180);

        $this->request('answerCallbackQuery', $payload);
    }
}
