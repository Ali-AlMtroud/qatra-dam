<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use LogicException;

/** A blood bag was asked to move to a state its lifecycle does not allow (for example Discarded -> Available). */
class InvalidBagTransition extends LogicException
{
    public function __construct(public readonly string $barcode, public readonly string $from, public readonly string $to)
    {
        parent::__construct("Blood unit {$barcode}: {$from} -> {$to} is not allowed.");
    }

    /** Reaches the API as a 422 with a readable message instead of a server error. */
    public function render(): JsonResponse
    {
        return response()->json([
            'message' => __('This bag cannot move from :from to :to.', ['from' => __($this->from), 'to' => __($this->to)]),
            'errors' => ['status' => [__('Invalid bag transition')]],
        ], 422);
    }
}
