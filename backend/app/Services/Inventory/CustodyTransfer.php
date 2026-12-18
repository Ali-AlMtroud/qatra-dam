<?php

namespace App\Services\Inventory;

use App\Events\InventoryEvent;
use App\Models\BloodUnit;
use App\Models\Facility;
use App\Models\Staff;
use App\Models\Transfer;
use App\Services\Rescue\RescueSourceService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Custody Transfer between facilities (use case of chapter 3):
 * Requested (approved plan of service 2) -> In Transit (source scans the bag, signed with Sent_By)
 * -> Confirmed (destination scans it, the bag changes owner) or Damaged.
 */
class CustodyTransfer
{
    /**
     * Turns the approved part of a rescue plan into transfer requests, one per bag.
     *
     * @param  int[]  $unitIds
     * @return Collection<Transfer>
     */
    public function request(Staff $staff, array $unitIds): Collection
    {
        $transfers = DB::transaction(function () use ($staff, $unitIds) {
            $units = BloodUnit::withoutGlobalScope('facility')->whereIn('Blood_Unit_ID', $unitIds)
                ->where('Status', 'Available')->where('Expiration_Date', '>', now())
                ->where('Current_Facility_ID', '!=', $staff->Facility_ID)
                ->whereDoesntHave('transfers', fn ($q) => $q->whereIn('Status', RescueSourceService::OPEN_TRANSFER))
                ->lockForUpdate()->get()
                ->filter(fn ($u) => in_array(Cache::get("rescue:hold:{$u->Blood_Unit_ID}"), [null, $staff->Facility_ID], true));
            if ($units->count() !== count(array_unique($unitIds))) {
                throw ValidationException::withMessages(['units' => __('Some bags of the plan are no longer available. Plan again.')]);
            }

            return $units->map(fn ($u) => Transfer::create([
                'Blood_Unit_ID' => $u->Blood_Unit_ID, 'From_Facility_ID' => $u->Current_Facility_ID,
                'To_Facility_ID' => $staff->Facility_ID, 'Requested_By' => $staff->Staff_ID, 'Status' => 'Requested',
            ]))->values();
        });

        foreach ($unitIds as $id) {
            Cache::forget("rescue:hold:{$id}");   // the open transfer now protects the bag
        }
        foreach ($transfers->groupBy('From_Facility_ID') as $from => $group) {
            $unit = BloodUnit::withoutGlobalScope('facility')->find($group->first()->Blood_Unit_ID);
            InventoryEvent::dispatch('transfer_requested', $this->inventoryStaff($from), [
                'to' => $staff->facility->Name, 'count' => $group->count(), 'blood_type' => $unit->Blood_Type, 'product' => $unit->Product_Type,
            ]);
        }

        return $transfers;
    }

    /** The source scans the bag when it leaves: the bag is In Transit and the sender signs. */
    public function send(Staff $staff, string $barcode): Transfer
    {
        $transfer = DB::transaction(function () use ($staff, $barcode) {
            [$transfer, $unit] = $this->find($barcode, 'From_Facility_ID', $staff->Facility_ID, 'Requested');
            $unit->moveTo('In Transit');
            $transfer->update(['Status' => 'In Transit', 'Sent_By' => $staff->Staff_ID, 'Initiated_At' => now()]);

            return $transfer;
        });
        InventoryEvent::dispatch('transfer_sent', $this->inventoryStaff($transfer->To_Facility_ID), [
            'from' => $staff->facility->Name, 'barcode' => $barcode,
        ]);

        return $transfer;
    }

    /** The destination scans the bag on arrival: it changes owner and joins the stock. */
    public function receive(Staff $staff, string $barcode): Transfer
    {
        return DB::transaction(function () use ($staff, $barcode) {
            [$transfer, $unit] = $this->find($barcode, 'To_Facility_ID', $staff->Facility_ID, 'In Transit');
            $unit->moveTo('Available', ['Current_Facility_ID' => $staff->Facility_ID]);
            $transfer->update(['Status' => 'Confirmed', 'Received_By' => $staff->Staff_ID, 'Confirmed_At' => now()]);

            return $transfer;
        });
    }

    /** The bag arrived broken, leaked or too warm: it is discarded and the transfer closed as damaged. */
    public function damaged(Staff $staff, string $barcode, string $note): Transfer
    {
        return DB::transaction(function () use ($staff, $barcode, $note) {
            [$transfer, $unit] = $this->find($barcode, 'To_Facility_ID', $staff->Facility_ID, 'In Transit');
            $unit->moveTo('Discarded', ['Rejection_Reason' => "Damaged in transfer: {$note}"]);
            $transfer->update(['Status' => 'Damaged', 'Received_By' => $staff->Staff_ID, 'Damage_Note' => $note, 'Confirmed_At' => now()]);

            return $transfer;
        });
    }

    /** Either side cancels a request that has not left yet; the bag stays in the source's stock. */
    public function cancel(Staff $staff, int $transferId): Transfer
    {
        $transfer = Transfer::where('Status', 'Requested')
            ->where(fn ($q) => $q->where('From_Facility_ID', $staff->Facility_ID)->orWhere('To_Facility_ID', $staff->Facility_ID))
            ->find($transferId);
        if (! $transfer) {
            throw ValidationException::withMessages(['transfer' => __('Only a request that has not been sent can be cancelled.')]);
        }
        $transfer->update(['Status' => 'Cancelled', 'Cancelled_At' => now()]);

        return $transfer;
    }

    /** Open transfers of the facility (both directions) and the last closed ones. */
    public function list(int $facilityId): Collection
    {
        $late = now()->subHours(config('qatra.inventory.late_transfer_hours'));
        $base = fn () => Transfer::with(['bloodUnit' => fn ($q) => $q->withoutGlobalScope('facility')])
            ->where(fn ($q) => $q->where('From_Facility_ID', $facilityId)->orWhere('To_Facility_ID', $facilityId));
        $names = Facility::pluck('Name', 'Facility_ID');

        return $base()->whereIn('Status', RescueSourceService::OPEN_TRANSFER)->orderBy('Transfer_ID')->get()
            ->concat($base()->whereNotIn('Status', RescueSourceService::OPEN_TRANSFER)->orderByDesc('Transfer_ID')->limit(20)->get())
            ->map(fn (Transfer $t) => [
                'id' => $t->Transfer_ID,
                'direction' => $t->To_Facility_ID === $facilityId ? 'incoming' : 'outgoing',
                'from' => $names[$t->From_Facility_ID] ?? null,
                'to' => $names[$t->To_Facility_ID] ?? null,
                'barcode' => $t->bloodUnit?->Barcode,
                'blood_type' => $t->bloodUnit?->Blood_Type,
                'product' => $t->bloodUnit?->Product_Type,
                'expires' => $t->bloodUnit?->Expiration_Date?->format('Y-m-d H:i'),
                'status' => $t->Status,
                'sent_at' => $t->Initiated_At?->format('Y-m-d H:i'),
                'late' => $t->Status === 'In Transit' && $t->Initiated_At?->lt($late),
            ]);
    }

    /** @return array{0: Transfer, 1: BloodUnit} */
    private function find(string $barcode, string $side, int $facilityId, string $status): array
    {
        $unit = BloodUnit::withoutGlobalScope('facility')->where('Barcode', $barcode)->lockForUpdate()->first();
        $transfer = $unit ? Transfer::where(['Blood_Unit_ID' => $unit->Blood_Unit_ID, $side => $facilityId, 'Status' => $status])->lockForUpdate()->first() : null;
        if (! $transfer) {
            throw ValidationException::withMessages(['barcode' => $status === 'Requested'
                ? __('No transfer request to send for this bag.')
                : __('No bag on its way to your facility with this barcode.')]);
        }

        return [$transfer, $unit];
    }

    /** @return int[] active inventory supervisors of the facility (the people who prepare and receive bags) */
    public function inventoryStaff(int $facilityId): array
    {
        return $this->staffOf($facilityId, 'inventory');
    }

    /** @return int[] active blood bank managers of the facility */
    public function managers(int $facilityId): array
    {
        return $this->staffOf($facilityId, 'manager');
    }

    /** @return int[] */
    private function staffOf(int $facilityId, string $role): array
    {
        return Staff::where(['Facility_ID' => $facilityId, 'Is_Active' => true])
            ->whereHas('role', fn ($q) => $q->where('Role_Name', Staff::ROLES[$role]))
            ->pluck('Staff_ID')->all();
    }
}
