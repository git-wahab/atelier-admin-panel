<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StaffRequest;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Who can sign in to the panel.
 *
 * There is no destroy, and there never will be: a staff member's name sits on
 * the orders they moved and the stock they counted, and deleting the row would
 * leave those records explaining themselves with nobody's name on them.
 * Deactivating is what stops somebody signing in.
 */
class StaffController extends Controller
{
    public function index(): View
    {
        $staff = User::query()->orderBy('name')->get();

        return view('admin.staff.index', [
            'staff' => $staff,

            // Counted off the list already loaded rather than asked for again:
            // this is a short list, read whole, and the number the rows need is
            // the number the page is showing.
            'activeCount' => $staff->filter->isActive()->count(),
        ]);
    }

    /**
     * Invite somebody.
     *
     * The account is created with a password nobody is told — not even the
     * admin sending the invitation — and the emailed link is what lets its
     * owner choose one. That link is Fortify's own password reset, so there is
     * no second way into the panel to keep secure.
     */
    public function store(StaffRequest $request): RedirectResponse
    {
        $user = User::query()->create([
            'name' => $request->string('name')->toString(),
            'email' => $request->string('email')->toString(),
            'password' => Str::password(32),
            'is_active' => true,
        ]);

        $status = Password::sendResetLink(['email' => $user->email]);

        if ($status !== Password::RESET_LINK_SENT) {
            /*
             * The account exists either way: refusing to make it would leave
             * the admin retrying an invitation that fails on `unique` instead.
             * Saying what to do next matters more than why the send failed,
             * which is in the log.
             */
            return back()->with(
                'error',
                "{$user->name}'s account was created, but the invitation could not be emailed. "
                .'They can set a password from “Forgotten your password?” on the sign-in page.',
            );
        }

        return back()->with('status', "Invitation sent to {$user->email}.");
    }
}
