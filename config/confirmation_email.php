<?php

/*
| Email sent after registration to everyone who gave an email address:
| the same details as the WhatsApp message, with the entry QR code inside.
*/

return [
    'enabled' => filter_var(env('CONFIRMATION_EMAIL_ENABLED', true), FILTER_VALIDATE_BOOL),

    // Public https folder with trident-logo.png, power-circle.png and ltx4-logo.png, no slash at the end
    'asset_url' => rtrim((string) env('CONFIRMATION_EMAIL_ASSET_URL', rtrim((string) env('APP_URL', ''), '/') . '/email'), '/'),

    // Call and WhatsApp number shown under "Need help?"
    'support_phone' => env('CONFIRMATION_EMAIL_SUPPORT_PHONE', '+91 90545 37962'),

    'team_name' => env('CONFIRMATION_EMAIL_TEAM_NAME', 'Organising Team, TRIDENT 2.0'),
];