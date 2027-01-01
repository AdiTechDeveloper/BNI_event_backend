<?php

/*
| WhatsApp messages (login codes and the thank-you message after registration).
|
| Most WhatsApp panels give an API URL plus an instance ID and a token.
| Put them in .env, for example:
|
|   WHATSAPP_DRIVER=http
|   WHATSAPP_API_URL=https://your-panel.com/api/send
|   WHATSAPP_METHOD=POST
|   WHATSAPP_BODY=json
|   WHATSAPP_PARAMS='{"number":"{phone}","type":"text","message":"{message}","instance_id":"ABC123","access_token":"XYZ789"}'
|
| {phone} becomes 919876543210 and {message} becomes the text.
|
| Drivers:
|   log  = nothing is sent, the message is written to storage/logs/laravel.log (for testing)
|   http = sent to the panel above
|   meta = Meta WhatsApp Cloud API (official). Uses approved templates, see the "meta" block below.
|   mart2meta = Mart2Meta panel with approved templates, see the "mart2meta" block below.
|   off  = WhatsApp is not used
*/

return [
    'driver' => env('WHATSAPP_DRIVER', 'log'),

    // Optional: a different panel for one kind of message.
    // Example: login codes through Mart2Meta, thank-you messages through Pinbot (meta format).
    // Empty means WHATSAPP_DRIVER is used.
    'otp_driver' => env('WHATSAPP_OTP_DRIVER'),
    'welcome_driver' => env('WHATSAPP_WELCOME_DRIVER'),

    'api_url' => env('WHATSAPP_API_URL'),

    // GET or POST
    'method' => strtoupper(env('WHATSAPP_METHOD', 'POST')),

    // How the parameters are sent: json, form or query
    'body' => env('WHATSAPP_BODY', 'json'),

    // JSON object of parameters. {phone} and {message} are filled in.
    'params' => env('WHATSAPP_PARAMS', '{"number":"{phone}","message":"{message}"}'),

    // Optional "Authorization: Bearer ..." header, if your panel needs one
    'token' => env('WHATSAPP_TOKEN'),

    // Added in front of the 10 digit mobile number
    'country_code' => env('WHATSAPP_COUNTRY_CODE', '91'),

    // Some panels answer 200 even when the message failed.
    // If set, the response must contain this text, for example "success".
    'success_text' => env('WHATSAPP_SUCCESS_TEXT'),

    // Meta WhatsApp Cloud API (WHATSAPP_DRIVER=meta)
    'meta' => [
        'token' => env('WHATSAPP_META_TOKEN'),
        'phone_number_id' => env('WHATSAPP_META_PHONE_NUMBER_ID'),
        'version' => env('WHATSAPP_META_VERSION', 'v22.0'),
        // Panels that pass Meta's message format through (many Meta partner panels do)
        // give their own address. {version} and {phone_number_id} are filled in.
        'url' => env('WHATSAPP_META_URL', 'https://graph.facebook.com/{version}/{phone_number_id}/messages'),
        // Empty = "Authorization: Bearer <token>". Some panels want their key in another header, for example X-API-KEY.
        'auth_header' => env('WHATSAPP_META_AUTH_HEADER'),
        // Authentication template with one {{1}} for the code and a "Copy code" button
        'otp_template' => env('WHATSAPP_META_OTP_TEMPLATE', 'login_code'),
        // true when the login code template has a "Copy code" button (Meta authentication templates)
        'otp_button' => filter_var(env('WHATSAPP_META_OTP_BUTTON', true), FILTER_VALIDATE_BOOL),
        // Utility template, its values are set by WHATSAPP_WELCOME_FIELDS below
        'welcome_template' => env('WHATSAPP_META_WELCOME_TEMPLATE', 'registration_thank_you'),
        // Thank-you template with an IMAGE header: the attendee's QR code goes in the header.
        // Same body values (WHATSAPP_WELCOME_FIELDS). Used instead of welcome_template as soon as
        // it is filled; empty = the message goes without the QR image.
        'welcome_qr_template' => env('WHATSAPP_META_WELCOME_QR_TEMPLATE'),
        'language' => env('WHATSAPP_META_LANGUAGE', 'en'),
    ],

    // Mart2Meta panel (WHATSAPP_DRIVER=mart2meta)
    'mart2meta' => [
        'base_url' => rtrim((string) env('WHATSAPP_M2M_BASE_URL', 'https://login.mart2meta.com/api'), '/'),
        'uid' => env('WHATSAPP_M2M_UID'),
        'token' => env('WHATSAPP_M2M_TOKEN'),
        'phone_number_id' => env('WHATSAPP_M2M_PHONE_NUMBER_ID'),
        // Authentication template: the code goes in field_1
        'otp_template' => env('WHATSAPP_M2M_OTP_TEMPLATE'),
        // Utility template, its values are set by WHATSAPP_WELCOME_FIELDS below
        'welcome_template' => env('WHATSAPP_M2M_WELCOME_TEMPLATE'),
        // How the thank-you message is sent:
        //   template = "send-template" with all values in one "parameters" text (default)
        //   message  = "send-template-message" with field_1, field_2... (the way login codes are sent)
        'welcome_endpoint' => env('WHATSAPP_M2M_WELCOME_ENDPOINT', 'template'),
        'language' => env('WHATSAPP_M2M_LANGUAGE', 'en'),
    ],

    // Which values fill the thank-you template, in order ({{1}}, {{2}}, ...).
    // Choose from: name, event, registration_no, registered_on, event_date, date, venue, map_link, pass_link
    // or a fixed text like text:To be announced
    'welcome_fields' => array_values(array_filter(array_map('trim', explode(',', (string) env('WHATSAPP_WELCOME_FIELDS', 'name,event,registration_no,date,venue,pass_link'))))),

    // Dates in messages are shown in this time zone (the database keeps UTC)
    'timezone' => env('WHATSAPP_TIMEZONE', 'Asia/Kolkata'),

    'timeout' => (int) env('WHATSAPP_TIMEOUT', 15),

    // Address of the React site, used for the pass link in the thank-you message
    'frontend_url' => rtrim((string) env('FRONTEND_URL', env('APP_URL', 'http://localhost')), '/'),
];