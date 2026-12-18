<?php

namespace App\Services\Rescue;

class BloodCompatibility
{
    /** Red cell donors acceptable for each patient type, best match first (O- last: it is rare). */
    private const RBC = [
        'O-'  => ['O-'],
        'O+'  => ['O+', 'O-'],
        'A-'  => ['A-', 'O-'],
        'A+'  => ['A+', 'A-', 'O+', 'O-'],
        'B-'  => ['B-', 'O-'],
        'B+'  => ['B+', 'B-', 'O+', 'O-'],
        'AB-' => ['AB-', 'A-', 'B-', 'O-'],
        'AB+' => ['AB+', 'AB-', 'A+', 'B+', 'A-', 'B-', 'O+', 'O-'],
    ];

    /** Substitutes are only offered for red cells; other products are requested with the same type. */
    public static function sources(string $bloodType, string $product): array
    {
        return in_array($product, ['RBC', 'Whole Blood'], true) ? self::RBC[$bloodType] : [$bloodType];
    }
}
