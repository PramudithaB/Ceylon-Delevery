<?php

/*
 * Public website details. Contact details are shown on the homepage only when they are set
 * here (or in .env): nothing is shown by default, so no contact information is ever made up.
 */
return [
    // Times on the public tracking page (the app itself stores and shows UTC).
    'display_timezone' => env('CEYLON_DISPLAY_TIMEZONE', 'Asia/Colombo'),

    /*
    | Cloudflare in front of the site (orange-cloud DNS). When enabled, the visitor's address is
    | taken from CF-Connecting-IP, but only for requests that come from these ranges
    | (https://www.cloudflare.com/ips/, checked December 2026; update if Cloudflare adds ranges).
    */
    'cloudflare' => [
        'enabled' => (bool) env('CLOUDFLARE_PROXY', false),
        'ranges' => [
            '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
            '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
            '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
            '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
            '2a06:98c0::/29', '2c0f:f248::/32',
        ],
    ],

    'contact' => [
        'phone' => env('CEYLON_CONTACT_PHONE'),
        'whatsapp' => env('CEYLON_CONTACT_WHATSAPP'),
        'email' => env('CEYLON_CONTACT_EMAIL'),
        'address' => env('CEYLON_CONTACT_ADDRESS'),
        'hours' => env('CEYLON_CONTACT_HOURS'),
    ],
];
