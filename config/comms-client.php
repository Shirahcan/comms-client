<?php

return [

    /*
    | Loopback, always. comms-service holds the estate's WhatsApp and Twilio credentials; the
    | public comms host forwards only the providers' webhooks.
    */
    'base_url' => env('COMMS_SERVICE_URL', 'http://127.0.0.1:8012'),

    /*
    | Issued BY the service (`php artisan comms:issue-key <product>`): the callee owns the key.
    | This product never mints its own.
    */
    'trust_key' => env('COMMS_SERVICE_TRUST_KEY', ''),

    /* A backstop against a hung socket. Meta calls behind the service take about a second. */
    'timeout' => (int) env('COMMS_SERVICE_TIMEOUT', 15),

    /*
    | The secret comms-service signs this product's event callbacks with (`comms:set-callback`
    | prints it once). Only needed by the callback receiver.
    */
    'callback_secret' => env('COMMS_SERVICE_CALLBACK_SECRET', ''),

    /*
    |--------------------------------------------------------------------------
    | Deliberately absent
    |--------------------------------------------------------------------------
    |
    | ⚠ No Meta token, no app secret, no phone number id, no Twilio credentials. The moment a
    | product's config names one, the single source of truth has leaked back out of the service.
    |
    */

];
