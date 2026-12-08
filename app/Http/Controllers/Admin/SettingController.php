<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SettingRequest;
use App\Models\Setting;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/**
 * Every setting on one screen, grouped as the table groups them.
 *
 * The keys are shown beside the fields on purpose: somebody reading the
 * storefront's code finds `Setting::value('note_fit')` and needs to know which
 * box on this screen produced it.
 */
class SettingController extends Controller
{
    /**
     * The order the groups read in, and what each is for. A group the table
     * holds but this list does not still renders, after these: a new setting
     * is not supposed to need a change here to be editable.
     *
     * @var array<string, string>
     */
    private const GROUPS = [
        'commerce' => 'What the shop charges and how it describes itself.',
        'notes' => 'The standing copy the storefront repeats on every product.',
        'contact' => 'How customers reach you, as shown on the contact page.',
    ];

    public function index(): View
    {
        $settings = Setting::adminEditable()->orderBy('key')->get()->groupBy('group');

        $ordered = collect(self::GROUPS)
            ->keys()
            ->filter(fn (string $group) => $settings->has($group))
            ->concat($settings->keys()->diff(array_keys(self::GROUPS)))
            ->values();

        return view('admin.settings.index', [
            'groups' => $ordered->mapWithKeys(fn (string $group) => [
                $group => [
                    'description' => self::GROUPS[$group] ?? null,
                    'settings' => $settings[$group],
                ],
            ]),
        ]);
    }

    public function update(SettingRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            foreach ($request->values() as $key => $value) {
                Setting::put($key, $value);
            }
        });

        /*
         * The currency symbol is memoised for the request, and this request
         * may have just changed it. Clearing it keeps the flash message and
         * the re-rendered screen from quoting the symbol that was replaced.
         */
        Money::forget();

        return back()->with('status', 'Settings saved. New orders use them from now; placed orders are unchanged.');
    }
}
