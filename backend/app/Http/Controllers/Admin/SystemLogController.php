<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SystemLog;
use Illuminate\Http\Request;

/** System admin: the central audit trail of the whole platform, newest first, 50 per page, with filters. */
class SystemLogController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'q' => 'nullable|string|max:100',
            'facility_id' => 'nullable|integer',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
        ]);
        $page = SystemLog::with(['staff:Staff_ID,Full_Name,Role_ID', 'staff.role', 'facility:Facility_ID,Name'])
            ->when($filters['q'] ?? null, fn ($q, $term) => $q->where(fn ($w) => $w->where('Action', 'like', "%{$term}%")
                ->orWhereHas('staff', fn ($s) => $s->where('Full_Name', 'like', "%{$term}%"))))
            ->when($filters['facility_id'] ?? null, fn ($q, $id) => $q->where('Facility_ID', $id))
            ->when($filters['from'] ?? null, fn ($q, $d) => $q->where('Timestamp', '>=', $d))
            ->when($filters['to'] ?? null, fn ($q, $d) => $q->where('Timestamp', '<', now()->parse($d)->addDay()))
            ->orderByDesc('Log_ID')
            ->paginate(50);

        return [
            'page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'total' => $page->total(),
            'items' => collect($page->items())->map(fn (SystemLog $l) => [
                'id' => $l->Log_ID, 'time' => $l->Timestamp?->format('Y-m-d H:i'), 'staff' => $l->staff?->Full_Name,
                'role' => $l->staff?->roleKey(), 'facility' => $l->facility?->Name, 'action' => $l->Action,
                'entity' => $l->Entity_Affected, 'entity_id' => $l->Entity_ID, 'details' => $l->Details,
            ]),
        ];
    }
}
