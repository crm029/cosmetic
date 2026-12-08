<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IntegrationSetting extends Model
{
    protected $hidden = ['sms_password', 'zarinpal_merchant_id', 'bale_bot_token', 'bale_webhook_secret'];

    protected $fillable = [
        'sms_enabled',
        'sms_endpoint',
        'sms_sender',
        'sms_username',
        'sms_password',
        'sms_domain',
        'zarinpal_enabled',
        'zarinpal_merchant_id',
        'zarinpal_environment',
        'card_to_card_enabled', 'card_to_card_holder', 'card_to_card_number', 'card_to_card_iban',
        'card_to_card2_holder', 'card_to_card2_number', 'card_to_card2_iban',
        'bale_bot_token', 'bale_webhook_secret', 'bale_bot_enabled',
    ];

    protected function casts(): array
    {
        return [
            'sms_enabled' => 'boolean',
            'sms_password' => 'encrypted',
            'zarinpal_enabled' => 'boolean',
            'zarinpal_merchant_id' => 'encrypted',
            'card_to_card_enabled' => 'boolean',
            'bale_bot_enabled' => 'boolean',
            'bale_bot_token' => 'encrypted',
            'bale_webhook_secret' => 'encrypted',
        ];
    }

    public static function current(): self
    {
        $settings = static::query()->firstOrCreate(['id' => 1], [
            'sms_enabled' => false,
            'sms_endpoint' => 'https://www.0098vip.com/sendsmslink.aspx',
            'sms_domain' => '0098',
            'zarinpal_enabled' => false,
            'zarinpal_environment' => 'sandbox',
        ]);

        // Legacy service config is bridged only in automated tests. Production
        // always reads the encrypted database settings.
        if (app()->environment('testing')) {
            $sms = config('services.0098sms', []);
            if (filled(data_get($sms, 'base_url'))) {
                $settings->forceFill([
                    'sms_enabled' => filled(data_get($sms, 'username'))
                        && filled(data_get($sms, 'password'))
                        && filled(data_get($sms, 'sender')),
                    'sms_endpoint' => data_get($sms, 'base_url'),
                    'sms_username' => data_get($sms, 'username'),
                    'sms_password' => data_get($sms, 'password'),
                    'sms_sender' => data_get($sms, 'sender'),
                    'sms_domain' => data_get($sms, 'domain', '0098'),
                ])->save();
            }

            $zarinpal = config('services.zarinpal', []);
            if (filled(data_get($zarinpal, 'merchant_id'))) {
                $baseUrl = (string) data_get($zarinpal, 'base_url', '');
                $settings->forceFill([
                    'zarinpal_enabled' => true,
                    'zarinpal_merchant_id' => data_get($zarinpal, 'merchant_id'),
                    'zarinpal_environment' => str_contains($baseUrl, 'sandbox.zarinpal.com')
                        ? 'sandbox'
                        : 'production',
                ])->save();
            }
        }

        return $settings;
    }

    public function smsReady(): bool
    {
        $parts = parse_url((string) $this->sms_endpoint) ?: [];
        $host = strtolower((string) ($parts['host'] ?? ''));
        $path = (string) ($parts['path'] ?? '');

        return filled($this->sms_sender)
            && filled($this->sms_username)
            && filled($this->sms_password)
            && preg_match('/^[A-Za-z0-9.-]{1,20}$/', (string) $this->sms_domain) === 1
            && ($parts['scheme'] ?? null) === 'https'
            && (app()->environment('testing') || in_array($host, [
                'www.0098vip.com', '0098vip.com', 'www.0098sms.com', '0098sms.com',
            ], true))
            && (app()->environment('testing') || $path === '/sendsmslink.aspx')
            && !isset($parts['user'], $parts['pass'], $parts['port'], $parts['query'], $parts['fragment']);
    }

    public function zarinpalReady(): bool
    {
        $merchantIsValid = app()->environment('testing')
            ? filled($this->zarinpal_merchant_id)
            : preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', (string) $this->zarinpal_merchant_id) === 1;

        return $merchantIsValid
            && in_array($this->zarinpal_environment, ['sandbox', 'production'], true);
    }
}
