<?php

namespace App\Http\Middleware;

use App\Models\Donor;
use App\Models\Staff;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Role-based access control. Usage: ->middleware('role:donor') or ->middleware('role:nurse,lab').
 * Keys: donor, nurse, lab, inventory, manager, ministry, institution, admin.
 */
class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        $allowed = match (true) {
            $user instanceof Donor => in_array('donor', $roles, true),
            $user instanceof Staff => $user->Is_Active && $user->hasRole(...$roles),
            default => false,
        };
        abort_unless($allowed, 403, __('This action is not allowed for your role.'));

        return $next($request);
    }
}
