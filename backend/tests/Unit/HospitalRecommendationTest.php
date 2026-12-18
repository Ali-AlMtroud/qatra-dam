<?php

namespace Tests\Unit;

use App\Services\Recommendation\HospitalRecommendationService as S;
use PHPUnit\Framework\TestCase;

class HospitalRecommendationTest extends TestCase
{
    private array $w = ['need' => 0.5, 'proximity' => 0.3, 'availability' => 0.2];

    public function test_need_is_zero_when_stock_covers_minimum_and_use(): void
    {
        $this->assertSame(0.0, S::needValue(min: 10, use: 20, stock: 35, incoming: 0));
    }

    public function test_need_is_one_when_stock_is_empty(): void
    {
        $this->assertSame(1.0, S::needValue(min: 10, use: 10, stock: 0, incoming: 0));
    }

    public function test_incoming_donations_reduce_need(): void
    {
        $this->assertLessThan(S::needValue(10, 10, 3, 0), S::needValue(10, 10, 3, 5));
    }

    public function test_hospital_in_need_beats_nearer_hospital(): void
    {
        $near = S::score(0.10, 0.82, 0.30, $this->w);   // hospital A, 3 km
        $needy = S::score(0.85, 0.55, 0.60, $this->w);  // hospital B, 9 km
        $this->assertEqualsWithDelta(0.36, $near, 0.01);
        $this->assertEqualsWithDelta(0.71, $needy, 0.01);
        $this->assertGreaterThan($near, $needy);
    }
}
