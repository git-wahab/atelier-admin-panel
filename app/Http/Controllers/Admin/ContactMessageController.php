<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ContactMessageStatus;
use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use App\Support\MessageIndexQuery;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * The contact inbox. Reading and marking handled are all it does: there is no
 * edit, because a message is a record of what somebody sent and staff do not
 * get to change it.
 */
class ContactMessageController extends Controller
{
    /** The panel's usual page size; only the catalogue departs from it. */
    private const PER_PAGE = 25;

    public function index(Request $request): View
    {
        $query = new MessageIndexQuery($request);

        return view('admin.messages.index', [
            'messages' => $query->results(self::PER_PAGE),
            'filters' => $query->filters(),
            'isDefaultView' => $query->isDefaultView(),

            'statuses' => collect(ContactMessageStatus::cases())
                ->mapWithKeys(fn (ContactMessageStatus $status) => [$status->value => $status->label()])
                ->prepend('Every message', MessageIndexQuery::ANY_STATUS)
                ->all(),
        ]);
    }

    /**
     * The other messages from the same address are capped for the reason the
     * order screen caps them: it is the only correspondence history there is,
     * and a prolific writer should not push the message itself off the screen.
     */
    public function show(ContactMessage $message): View
    {
        $message->load('handler');

        return view('admin.messages.show', [
            'message' => $message,
            'others' => ContactMessage::query()
                ->where('email', $message->email)
                ->whereKeyNot($message->getKey())
                ->latest('created_at')
                ->limit(10)
                ->get(),
        ]);
    }
}
