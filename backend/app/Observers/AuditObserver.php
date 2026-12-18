<?php

namespace App\Observers;

use App\Models\Staff;
use App\Models\SystemLog;
use Illuminate\Database\Eloquent\Model;

/**
 * Audit trail (SYSTEM_LOG) written by a Model Observer: every change a staff member makes to a watched table is
 * recorded with who, where, when and what changed (old -> new). Secrets and patient identity are never copied.
 * Changes by donors, imports and scheduled jobs (no signed-in staff) are not part of this trail.
 */
class AuditObserver
{
    private const HIDDEN = ['Password_Hash', 'Two_Factor_Secret', 'Patient_National_ID', 'QR_Token', 'Self_Assessment', 'remember_token'];

    public function created(Model $model): void
    {
        $this->log($model, 'created', array_diff_key($model->getAttributes(), array_flip(self::HIDDEN)));
    }

    public function updated(Model $model): void
    {
        $changes = [];
        foreach (array_diff_key($model->getChanges(), array_flip(self::HIDDEN)) as $field => $new) {
            $changes[$field] = [$model->getOriginal($field), $new];
        }
        if ($changes) {
            $this->log($model, 'updated', $changes);
        }
    }

    public function deleted(Model $model): void
    {
        $this->log($model, 'deleted', []);
    }

    private function log(Model $model, string $event, array $details): void
    {
        $staff = auth()->user();
        if (! $staff instanceof Staff) {
            return;
        }
        SystemLog::create([
            'Staff_ID' => $staff->Staff_ID,
            'Facility_ID' => $staff->Facility_ID,
            'Action' => "{$model->getTable()}.{$event}",
            'Entity_Affected' => $model->getTable(),
            'Entity_ID' => $model->getKey(),
            'Timestamp' => now(),
            'Details' => array_map(fn ($v) => $v instanceof \DateTimeInterface ? $v->format('Y-m-d H:i:s') : $v, $details),
        ]);
    }
}
