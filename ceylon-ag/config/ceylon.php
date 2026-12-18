<?php

/*
 * Public website details. Contact details are shown on the homepage only when they are set
 * here (or in .env): nothing is shown by default, so no contact information is ever made up.
 */
return [
    // Times on the public tracking page (the app itself stores and shows UTC).
    'display_timezone' => env('CEYLON_DISPLAY_TIMEZONE', 'Asia/Colombo'),

    'contact' => [
        'phone' => env('CEYLON_CONTACT_PHONE'),
        'whatsapp' => env('CEYLON_CONTACT_WHATSAPP'),
        'email' => env('CEYLON_CONTACT_EMAIL'),
        'address' => env('CEYLON_CONTACT_ADDRESS'),
        'hours' => env('CEYLON_CONTACT_HOURS'),
    ],
];
