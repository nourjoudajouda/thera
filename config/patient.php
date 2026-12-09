<?php

return [
    'app_url' => env('PATIENT_APP_URL', env('APP_URL', 'http://localhost')),
    'development_verification' => env('PATIENT_DEVELOPMENT_VERIFICATION', false),
    'development_verification_code' => env('PATIENT_DEVELOPMENT_VERIFICATION_CODE', '123456'),
    'token_days' => 30,
    'development_payments' => env('PATIENT_DEVELOPMENT_PAYMENTS', false),
    'bank_transfer' => [
        'enabled' => env('PATIENT_BANK_TRANSFER_ENABLED', true),
        'bank_name' => env('THERA_BANK_NAME'),
        'account_holder' => env('THERA_BANK_ACCOUNT_HOLDER'),
        'account_number' => env('THERA_BANK_ACCOUNT_NUMBER'),
        'iban' => env('THERA_BANK_IBAN'),
        'upload_window_minutes' => 60,
        'review_hours' => 24,
    ],
    'fcm_project' => env('PATIENT_FCM_PROJECT'),
    'fcm_service_account' => env('PATIENT_FCM_SERVICE_ACCOUNT'),
    'sms' => [
        'test_mode' => env('PATIENT_SMS_TEST_MODE', false),
        'test_recipient' => env('PATIENT_SMS_TEST_RECIPIENT', '+15005550006'),
    ],
    'email' => [
        'test_recipient' => env('PATIENT_EMAIL_TEST_RECIPIENT', 'development@thera.test'),
    ],
    'fcm_test_device_token' => env('PATIENT_FCM_TEST_DEVICE_TOKEN'),
];
