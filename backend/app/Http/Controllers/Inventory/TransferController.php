<?php

namespace App\Http\Controllers\Inventory;

use App\Http\Controllers\Controller;
use App\Services\Inventory\CustodyTransfer;
use App\Services\Inventory\StockOverview;
use App\Services\Rescue\RescueSourceService;
use App\Support\DonationRules;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Shortages, the rescue plan of service 2, and the custody transfer (send / receive by barcode). */
class TransferController extends Controller
{
    public function __construct(private CustodyTransfer $transfers) {}

    public function shortages(Request $request, StockOverview $stock)
    {
        return $stock->shortages($request->user()->Facility_ID);
    }

    /** Service 2: where the missing bags should come from. The proposed bags are held for a few minutes. */
    public function plan(Request $request, RescueSourceService $rescue)
    {
        $data = $request->validate([
            'blood_type' => ['required', Rule::in(DonationRules::BLOOD_TYPES)],
            'product' => ['required', Rule::in(StockOverview::PRODUCTS)],
            'quantity' => 'required|integer|min:1|max:50',
            'urgency' => 'required|in:Routine,Urgent,Critical',
        ]);
        $user = $request->user();

        return $rescue->plan($user->facility, $data['blood_type'], $data['product'], $data['quantity'], $data['urgency']);
    }

    /** The supervisor approves the plan (or a part of it): one transfer request per bag. */
    public function approve(Request $request)
    {
        $data = $request->validate(['units' => 'required|array|min:1|max:50', 'units.*' => 'integer']);

        return response()->json(['requested' => $this->transfers->request($request->user(), $data['units'])->count()], 201);
    }

    public function index(Request $request)
    {
        return $this->transfers->list($request->user()->Facility_ID);
    }

    public function send(Request $request)
    {
        return $this->transfers->send($request->user(), $request->validate(['barcode' => 'required|string'])['barcode']);
    }

    public function receive(Request $request)
    {
        return $this->transfers->receive($request->user(), $request->validate(['barcode' => 'required|string'])['barcode']);
    }

    public function damaged(Request $request)
    {
        $data = $request->validate(['barcode' => 'required|string', 'note' => 'required|string|max:255']);

        return $this->transfers->damaged($request->user(), $data['barcode'], $data['note']);
    }

    public function cancel(Request $request, int $id)
    {
        return $this->transfers->cancel($request->user(), $id);
    }
}
