<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Turning a staff account's sign-in off and on again.
 *
 * Two endpoints rather than one toggle: a page left open while somebody else
 * acts is the ordinary case on a shared panel, and a toggle posted from a
 * stale row would do the opposite of what its button said.
 *
 * Both are POST. DELETE would be the honest verb for a removal, and a removal
 * is the one thing this screen must never suggest it does.
 */
class StaffActivationController extends Controller
{
    public function deactivate(Request $request, User $user): RedirectResponse
    {
        $blocker = $user->deactivationBlocker($request->user());

        if ($blocker !== null) {
            return back()->with('error', $blocker);
        }

        $user->update(['is_active' => false]);

        return back()->with(
            'status',
            "{$user->name} can no longer sign in. Their name stays on everything they touched.",
        );
    }

    public function reactivate(User $user): RedirectResponse
    {
        if ($user->isActive()) {
            return back();
        }

        $user->update(['is_active' => true]);

        return back()->with(
            'status',
            "{$user->name} can sign in again with the password they had. "
            .'If they no longer have it, “Forgotten your password?” on the sign-in page sends a new link.',
        );
    }
}
