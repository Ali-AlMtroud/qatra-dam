<?php

// Settings of the intelligent services; the Ministry can change the weights without new code.
return [
    'booking' => [
        'change_hours'     => 24,   // an appointment can be changed or cancelled until this many hours before it
        'donors_per_nurse' => 2,    // donors one nurse can supervise at the same time (with the beds, it limits the slots)
    ],
    'nurse' => [
        'sterilization_minutes' => 5,   // a released bed waits this long before the next donor
    ],
    'recommendation' => [
        'weights'           => ['need' => 0.5, 'proximity' => 0.3, 'availability' => 0.2],
        'radius_km'         => 40,
        'extended_radius_km'=> 80,
        'distance_scale_km' => 15,
        'top'               => 5,
    ],
    'rescue' => [
        'weights'       => ['surplus' => 0.35, 'expiry' => 0.25, 'travel' => 0.30, 'reliability' => 0.10],
        'margin_hours'  => ['RBC' => 24, 'Whole Blood' => 24, 'Platelets' => 12, 'Plasma' => 24, 'Cryoprecipitate' => 24],
        'hold_minutes'  => 10,
        'minutes_per_km'=> 1.5,
        'prepare_minutes' => 15,
    ],
    'rewards' => [
        'donation'             => 100,   // a donation whose bags passed the laboratory
        'transfusion'          => 50,    // one of the donor's bags was transfused to a patient
        'emergency_multiplier' => 2,     // donation in response to an emergency call
        'levels'               => ['Platinum' => 3000, 'Gold' => 1500, 'Silver' => 500, 'Bronze' => 0],   // highest first
    ],
    'inventory' => [
        'expiring_days'       => 7,   // "expiring soon" on the inventory screen
        'late_transfer_hours' => 4,   // a bag still in transit after this is flagged
    ],
    'ranking' => [
        'model_path'       => storage_path('app/models/donor_ranking_model.json'),
        'batch_margin'     => 1.3,
        'wait_minutes'     => 30,
        'max_calls_per_week' => 2,
    ],
];
