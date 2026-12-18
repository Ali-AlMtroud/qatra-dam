<?php

namespace Tests\Unit;

use App\Exceptions\InvalidBagTransition;
use App\Models\BloodUnit;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The blood bag state machine (State pattern, Figure 4-2): only the listed transitions are possible. */
class BloodUnitLifecycleTest extends TestCase
{
    /** The eight statuses of the blood_unit.Status column in the ERD. */
    private const STATES = ['Collected', 'Under Testing', 'Available', 'Reserved', 'In Transit', 'Transfused', 'Expired', 'Discarded'];

    private function bag(string $status): BloodUnit
    {
        return (new BloodUnit)->forceFill(['Barcode' => 'QD-TEST', 'Status' => $status]);
    }

    public function test_every_status_of_the_erd_has_its_rule(): void
    {
        $this->assertEqualsCanonicalizing(self::STATES, array_keys(BloodUnit::TRANSITIONS));
        foreach (BloodUnit::TRANSITIONS as $targets) {
            $this->assertEmpty(array_diff($targets, self::STATES));   // no target outside the ERD statuses
        }
    }

    public function test_the_normal_journey_of_a_bag_is_allowed(): void
    {
        // collected -> tested -> stock -> reserved for a patient -> transfused
        $path = ['Collected', 'Under Testing', 'Available', 'Reserved', 'Transfused'];
        for ($i = 1; $i < count($path); $i++) {
            $this->assertTrue($this->bag($path[$i - 1])->canMoveTo($path[$i]), "{$path[$i - 1]} -> {$path[$i]}");
        }
        // custody transfer: the bag leaves one hospital and is received as stock by another
        $this->assertTrue($this->bag('Available')->canMoveTo('In Transit'));
        $this->assertTrue($this->bag('In Transit')->canMoveTo('Available'));
    }

    public static function forbiddenTransitions(): array
    {
        return [
            'a discarded bag never returns to stock' => ['Discarded', 'Available'],
            'a discarded bag is never transfused' => ['Discarded', 'Transfused'],
            'an expired bag never returns to stock' => ['Expired', 'Available'],
            'a transfused bag cannot be reused' => ['Transfused', 'Available'],
            'no stock without laboratory tests' => ['Collected', 'Available'],
            'no transfusion before testing' => ['Under Testing', 'Transfused'],
            'no transfusion without a reservation' => ['Available', 'Transfused'],
            'a bag in transit is not given to a patient' => ['In Transit', 'Transfused'],
            'a bag in transit is received before it can expire' => ['In Transit', 'Expired'],
            'a tested bag is not tested again' => ['Available', 'Under Testing'],
            'a reserved bag is not sent away' => ['Reserved', 'In Transit'],
            'no change to the same status' => ['Available', 'Available'],
        ];
    }

    #[DataProvider('forbiddenTransitions')]
    public function test_forbidden_transition_is_refused_and_the_bag_keeps_its_status(string $from, string $to): void
    {
        $bag = $this->bag($from);
        $this->assertFalse($bag->canMoveTo($to));

        try {
            $bag->moveTo($to);
            $this->fail("{$from} -> {$to} should be refused");
        } catch (InvalidBagTransition $e) {
            $this->assertSame([$from, $to], [$e->from, $e->to]);
        }
        $this->assertSame($from, $bag->Status);
    }

    public function test_final_states_have_no_way_out(): void
    {
        foreach (['Transfused', 'Expired', 'Discarded'] as $final) {
            foreach (self::STATES as $to) {
                $this->assertFalse($this->bag($final)->canMoveTo($to), "{$final} -> {$to}");
            }
        }
    }

    public function test_the_whole_matrix_matches_the_table(): void
    {
        $allowed = 0;
        foreach (self::STATES as $from) {
            foreach (self::STATES as $to) {
                $expected = in_array($to, BloodUnit::TRANSITIONS[$from], true);
                $this->assertSame($expected, $this->bag($from)->canMoveTo($to), "{$from} -> {$to}");
                $allowed += (int) $expected;
            }
        }
        $this->assertSame(12, $allowed);   // 12 allowed of the 64 possible pairs
    }
}
