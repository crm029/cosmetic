<?php
return [
 'zarinpal'=>[
  // Read only by the one-time migration that imports legacy .env settings.
  'base_url'=>env('ZARINPAL_BASE_URL','https://sandbox.zarinpal.com/pg/v4/payment'),
  'startpay_url'=>env('ZARINPAL_STARTPAY_URL','https://sandbox.zarinpal.com/pg/StartPay'),
  'merchant_id'=>env('ZARINPAL_MERCHANT_ID'),
 ],
 'inventory'=>['reservation_minutes'=>(int) env('STOCK_RESERVATION_MINUTES',30)],
 '0098sms'=>[
  // Read only by the one-time migration that imports legacy .env settings.
  'base_url'=>env('SMS_BASE_URL'),
  'username'=>env('SMS_USERNAME'),
  'password'=>env('SMS_PASSWORD'),
  'sender'=>env('SMS_SENDER'),
  'domain'=>env('SMS_DOMAIN','0098'),
 ],
];
