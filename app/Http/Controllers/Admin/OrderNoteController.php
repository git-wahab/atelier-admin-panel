<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The staff note on an order: what support agreed, what the courier said, why
 * the address was changed. It is hidden from every public response, so it is
 * the one field on an order staff may write freely.
 *
 * The rule is written here rather than in a form request, as it is in the two
 * position controllers: one optional field that is no part of the order's own
 * form has nothing for a request class to hold but the line below.
 */
class OrderNoteController extends Controller
{
    public function __invoke(Request $request, Order $order): RedirectResponse
    {
        $validated = $request->validate(['admin_note' => ['nullable', 'string', 'max:2000']]);

        $note = trim((string) ($validated['admin_note'] ?? ''));

        $order->update(['admin_note' => $note === '' ? null : $note]);

        return back()->with('status', $note === '' ? 'Note cleared.' : 'Note saved.');
    }
}
