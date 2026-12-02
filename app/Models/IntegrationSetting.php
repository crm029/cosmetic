<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IntegrationSetting extends Model
{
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
    ];

    protected function casts(): array
    {
        return [
            'sms_enabled' => 'boolean',
            'sms_password' => 'encrypted',
            'zarinpal_enabled' => 'boolean',
            'zarinpal_merchant_id' => 'encrypted',
        ];
    }

    public static function current(): self
    {
        return static::query()->firstOrCreate(['id' => 1], [
            'sms_enabled' => false,
            'sms_endpoint' => 'https://www.0098vip.com/sendsmslink.aspx',
            'sms_domain' => '0098',
            'zarinpal_enabled' => false,
            'zarinpal_environment' => 'sandbox',
        ]);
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
            && in_array($host, [
                'www.0098vip.com', '0098vip.com', 'www.0098sms.com', '0098sms.com',
            ], true)
            && $path === '/sendsmslink.aspx'
            && !isset($parts['user'], $parts['pass'], $parts['port'], $parts['query'], $parts['fragment']);
    }

    public function zarinpalReady(): bool
    {
        return preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', (string) $this->zarinpal_merchant_id) === 1
            && in_array($this->zarinpal_environment, ['sandbox', 'production'], true);
    }
}
