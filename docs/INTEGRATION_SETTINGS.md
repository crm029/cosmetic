# Integration settings

SMS and Zarinpal credentials are stored in the `integration_settings` database table. The table-creation migration imports any existing legacy provider settings from server configuration and encrypts the secrets during the migration. Do not add provider credentials to source control or frontend configuration.

## Roles

- The migration `2026_12_02_000005_add_is_super_admin_to_users` promotes the oldest existing administrator to super-admin.
- If no super-admin exists, the first account created with `php artisan store:make-admin` becomes super-admin.
- Every administrator can only toggle SMS and Zarinpal on or off.
- Only a super-admin can edit provider credentials and connection settings. The restriction is enforced by middleware on the server.

## SMS provider

Default endpoint: `https://www.0098vip.com/sendsmslink.aspx`

The endpoint can be changed by a super-admin to the matching `0098sms.com` endpoint if the provider confirms that host for the account. The API parameter `DOMAIN` is a separate value and defaults to `0098`.

The password is encrypted at rest using Laravel's encrypted Eloquent cast. Keep `APP_KEY` stable and protect backups. The SMS integration uses the provider's documented HTTPS GET interface; the provider receives the credentials as query parameters. The application deliberately avoids logging request URLs, response bodies, or exception messages that could contain those parameters.

SMS sending is disabled until complete credentials are saved and an administrator enables it. The server checks the toggle and configuration before every send. Messages containing line breaks or exceeding 64 Unicode characters are rejected and are not split into multiple messages.

Order notifications:
- Verified purchase: `خرید ثبت شد. سفارش: {order}`
- Packing / processing: `سفارش {order}: در حال بسته‌بندی`
- Handover to dispatch: `سفارش {order}: تحویل واحد ارسال شد`
- Shipped: `سفارش {order}: ارسال شد`

Customer registration and authentication use only the OTP message; no second registration confirmation is sent.

## Zarinpal

The merchant ID is encrypted in the database. The super-admin selects sandbox or production. New payment requests are blocked unless the gateway is configured and enabled. The selected environment is saved on each order so changing the global environment does not redirect an existing authority to the other environment.

Payment callbacks still perform server-side Zarinpal verification using the stored order amount and authority. Disabling the gateway blocks new checkout and retry requests, but does not prevent verification of a payment already in progress.

## Password changes

The storefront currently uses passwordless customer OTP authentication and does not have a customer password-change/reset flow. Therefore there is no password-change OTP event to connect yet; adding that event requires implementing such a flow first.
