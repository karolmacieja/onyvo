<?php

return [
    'root_domain' => env('ORYVO_ROOT_DOMAIN', 'oryvo.localhost'),
    'url_port' => env('ORYVO_URL_PORT'),
    'url_scheme' => env('ORYVO_URL_SCHEME', 'https'),
    'cname_target' => env('ORYVO_CNAME_TARGET', 'oryvo.pl'),

    // Subdomain labels that can never be a company slug.
    'reserved_slugs' => ['www', 'panel', 'skaner', 'api', 'app', 'admin', 'mail', 'static', 'cdn', 'status', 'docs', 'klub', 'vouchery', 'pomoc'],

    'currency' => 'PLN',
    'timezone' => 'Europe/Warsaw',

    'vouchers' => [
        'code_length' => 12,
        'code_alphabet' => 'ABCDEFGHJKMNPQRSTUVWXYZ23456789', // no 0/O/1/I/L
        'waiter_void_minutes' => 15,
        'waiter_resend_minutes' => 15,
        'refund_days' => 14,
        // Dummy receipt numbers always refused (in addition to the regex).
        'blocked_receipts' => ['0', '00', '000', '0000', '00000', '1111', '1234', '12345', '123456', 'TEST', 'XXX', 'XXXX', 'BRAK'],
    ],

    'scanner' => [
        'device_cookie' => 'oryvo_device',
        'staff_idle_minutes' => 30,
        'pairing_minutes' => 15,
        'pin_attempts' => 5,
    ],

    'loyalty' => [
        'dynamic_token_seconds' => 60,
    ],

    'otp' => [
        'ttl_minutes' => 10,
        'max_attempts' => 5,
    ],

    'providers' => [
        'sms' => env('ORYVO_SMS_PROVIDER', 'mock'),
        'places' => env('ORYVO_GOOGLE_PLACES_PROVIDER', 'mock'),
        'invoicing' => env('ORYVO_INVOICING_PROVIDER', 'mock'),
    ],

    'smsapi' => ['token' => env('SMSAPI_TOKEN'), 'sender' => env('SMSAPI_SENDER', 'ORYVO')],
    'google_places_key' => env('GOOGLE_PLACES_API_KEY'),
    'fakturownia' => ['domain' => env('FAKTUROWNIA_DOMAIN'), 'token' => env('FAKTUROWNIA_TOKEN')],

    'apple_wallet' => [
        'pass_type_id' => env('APPLE_WALLET_PASS_TYPE_ID'),
        'team_id' => env('APPLE_WALLET_TEAM_ID'),
        'cert_path' => env('APPLE_WALLET_CERT_PATH'),
        'cert_password' => env('APPLE_WALLET_CERT_PASSWORD'),
        'wwdr_path' => env('APPLE_WALLET_WWDR_PATH'),
    ],
    'google_wallet' => [
        'issuer_id' => env('GOOGLE_WALLET_ISSUER_ID'),
        'key_path' => env('GOOGLE_WALLET_KEY_PATH'),
    ],
    'vapid' => [
        'public' => env('VAPID_PUBLIC_KEY'),
        'private' => env('VAPID_PRIVATE_KEY'),
        'subject' => env('VAPID_SUBJECT', 'mailto:kontakt@kaemgroup.pl'),
    ],
    'expo_access_token' => env('EXPO_ACCESS_TOKEN'),

    // Stage 4A: shared native ORYVO App (store links, universal links / app links).
    'app' => [
        'scheme' => env('ORYVO_APP_SCHEME', 'oryvo'),
        'ios_app_id' => env('ORYVO_APP_IOS_APP_ID'), // TEAMID.pl.oryvo.app
        'android_package' => env('ORYVO_APP_ANDROID_PACKAGE', 'pl.oryvo.app'),
        'android_sha256' => env('ORYVO_APP_ANDROID_SHA256'),
        'app_store_url' => env('ORYVO_APP_STORE_URL'),
        'play_store_url' => env('ORYVO_APP_PLAY_URL'),
    ],

    'directadmin' => [
        'url' => env('DIRECTADMIN_URL'),
        'user' => env('DIRECTADMIN_USER'),
        'login_key' => env('DIRECTADMIN_LOGIN_KEY'),
        'domain' => env('DIRECTADMIN_DOMAIN'),
    ],

    // Data of the platform owner (RODO administrator, legal pages).
    'owner' => [
        'name' => 'KAEM GROUP KAROL MACIEJA',
        'address' => 'ul. Święty Marcin 29/8, 61-806 Poznań',
        'nip' => '[do uzupełnienia]',
        'regon' => '[do uzupełnienia]',
        'email' => 'kontakt@kaemgroup.pl',
        'iod_email' => 'iod@kaemgroup.pl',
        'author' => 'Code and Reach Studio (kontakt@codeandreach.pl)',
    ],
];
