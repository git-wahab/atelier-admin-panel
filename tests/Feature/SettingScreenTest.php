<?php

use App\Enums\SettingCast;
use App\Models\Setting;
use App\Models\User;
use App\Support\Money;
use Database\Seeders\SettingsSeeder;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    $this->seed(SettingsSeeder::class);
});

/**
 * Every editable key, with the given ones changed: the screen posts the whole
 * form, so a test that posts one field is testing something the panel never does.
 *
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function settingFields(array $changes = []): array
{
    $current = Setting::adminEditable()->get()->mapWithKeys(fn (Setting $setting) => [
        $setting->key => $setting->cast === SettingCast::Json
            ? implode("\n", (array) $setting->castValue())
            : $setting->castValue(),
    ])->all();

    return ['settings' => array_merge($current, $changes)];
}

it('groups the settings the way the table does', function () {
    $groups = $this->get(route('admin.settings.index'))
        ->assertOk()
        ->viewData('groups');

    expect($groups->keys()->all())->toBe(['commerce', 'notes', 'contact']);
});

it('shows every editable key beside its field', function () {
    $content = $this->get(route('admin.settings.index'))->assertOk()->getContent();

    foreach (Setting::adminEditable()->pluck('key') as $key) {
        expect($content)->toContain('>'.$key.'</p>');
        expect($content)->toContain('name="settings['.$key.']"');
    }
});

/*
 * An `x-model` outside an `x-data` is an undefined reference, and Alpine
 * throws on every one of them. Only the two fields with a scope may carry the
 * binding — which they did not, the first time this screen rendered.
 */
it('binds only the fields that have a scope to bind to', function () {
    $content = $this->get(route('admin.settings.index'))->assertOk()->getContent();

    expect(substr_count($content, 'x-model="amount"'))
        ->toBe(substr_count($content, 'x-data="{ amount:'))
        ->toBe(2);
});

it('writes a string through', function () {
    $this->put(route('admin.settings.update'), settingFields(['note_fit' => 'Runs small.']))
        ->assertSessionHasNoErrors();

    expect(Setting::value('note_fit'))->toBe('Runs small.');
});

it('keeps an integer an integer', function () {
    $this->put(route('admin.settings.update'), settingFields(['tax_rate_bp' => '850']))
        ->assertSessionHasNoErrors();

    expect(Setting::value('tax_rate_bp'))->toBe(850);
});

it('refuses an integer setting that is not a number', function () {
    $this->put(route('admin.settings.update'), settingFields(['tax_rate_bp' => 'eight point five']))
        ->assertSessionHasErrors('settings.tax_rate_bp');

    expect(Setting::value('tax_rate_bp'))->toBe(0);
});

it('reads a list setting back from one entry a line', function () {
    $this->put(route('admin.settings.update'), settingFields([
        'default_sizes' => "S\nM\nL\n",
    ]))->assertSessionHasNoErrors();

    expect(Setting::value('default_sizes'))->toBe(['S', 'M', 'L']);
});

it('refuses a line too long to be one entry', function () {
    $this->put(route('admin.settings.update'), settingFields([
        'default_sizes' => "S\nthis is a sentence, not a size, and it is much too long\n",
    ]))->assertSessionHasErrors('settings.default_sizes');
});

/*
 * A setting is made by a seeder beside the code that reads it. A key posted
 * here that the table does not hold is somebody probing, not a new setting.
 */
it('ignores a key the table does not hold', function () {
    $this->put(route('admin.settings.update'), settingFields(['invented_key' => 'anything']))
        ->assertSessionHasNoErrors();

    expect(Setting::query()->find('invented_key'))->toBeNull();
});

it('says what a save does and does not change', function () {
    $this->put(route('admin.settings.update'), settingFields())
        ->assertSessionHas(
            'status',
            'Settings saved. New orders use them from now; placed orders are unchanged.',
        );
});

/*
 * The symbol is memoised for the request, and this request may have replaced
 * it. Without clearing it the screen would re-render quoting the old one.
 */
it('stops quoting the currency symbol it has just replaced', function () {
    $this->put(route('admin.settings.update'), settingFields(['currency_symbol' => '£']))
        ->assertSessionHasNoErrors();

    expect(Money::symbol())->toBe('£');
});

it('renders the prose settings as something you can write in', function () {
    $content = $this->get(route('admin.settings.index'))->assertOk()->getContent();

    expect($content)->toMatch('/<textarea[^>]*name="settings\[note_fit\]"/')
        ->and($content)->toMatch('/<input[^>]*name="settings\[contact_email\]"/');
});

it('keeps a signed-out visitor off the screen', function () {
    auth()->logout();

    $this->get(route('admin.settings.index'))->assertRedirect(route('login'));
});

/*
 * Alpine writes its own value into an `x-model` field when it initialises, so
 * a scope seeded from the database replaces what was typed the moment a save
 * comes back with errors — and the reading underneath then agrees with the
 * reverted figure rather than with the error message being read. Calibrated by
 * seeding the scope from castValue() again, which fails this.
 */
it('keeps the typed figure in the live scope when the save fails', function () {
    Setting::put('tax_rate_bp', 850);

    /* A different field is what fails, so the typed tax rate survives as old
       input while the stored one is still 850. */
    $html = $this->from(route('admin.settings.index'))
        ->followingRedirects()
        ->put(route('admin.settings.update'), settingFields([
            'tax_rate_bp' => '9999',
            'low_stock_threshold' => 'not a number',
        ]))
        ->assertOk()
        ->getContent();

    expect(Setting::value('tax_rate_bp'))->toBe(850);

    expect($html)->toContain('{ amount: \'9999\' }')
        ->and($html)->not->toContain('{ amount: \'850\' }');
});

it('names a field by its label when it reports an error', function () {
    $this->from(route('admin.settings.index'))
        ->put(route('admin.settings.update'), settingFields(['tax_rate_bp' => 'nonsense']))
        ->assertSessionHasErrors(['settings.tax_rate_bp' => 'The tax rate field must be an integer.']);
});

it('calls a key by a name somebody would write', function () {
    $this->get(route('admin.settings.index'))
        ->assertSee('Shipping, flat rate')
        ->assertDontSee('name="settings[payment_instructions]"', escape: false)
        ->assertDontSee('Shipping flat minor')
        ->assertDontSee('Tax rate bp');
});
