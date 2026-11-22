<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Deactivating somebody ends the session they already have open.
 *
 * Fortify's gate only refuses the next sign-in, so without this a departing
 * staff member deactivated at eleven keeps full use of the panel until their
 * session expires — which is the opposite of what the person who clicked
 * Deactivate was told would happen.
 *
 * It is also what makes the staff screen's rule complete: nobody may deactivate
 * their own account, so the one account left active can only be deactivated by
 * another active one, and the panel cannot be emptied of people who can sign in.
 */
class EnsureStaffIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ! $user->isActive()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            /*
             * Told plainly, unlike a failed sign-in. The silence there is to
             * keep an unauthenticated caller from learning that an address
             * exists; whoever got this far holds a session proving the account
             * is theirs, so there is nothing left to withhold — and being put
             * back on the sign-in screen mid-task with no reason given is how
             * a deactivation turns into a support ticket.
             */
            return redirect()->route('login')->with(
                'error',
                'Your account has been deactivated, so you have been signed out. '
                .'Another admin can turn it back on.',
            );
        }

        return $next($request);
    }
}
