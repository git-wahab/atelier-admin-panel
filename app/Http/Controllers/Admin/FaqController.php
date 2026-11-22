<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\FaqRequest;
use App\Models\Faq;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/**
 * The FAQ list, read and written as one.
 *
 * One screen rather than an index and a form: there are a dozen entries, each
 * is two fields, and the order is editorial — the homepage shows the first
 * few. Sending somebody to a separate page to fix a typo in an answer would
 * hide the one thing this screen is for, which is the list as a whole.
 */
class FaqController extends Controller
{
    /** What the storefront's homepage shows, before the help page shows all. */
    public const ON_HOMEPAGE = 4;

    public function index(): View
    {
        return view('admin.faqs.index', [
            'entries' => Faq::query()->orderBy('position')->orderBy('id')->get(),
            'onHomepage' => self::ON_HOMEPAGE,
        ]);
    }

    public function update(FaqRequest $request): RedirectResponse
    {
        $removed = count($request->removedIds());

        DB::transaction(function () use ($request): void {
            if ($request->removedIds() !== []) {
                Faq::query()->whereKey($request->removedIds())->delete();
            }

            foreach ($request->rows() as $row) {
                if ($row['id'] === null) {
                    Faq::query()->create($row['attributes']);

                    continue;
                }

                Faq::query()->whereKey($row['id'])->update($row['attributes']);
            }
        });

        return back()->with('status', $this->report($removed));
    }

    private function report(int $removed): string
    {
        if ($removed === 0) {
            return 'Questions saved.';
        }

        return 'Questions saved. '
            .($removed === 1 ? 'One question removed.' : "{$removed} questions removed.");
    }
}
