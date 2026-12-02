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
        return filled($this->sms_endpoint)
            && filled($this->sms_sender)
            && filled($this->sms_username)
            && filled($this->sms_password)
            && $this->sms_domain === '0098'
            && in_array(parse_url((string) $this->sms_endpoint, PHP_URL_HOST), [
                'www.0098vip.com', '0098vip.com', 'www.0098sms.com', '0098sms.com',
            ], true);
    }

    public function zarinpalReady(): bool
    {
        return filled($this->zarinpal_merchant_id)
            && in_array($this->zarinpal_environment, ['sandbox', 'production'], true);
    }
}
