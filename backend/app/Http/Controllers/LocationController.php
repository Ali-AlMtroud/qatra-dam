<?php

namespace App\Http\Controllers;

use App\Models\Location;

/** Cities with their governorate, for the registration form. */
class LocationController extends Controller
{
    public function cities()
    {
        return Location::with('parent:Location_ID,Name')
            ->where('Level', 'City')
            ->orderBy('Parent_ID')->orderBy('Name')
            ->get(['Location_ID', 'Name', 'Parent_ID'])
            ->map(fn ($c) => ['id' => $c->Location_ID, 'name' => $c->Name, 'region' => $c->parent?->Name]);
    }
}
