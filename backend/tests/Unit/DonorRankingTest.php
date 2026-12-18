<?php

namespace Tests\Unit;

use Modules\EmergencyNotification\Services\DonorRankingService;
use Tests\TestCase;

class DonorRankingTest extends TestCase
{
    public function test_batch_size_follows_the_acceptance_probability(): void
    {
        $queue = collect(range(1, 200))->map(fn () => (object) ['p_accept' => 0.25]);
        // 10 donors needed / 0.25 x 1.3 = 52
        $this->assertSame(52, app(DonorRankingService::class)->batchSize($queue, 10));
    }

    public function test_probability_is_between_zero_and_one(): void
    {
        $p = app(DonorRankingService::class)->probability(['accept_rate' => 0.8, 'urgency' => 3]);
        $this->assertGreaterThan(0, $p);
        $this->assertLessThan(1, $p);
    }
}
