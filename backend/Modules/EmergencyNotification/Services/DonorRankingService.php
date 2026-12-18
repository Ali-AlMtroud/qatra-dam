<?php

namespace Modules\EmergencyNotification\Services;

use App\Support\Geo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DonorRankingService
{
    private const URGENCY = ['Low' => 0, 'Medium' => 1, 'High' => 2, 'Critical' => 3];

    private ?array $model = null;

    /** Adds p_accept and score to every donor and returns them best first. */
    public function rank(Collection $donors, object $call, float $lat, float $lon): Collection
    {
        $history = $this->history($donors->pluck('donor_id'));
        $recent = $this->notifiedThisWeek($donors->pluck('donor_id'));
        $max = config('qatra.ranking.max_calls_per_week');
        $scale = $call->Scope === 'National' ? 100 : ($this->model()['distance_scale_km'] ?? 20);

        return $donors
            ->reject(fn ($d) => ($recent[$d->donor_id] ?? 0) >= $max)   // fairness cap
            ->map(function ($d) use ($history, $call, $lat, $lon, $scale) {
                $d->distance_km = Geo::km($d->latitude, $d->longitude, $lat, $lon);
                $d->p_accept = $this->probability($this->features($d, $history[$d->donor_id] ?? null, $call));
                $d->score = $d->p_accept * exp(-$d->distance_km / $scale);

                return $d;
            })
            ->sortByDesc('score')
            ->values();
    }

    /** Batch = remaining target / mean P(accept) of the next donors x margin. */
    public function batchSize(Collection $queue, int $remaining): int
    {
        $mean = max(0.02, $queue->take(50)->avg('p_accept') ?? 0.1);

        return (int) min($queue->count(), ceil($remaining / $mean * config('qatra.ranking.batch_margin')));
    }

    /** Logistic regression: P = 1 / (1 + e^-(b0 + sum bi xi)). Falls back to the distance order if no model. */
    public function probability(array $x): float
    {
        $m = $this->model();
        if (! $m) {
            return 0.5;
        }
        $z = $m['intercept'];
        foreach ($m['coefficients'] as $name => $b) {
            $z += $b * ($x[$name] ?? 0);
        }

        return 1 / (1 + exp(-$z));
    }

    private function features(object $d, ?object $h, object $call): array
    {
        $notified = $h->notified ?? 0;
        $accepted = $h->accepted ?? 0;
        $rate = $this->model()['global_accept_rate'] ?? 0.12;
        $sent = now();

        return [
            'accept_rate'         => ($accepted + 2 * $rate) / ($notified + 2),   // smoothed for new donors
            'prior_notified'      => $notified,
            'log_distance'        => log(1 + $d->distance_km),
            'days_since_donation' => $d->last_donation_date ? min(730, now()->diffInDays($d->last_donation_date)) : 730,
            'total_donations'     => $d->total_donations,
            'urgency'             => self::URGENCY[$call->Urgency_Level],
            'scope_regional'      => (int) ($call->Scope === 'Regional'),
            'scope_national'      => (int) ($call->Scope === 'National'),
            'is_night'            => (int) ($sent->hour >= 22 || $sent->hour < 7),
            'is_friday'           => (int) $sent->isFriday(),
            'is_ambassador'       => (int) $d->is_ambassador,
            'has_institution'     => (int) $d->has_institution,
        ];
    }

    /** Past responses come from the module's own table, so the isolation is kept. */
    private function history(Collection $ids): Collection
    {
        return DB::table('emergency_response')
            ->whereIn('Donor_ID', $ids)
            ->whereIn('Response', ['Accepted', 'Declined', 'No Response'])
            ->groupBy('Donor_ID')
            ->get(['Donor_ID', DB::raw('COUNT(*) AS notified'), DB::raw("SUM(Response = 'Accepted') AS accepted")])
            ->keyBy('Donor_ID');
    }

    private function notifiedThisWeek(Collection $ids): Collection
    {
        return DB::table('emergency_response')
            ->whereIn('Donor_ID', $ids)
            ->where('Notified_At', '>=', now()->subDays(7))
            ->groupBy('Donor_ID')
            ->selectRaw("Donor_ID AS k, COUNT(*) AS n")
            ->pluck('n', 'k');
    }

    private function model(): ?array
    {
        if ($this->model === null && is_file($path = config('qatra.ranking.model_path'))) {
            $this->model = json_decode(file_get_contents($path), true);
        }

        return $this->model;
    }
}
