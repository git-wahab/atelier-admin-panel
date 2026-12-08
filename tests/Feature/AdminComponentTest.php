<?php

use App\Enums\OrderStatus;
use App\Models\Collection;
use App\Models\Product;
use App\Models\User;
use Illuminate\Support\Facades\Blade;

/**
 * Pulls out the opening tag of the first element of the given name, so an
 * assertion can be made about that tag alone rather than about the whole
 * rendered string, where a match proves nothing about where the attribute
 * landed.
 */
function openingTag(string $html, string $element): string
{
    expect($html)->toContain('<'.$element);

    $start = strpos($html, '<'.$element);

    return substr($html, $start, strpos($html, '>', $start) - $start + 1);
}

it('puts a caller attribute on the control, not on the wrapper', function () {
    $html = (string) $this->blade(
        '<x-admin.field name="code" label="Authentication code" autocomplete="one-time-code" />',
    );

    expect(openingTag($html, 'input'))->toContain('autocomplete="one-time-code"');
    expect(openingTag($html, 'div'))->not->toContain('autocomplete');
});

it('ties a label to its control', function () {
    $html = (string) $this->blade('<x-admin.field name="email" label="Email address" />');

    expect($html)->toContain('for="email"');
    expect(openingTag($html, 'input'))->toContain('id="email"');
});

it('marks an invalid control and points it at the error', function () {
    $html = (string) $this->withViewErrors(['email' => 'That address is not right.'])
        ->blade('<x-admin.field name="email" label="Email address" />');

    $input = openingTag($html, 'input');

    expect($input)->toContain('aria-invalid="true"');
    expect($input)->toContain('aria-describedby="email_error"');
    expect($html)->toContain('id="email_error"');
    expect($html)->toContain('That address is not right.');
});

/**
 * Both border classes on one element would leave the winner to whichever
 * Tailwind wrote later, so an invalid field could show no error border.
 */
it('gives an invalid control one border class, not two', function () {
    $input = openingTag(
        (string) $this->withViewErrors(['email' => 'Required.'])
            ->blade('<x-admin.field name="email" label="Email address" />'),
        'input',
    );

    expect($input)->toContain('border-admin-danger');
    expect($input)->not->toContain('border-admin-border');
});

it('never echoes a password back into the markup', function () {
    $this->withSession(['_old_input' => ['password' => 'the-real-password']]);

    $html = (string) $this->blade('<x-admin.field name="password" label="Password" type="password" />');

    expect($html)->not->toContain('the-real-password');
    expect(openingTag($html, 'input'))->toContain('value=""');
});

it('sends a false value for a checkbox nobody ticked', function () {
    $html = (string) $this->blade('<x-admin.field name="is_active" label="Active" type="checkbox" />');

    expect($html)->toContain('type="hidden"');
    expect($html)->toContain('value="0"');
    expect($html)->toContain('value="1"');
    expect($html)->not->toContain('checked');
});

it('ticks a checkbox whose value is true', function () {
    $html = (string) $this->blade(
        '<x-admin.field name="is_active" label="Active" type="checkbox" :value="true" />',
    );

    expect($html)->toContain('checked');
});

it('merges a caller class onto the table wrapper, outside the border', function () {
    $html = (string) $this->blade('<x-admin.table class="mt-3"><tr><td>a</td></tr></x-admin.table>');

    $wrapper = openingTag($html, 'div');

    expect($wrapper)->toContain('mt-3');
    expect($wrapper)->toContain('border-admin-border');
    expect(openingTag($html, 'table'))->not->toContain('mt-3');
});

it('gives the empty state its own edge, and lets a caller drop it', function () {
    $boxed = (string) $this->blade('<x-admin.empty-state message="Nothing yet." />');
    expect(openingTag($boxed, 'div'))->toContain('border-admin-border');

    $bare = (string) $this->blade('<x-admin.empty-state :boxed="false" message="Nothing yet." />');
    expect($bare)->not->toContain('<div');
    expect($bare)->toContain('Nothing yet.');
});

it('formats minor units once, at the boundary', function () {
    $html = (string) $this->blade('<x-admin.money :minor="123456" />');

    expect($html)->toContain('1,234.56');
    expect($html)->not->toContain('123456');
});

it('takes a status tone and its wording from the enum', function () {
    $html = (string) $this->blade(
        '<x-admin.badge :variant="$variant">{{ $label }}</x-admin.badge>',
        [
            'variant' => OrderStatus::AwaitingConfirmation->badgeVariant(),
            'label' => OrderStatus::AwaitingConfirmation->label(),
        ],
    );

    expect($html)->toContain('Awaiting Confirmation');
    expect($html)->toContain('text-status-awaiting');
});

it('falls back to the neutral tone rather than rendering no colour', function () {
    $html = (string) $this->blade('<x-admin.badge variant="not-a-tone">x</x-admin.badge>');

    expect($html)->toContain('text-admin-muted');
});

it('reports a flash message once, with a role a reader announces', function () {
    $html = (string) $this->withSession(['status' => 'Saved.'])
        ->blade('<x-admin.flash />');

    expect($html)->toContain('role="status"');
    expect($html)->toContain('Saved.');
    expect($html)->toContain('text-admin-success');
});

/*
 * A select and a textarea used to be reachable only through the slot, which
 * applied none of the label, error or aria wiring. Both are now kinds of their
 * own, so neither can be rendered unwired by accident.
 */
it('wires a select to its label and its error', function () {
    $html = (string) $this->withViewErrors(['size' => 'Pick one.'])->blade(
        '<x-admin.field name="size" label="Size" type="select" :options="$options" placeholder="Choose" />',
        ['options' => ['S' => 'Small', 'M' => 'Medium']],
    );

    $select = openingTag($html, 'select');

    expect($select)->toContain('id="size"');
    expect($select)->toContain('aria-invalid="true"');
    expect($select)->toContain('aria-describedby="size_error"');
    expect($select)->toContain('border-admin-danger');
    expect($html)->toContain('for="size"');
    expect($html)->toContain('<option value="">Choose</option>');
    expect($html)->toContain('Medium');
});

it('marks the selected option of a select', function () {
    $html = (string) $this->blade(
        '<x-admin.field name="size" label="Size" type="select" value="M" :options="$options" />',
        ['options' => ['S' => 'Small', 'M' => 'Medium']],
    );

    expect($html)->toMatch('/<option value="M"\s+selected/');
    expect($html)->not->toMatch('/<option value="S"\s+selected/');
});

it('wires a textarea and puts its value between the tags, not in an attribute', function () {
    $html = (string) $this->blade(
        '<x-admin.field name="note" label="Note" type="textarea" value="Leave at the door." rows="6" />',
    );

    $textarea = openingTag($html, 'textarea');

    expect($textarea)->toContain('id="note"');
    expect($textarea)->toContain('rows="6"');
    expect($textarea)->not->toContain('Leave at the door.');
    expect($html)->toContain('>Leave at the door.</textarea>');
});

it('keeps the checkbox on the 4px base, with no pixel nudge', function () {
    $html = (string) $this->blade('<x-admin.field name="is_active" label="Active" type="checkbox" />');

    expect($html)->not->toContain('mt-0.5');
    expect($html)->toContain('items-center');
});

it('draws one panel edge, which the table and the empty state share', function () {
    $card = openingTag((string) $this->blade('<x-admin.card>x</x-admin.card>'), 'div');
    $table = openingTag((string) $this->blade('<x-admin.table><tr><td>a</td></tr></x-admin.table>'), 'div');
    $empty = openingTag((string) $this->blade('<x-admin.empty-state />'), 'div');

    foreach ([$card, $table, $empty] as $edge) {
        expect($edge)->toContain('rounded-lg');
        expect($edge)->toContain('border-admin-border');
        expect($edge)->toContain('bg-admin-panel');
    }
});

/*
 * Padding is a prop, not a class a caller merges, so a card can never carry two
 * padding utilities at once and leave the winner to the stylesheet's ordering.
 */
it('gives a card exactly one padding', function () {
    expect(openingTag((string) $this->blade('<x-admin.card>x</x-admin.card>'), 'div'))
        ->toContain('p-4');

    $large = openingTag((string) $this->blade('<x-admin.card padding="lg">x</x-admin.card>'), 'div');
    expect($large)->toContain('p-6');
    expect($large)->not->toContain('p-4');

    $none = openingTag((string) $this->blade('<x-admin.card padding="none">x</x-admin.card>'), 'div');
    expect($none)->not->toContain('p-4');
    expect($none)->not->toContain('p-6');
});

it('makes a button a button, and a destination a link', function () {
    $action = (string) $this->blade('<x-admin.button>Save</x-admin.button>');
    expect($action)->toContain('<button');
    expect($action)->not->toContain('<a ');

    $destination = (string) $this->blade('<x-admin.button href="/admin/products">Products</x-admin.button>');
    expect($destination)->toContain('<a ');
    expect($destination)->toContain('href="/admin/products"');
    expect($destination)->not->toContain('<button');
});

it('pairs every button tone with a foreground, and gives each a focus ring', function () {
    foreach (['primary', 'danger', 'quiet', 'link'] as $variant) {
        $html = (string) $this->blade(
            '<x-admin.button :variant="$variant">Go</x-admin.button>',
            ['variant' => $variant],
        );

        expect($html)->toContain('focus-visible:ring-2');
        expect($html)->toContain('focus-visible:ring-admin-');
    }

    expect((string) $this->blade('<x-admin.button>Go</x-admin.button>'))
        ->toContain('bg-admin-action')
        ->toContain('text-admin-on-action');
});

it('falls back to the primary tone rather than rendering an unstyled button', function () {
    expect((string) $this->blade('<x-admin.button variant="not-a-tone">Go</x-admin.button>'))
        ->toContain('bg-admin-action');
});

it('keeps a caller event handler on the button', function () {
    $html = (string) $this->blade('<x-admin.button type="button" x-on:click="open = true">Open</x-admin.button>');

    expect(openingTag($html, 'button'))
        ->toContain('x-on:click="open = true"')
        ->toContain('type="button"');
});

it('makes a destructive confirmation a dialog, with the destructive act behind it', function () {
    $html = (string) $this->blade(
        '<x-admin.confirm action="/admin/products/1" title="Delete this product?" confirmLabel="Delete it" />',
    );

    expect($html)->toContain('role="dialog"');
    expect($html)->toContain('aria-modal="true"');
    expect($html)->toContain('Delete this product?');
    expect($html)->toContain('This cannot be undone.');

    // The dialog is labelled by its own heading, not by a guess.
    preg_match('/aria-labelledby="([^"]+)"/', $html, $labelledBy);
    expect($html)->toContain('id="'.$labelledBy[1].'"');

    // Escape closes it, so the keyboard is not trapped.
    expect($html)->toContain('keydown.escape.window');

    // The act itself is a POST carrying the method override and a token.
    expect($html)->toContain('method="POST"');
    expect($html)->toContain('name="_method" value="DELETE"');
    expect($html)->toContain('name="_token"');
});

it('starts a confirmation closed and hides it before Alpine runs', function () {
    $html = (string) $this->blade('<x-admin.confirm action="/admin/products/1" />');

    expect($html)->toContain('x-data="{ open: false }"');
    expect($html)->toContain('x-cloak');
});

/*
 * Every filter has to survive in the query string, or a filtered view is not a
 * URL anyone can send on. That means GET, and it means per_page stays out.
 */
it('puts filters in the query string by being a GET form', function () {
    $html = (string) $this->blade(
        '<x-admin.filters action="/admin/orders"><input name="status"></x-admin.filters>',
    );

    expect($html)->toContain('method="GET"');
    expect($html)->toContain('action="/admin/orders"');
    expect($html)->toContain('name="status"');
    expect($html)->not->toContain('per_page');

    // A GET form must not carry a CSRF token: it would land in the URL.
    expect($html)->not->toContain('name="_token"');
});

it('offers a way back to the unfiltered view only once something is filtered', function () {
    $unfiltered = (string) $this->blade('<x-admin.filters />');
    expect($unfiltered)->not->toContain('Clear');

    $this->get('/admin?status=paid');
    $filtered = (string) $this->blade('<x-admin.filters />');
    expect($filtered)->toContain('Clear');
});

/*
 * Submitting a form is something a caller asks for, never something inherited
 * by forgetting to say otherwise: a stray action button defaulting to submit
 * would post the form it happens to sit inside.
 */
it('does not submit a form unless the caller asked it to', function () {
    expect((string) $this->blade('<x-admin.button>Save</x-admin.button>'))
        ->toContain('type="button"');

    expect((string) $this->blade('<x-admin.button type="submit">Save</x-admin.button>'))
        ->toContain('type="submit"');
});

/*
 * A caller's classes are appended, not resolved against the component's own, so
 * passing a padding utility would put two on one element and leave the winner
 * to the stylesheet's ordering. No caller does it today; this is what notices
 * when one starts.
 */
it('has no caller passing padding or sizing as a class to a shared component', function () {
    $offenders = [];

    $views = array_merge(
        glob(resource_path('views/admin/*.blade.php')),
        glob(resource_path('views/admin/*/*.blade.php')),
        glob(resource_path('views/auth/*.blade.php')),
        glob(resource_path('views/components/admin/*.blade.php')),
    );

    // A guard that silently inspects nothing is worse than no guard.
    expect($views)->not->toBeEmpty();
    expect($views)->toContain(resource_path('views/admin/products/variant-row.blade.php'));

    /*
     * Per component, the utilities that would land beside one of its own. The
     * field adds width: its control is `w-full`, so a caller's `w-24` would
     * leave two widths on one element. A width belongs on a wrapper instead.
     */
    $conflicts = [
        'card' => 'p|px|py|pt|pb|pl|pr|text',
        'button' => 'p|px|py|pt|pb|pl|pr|text',
        'field' => 'p|px|py|pt|pb|pl|pr|text|w',
    ];

    /*
     * Width is listed for the field alone, deliberately: its control is
     * `w-full`, so a caller's `w-24` would be a second width on one element.
     * The card and the button write no width of their own, so a caller sizing
     * one — the confirm dialog's `w-full max-w-md` — is laying out its own
     * page rather than overriding anything. Add `w` here the day either
     * starts writing its own width.
     */

    foreach ($views as $path) {
        $contents = file_get_contents($path);

        foreach ($conflicts as $component => $utilities) {
            /*
             * Quoted values are consumed whole. `[^>]*` stopped at the first
             * `>` inside an attribute — a `fn () => …` in a bound attribute —
             * and left the rest of that tag uninspected.
             */
            preg_match_all(
                '/<x-admin\.'.$component.'\b(?:"[^"]*"|\'[^\']*\'|[^>"\'])*>/s',
                $contents,
                $matches,
            );

            foreach ($matches[0] as $tag) {
                if (preg_match('/\bclass="[^"]*\b('.$utilities.')-(?!admin|status)[a-z0-9]+/', $tag)) {
                    $offenders[] = basename($path).': '.preg_replace('/\s+/', ' ', $tag);
                }
            }
        }
    }

    expect($offenders)->toBe([]);
});

/*
 * A form inside a form is invalid HTML: the parser drops the inner opening tag
 * and keeps its children, so the inner form's hidden inputs end up in the
 * outer one. The confirm dialog renders its own form, and nested inside an
 * edit form its @method('DELETE') became the edit form's method — "Save
 * changes" deleted the record it was saving.
 */
it('has no form nested inside another, and no confirm dialog inside one', function () {
    $offenders = [];

    foreach (glob(resource_path('views/{admin,auth,components/admin}/{,*/}*.blade.php'), GLOB_BRACE) as $path) {
        $depth = 0;

        /*
         * One pass over the tags in the order they are written. Blade's
         * conditionals make a region regex unreliable; counting is not fooled
         * by them, and a component that opens no form of its own simply never
         * raises the depth.
         */
        preg_match_all('/<\/?form\b|<x-admin\.confirm\b/', file_get_contents($path), $matches, PREG_OFFSET_CAPTURE);

        foreach ($matches[0] as [$tag, $offset]) {
            $line = substr_count(file_get_contents($path), "\n", 0, $offset) + 1;

            if ($tag === '</form') {
                $depth--;

                continue;
            }

            if ($tag === '<x-admin.confirm') {
                if ($depth > 0) {
                    $offenders[] = basename($path).':'.$line.' — confirm dialog inside a form';
                }

                continue;
            }

            if ($depth > 0) {
                $offenders[] = basename($path).':'.$line.' — form inside a form';
            }

            $depth++;
        }
    }

    expect($offenders)->toBe([]);
});

/*
 * The edit screens post to update and nothing else. Pinned on the rendered
 * markup rather than the route, because the fault this catches is invisible
 * to a test that posts directly.
 */
it('renders an edit form that saves rather than deletes', function () {
    $this->actingAs(User::factory()->create());

    $cases = [
        route('admin.collections.edit', Collection::factory()->create()) => 'collections',
        route('admin.products.edit', Product::factory()->create()) => 'products',
    ];

    foreach ($cases as $url => $module) {
        $html = $this->get($url)->assertOk()->getContent();

        preg_match('/<form[^>]*id="'.rtrim($module, 's').'_form"[^>]*>(.*?)<\/form>/s', $html, $form);

        expect($form)->not->toBeEmpty("the {$module} edit form is missing");
        expect($form[1])
            ->toContain('name="_method" value="PUT"')
            ->not->toContain('value="DELETE"');
    }
});

/*
 * The five order tones mean a particular status. A screen that writes one by
 * hand for something that is not an order — a published collection, a featured
 * product — gives that colour a second meaning on a panel that shows both, and
 * nothing in the rendered page says so. The enum is the only way in.
 */
it('keeps the order status tones out of every other screen', function () {
    $offenders = [];

    /*
     * The enums as well as the views. A screen reaching an order tone through
     * `SomeEnum::badgeVariant()` renders exactly the colour this forbids, and
     * a scan of the markup alone cannot see it — which is how the contact
     * states came to wear `awaiting` and `paid`.
     */
    foreach (glob(app_path('Enums/*.php')) as $path) {
        if (basename($path) === 'OrderStatus.php') {
            continue;
        }

        $lines = file($path);

        foreach ($lines as $number => $line) {
            if (preg_match("/=> '(awaiting|paid|shipped|cancelled|refunded)'/", $line, $found)) {
                $offenders[] = basename($path).':'.($number + 1).' — returns the '.$found[1].' tone';
            }
        }
    }

    foreach (glob(resource_path('views/{admin,auth,components/admin}/{,*/}*.blade.php'), GLOB_BRACE) as $path) {
        $lines = file($path);

        foreach ($lines as $number => $line) {
            if (preg_match('/variant="(awaiting|paid|shipped|cancelled|refunded)"/', $line, $found)) {
                $offenders[] = basename($path).':'.($number + 1).' — writes the '.$found[1].' tone by hand';
            }
        }
    }

    expect($offenders)->toBe([]);
});

/* Every tone the enum names has to exist, or a badge renders unpainted. */
it('paints every order status', function () {
    foreach (OrderStatus::cases() as $status) {
        $html = Blade::render(
            '<x-admin.badge :variant="$variant">x</x-admin.badge>',
            ['variant' => $status->badgeVariant()],
        );

        expect($html)->toContain('text-status-');
    }
});

/*
 * Tailwind 4's reset gives a button the arrow cursor, so a panel whose links
 * point and whose buttons do not is one line away at every moment. Checked on
 * what the shared component renders, and on the bare buttons a page writes
 * itself, which the component cannot cover.
 */
it('gives every button the pointing cursor', function () {
    foreach (['primary', 'danger', 'quiet', 'link', 'link-danger'] as $variant) {
        $html = Blade::render('<x-admin.button :variant="$v">x</x-admin.button>', ['v' => $variant]);

        expect(openingTag($html, 'button'))->toContain('cursor-pointer');
    }

    $offenders = [];

    foreach (glob(resource_path('views/{admin,auth}/{,*/}*.blade.php'), GLOB_BRACE) as $path) {
        $content = file_get_contents($path);

        preg_match_all('/<button\b[^>]*>/s', $content, $matches, PREG_OFFSET_CAPTURE);

        foreach ($matches[0] as [$tag, $offset]) {
            if (! str_contains($tag, 'cursor-')) {
                $offenders[] = basename($path).':'.(substr_count($content, "\n", 0, $offset) + 1);
            }
        }
    }

    expect($offenders)->toBe([]);
});

/*
 * A component defined after `Alpine.start()` is already too late: Alpine walks
 * the page on start, and every x-data naming that function reads as an
 * undefined reference. The page still renders, the suite still passes, and
 * nothing on the screen works — which is how the FAQ screen shipped for about
 * a minute.
 */
it('defines every Alpine component before Alpine starts', function () {
    $script = file_get_contents(resource_path('js/app.js'));
    $start = strpos($script, 'Alpine.start()');

    expect($start)->not->toBeFalse('app.js no longer starts Alpine');

    preg_match_all('/^window\.(\w+) = /m', $script, $matches, PREG_OFFSET_CAPTURE);

    $late = [];

    foreach ($matches[1] as $index => [$name, $_]) {
        if ($name === 'Alpine') {
            continue;
        }

        if ($matches[0][$index][1] > $start) {
            $late[] = $name;
        }
    }

    expect($late)->toBe([]);
});

/*
 * `App\Support\Money` owns the division by 100 and the currency symbol. A
 * second formatter is easy to write and invisible once it sits in a model
 * rather than a view: the discounts index printed its own for weeks, and the
 * page looked clean because the breach was one method away.
 *
 * The exception is the live reading of a figure still being typed, which
 * cannot ask the server; those are in JavaScript and named here.
 */
it('formats money in one place', function () {
    $offenders = [];

    $files = array_merge(
        glob(app_path('{,*/,*/*/,*/*/*/}*.php'), GLOB_BRACE),
        glob(resource_path('views/{,*/,*/*/}*.blade.php'), GLOB_BRACE),
    );

    foreach ($files as $path) {
        if (str_ends_with($path, 'Support/Money.php')) {
            continue;
        }

        foreach (file($path) as $number => $line) {
            if (str_contains($line, 'number_format')) {
                $offenders[] = basename($path).':'.($number + 1);
            }
        }
    }

    expect($offenders)->toBe([]);
});

/*
 * The theme names a webfont, Vite resolves and self-hosts it, and nothing asks
 * for it unless the layout renders the @font-face rules. Without this the
 * build emits the files, no page ever requests one, and every screen quietly
 * falls back to ui-sans-serif — which looks like a choice rather than a bug.
 */
it('loads the font the theme names', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('@font-face', escape: false)
        ->assertSee('Instrument Sans');
});
