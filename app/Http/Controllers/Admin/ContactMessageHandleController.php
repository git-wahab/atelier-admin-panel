<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Marks a message dealt with, recording who did it and when.
 *
 * There is no way back: "handled" is a note in the audit trail that a person
 * took it on, and unhandling it would erase that rather than correct it. A
 * message that needs more work is still in the thread it was answered in.
 */
class ContactMessageHandleController extends Controller
{
    public function __invoke(Request $request, ContactMessage $message): RedirectResponse
    {
        if ($message->isHandled()) {
            return back()->with('status', 'That message was already marked handled.');
        }

        $message->markHandled($request->user());

        return back()->with('status', 'Marked handled.');
    }
}
