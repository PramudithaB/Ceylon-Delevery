<?php

return [
    // Pre-filled on the new parcel form; the Admin can change it per parcel.
    'default_delivery_fee' => env('COURIER_DEFAULT_DELIVERY_FEE', '0.00'),

    'max_items_per_parcel' => 20,

    'districts' => [
        'Ampara', 'Anuradhapura', 'Badulla', 'Batticaloa', 'Colombo', 'Galle', 'Gampaha',
        'Hambantota', 'Jaffna', 'Kalutara', 'Kandy', 'Kegalle', 'Kilinochchi', 'Kurunegala',
        'Mannar', 'Matale', 'Matara', 'Monaragala', 'Mullaitivu', 'Nuwara Eliya',
        'Polonnaruwa', 'Puttalam', 'Ratnapura', 'Trincomalee', 'Vavuniya',
    ],
];
