<?php

namespace App\Support;

/** Fixed medical and logistic rules of a donation, shared by booking, the nurse screens and the laboratory. */
final class DonationRules
{
    /** Minutes a donor occupies a bed. */
    public const DURATION = ['Whole Blood' => 30, 'Plasma' => 45, 'Platelets' => 90, 'Double Red Cells' => 45];

    /** Facility types able to collect each donation type (apheresis needs a blood bank or a hospital). */
    public const FACILITY_TYPES = [
        'Whole Blood' => ['Hospital', 'Blood Bank', 'Collection Center', 'Mobile Unit'],
        'Double Red Cells' => ['Hospital', 'Blood Bank'],
        'Plasma' => ['Hospital', 'Blood Bank'],
        'Platelets' => ['Hospital', 'Blood Bank'],
    ];

    /** Bags created by one donation (a whole-blood donation is separated into red cells and plasma). */
    public const PRODUCTS = [
        'Whole Blood' => ['RBC', 'Plasma'],
        'Plasma' => ['Plasma'],
        'Platelets' => ['Platelets'],
        'Double Red Cells' => ['RBC', 'RBC'],
    ];

    /** Shelf life in days from collection. */
    public const SHELF_DAYS = ['Whole Blood' => 35, 'RBC' => 42, 'Plasma' => 365, 'Platelets' => 5, 'Cryoprecipitate' => 365];

    public const BLOOD_TYPES = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

    /** Booking window: today up to this many days ahead. */
    public const BOOKING_DAYS = 14;

    /** Self-assessment (Table 3-3): question => the answer that allows donating (null = information for the nurse). */
    public const SELF_ASSESSMENT = [
        'feeling_well' => true,
        'weight_over_50kg' => true,
        'recent_illness_14d' => false,
        'tattoo_or_piercing_6m' => false,
        'travel_malaria_area_12m' => false,
        'chronic_disease' => false,             // heart disease, insulin-treated diabetes, cancer, epilepsy, bleeding disorder
        'pregnant_or_breastfeeding' => false,   // asked to female donors only
        'medications' => null,
    ];

    /** @return string[] questions whose answer prevents donating now */
    public static function failedSelfAssessment(array $answers, string $gender): array
    {
        $failed = [];
        foreach (self::SELF_ASSESSMENT as $question => $required) {
            if ($required === null || ($question === 'pregnant_or_breastfeeding' && $gender !== 'Female')) {
                continue;
            }
            if (($answers[$question] ?? null) !== $required) {
                $failed[] = $question;
            }
        }

        return $failed;
    }

    /**
     * Clinical deferral from the vital signs measured by the nurse.
     *
     * @return array{reason: string, days: int}|null  null = the donor may donate
     */
    public static function clinicalDeferral(string $gender, int $systolic, int $diastolic, float $hemoglobin, int $pulse, float $temperature): ?array
    {
        $r = self::vitalRanges($gender);

        return match (true) {
            $hemoglobin < $r['hemoglobin']['min'] => ['reason' => 'Low hemoglobin', 'days' => 90],
            $systolic > $r['systolic']['max'] || $diastolic > $r['diastolic']['max'] || $systolic < $r['systolic']['min'] => ['reason' => 'Blood pressure out of range', 'days' => 14],
            $temperature > $r['temperature']['max'] => ['reason' => 'Fever / raised temperature', 'days' => 14],
            $pulse < $r['pulse']['min'] || $pulse > $r['pulse']['max'] => ['reason' => 'Abnormal pulse rate', 'days' => 7],
            default => null,
        };
    }

    /** Accepted range of each vital sign for donation (null = no limit on that side). */
    public static function vitalRanges(string $gender): array
    {
        return [
            'hemoglobin' => ['min' => $gender === 'Male' ? 13.0 : 12.5, 'max' => null],
            'systolic' => ['min' => 90, 'max' => 180],
            'diastolic' => ['min' => null, 'max' => 100],
            'pulse' => ['min' => 50, 'max' => 100],
            'temperature' => ['min' => null, 'max' => 37.5],
        ];
    }
}
