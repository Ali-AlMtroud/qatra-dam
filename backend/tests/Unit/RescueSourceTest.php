<?php

namespace Tests\Unit;

use App\Services\Rescue\BloodCompatibility;
use App\Services\Rescue\RescueSourceService as S;
use PHPUnit\Framework\TestCase;

class RescueSourceTest extends TestCase
{
    private array $w = ['surplus' => 0.35, 'expiry' => 0.25, 'travel' => 0.30, 'reliability' => 0.10];

    public function test_example_from_the_study(): void
    {
        $bank = S::score(1.00, S::expiryUrgency(6, 'RBC'), 0.40, 0.98, $this->w);
        $hospitalY = S::score(0.25, S::expiryUrgency(3, 'RBC'), 0.25, 0.95, $this->w);
        $this->assertEqualsWithDelta(0.73, $bank, 0.01);
        $this->assertEqualsWithDelta(0.58, $hospitalY, 0.01);
    }

    public function test_urgency_is_relative_to_the_product_shelf_life(): void
    {
        // two days left is routine for platelets (5-day life) but urgent for red cells (42-day life)
        $this->assertEqualsWithDelta(0.6, S::expiryUrgency(2, 'Platelets'), 0.001);
        $this->assertEqualsWithDelta(0.8, S::expiryUrgency(2, 'RBC'), 0.001);
        $this->assertSame(1.0, S::expiryUrgency(0, 'Platelets'));
    }

    public function test_o_negative_is_the_last_substitute(): void
    {
        $this->assertSame(['A+', 'A-', 'O+', 'O-'], BloodCompatibility::sources('A+', 'RBC'));
        $this->assertSame(['A+'], BloodCompatibility::sources('A+', 'Platelets'));
    }
}
