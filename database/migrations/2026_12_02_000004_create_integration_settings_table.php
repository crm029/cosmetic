<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('integration_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('sms_enabled')->default(false);
            $table->string('sms_endpoint', 255)->default('https://www.0098vip.com/sendsmslink.aspx');
            $table->string('sms_sender', 50)->nullable();
            $table->string('sms_username', 190)->nullable();
            $table->text('sms_password')->nullable();
            $table->string('sms_domain', 20)->default('0098');
            $table->boolean('zarinpal_enabled')->default(false);
            $table->text('zarinpal_merchant_id')->nullable();
            $table->string('zarinpal_environment', 20)->default('sandbox');
            $table->timestamps();
        });

        $legacySms = config('services.0098sms', []);
        $legacyZarinpal = config('services.zarinpal', []);
        $endpoint = (string) data_get($legacySms, 'base_url', 'https://www.0098vip.com/sendsmslink.aspx');
        $parts = parse_url($endpoint) ?: [];
        $host = strtolower((string) ($parts['host'] ?? ''));
        $smsComplete = in_array($host, ['www.0098vip.com', '0098vip.com', 'www.0098sms.com', '0098sms.com'], true)
            && ($parts['scheme'] ?? null) === 'https'
            && ($parts['path'] ?? '') === '/sendsmslink.aspx'
            && filled(data_get($legacySms, 'sender'))
            && filled(data_get($legacySms, 'username'))
            && filled(data_get($legacySms, 'password'));
        $merchant = (string) data_get($legacyZarinpal, 'merchant_id', '');
        $merchantIsValid = preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $merchant) === 1;
        $now = now();

        DB::table('integration_settings')->insert([
            'id' => 1,
            'sms_enabled' => $smsComplete,
            'sms_endpoint' => $endpoint,
            'sms_sender' => data_get($legacySms, 'sender'),
            'sms_username' => data_get($legacySms, 'username'),
            'sms_password' => filled(data_get($legacySms, 'password')) ? Crypt::encryptString((string) data_get($legacySms, 'password')) : null,
            'sms_domain' => (string) data_get($legacySms, 'domain', '0098'),
            'zarinpal_enabled' => $merchantIsValid,
            'zarinpal_merchant_id' => $merchantIsValid ? Crypt::encryptString($merchant) : null,
            'zarinpal_environment' => str_contains((string) data_get($legacyZarinpal, 'base_url', ''), 'sandbox.zarinpal.com') ? 'sandbox' : 'production',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('integration_settings');
    }
};
