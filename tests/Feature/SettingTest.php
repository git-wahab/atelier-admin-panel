<?php

use App\Enums\SettingCast;
use App\Models\Setting;

it('casts a stored string back to its declared type', function () {
    Setting::put('shipping_flat_minor', 1250, SettingCast::Integer);
    Setting::put('brand_name', 'Atelier', SettingCast::String);
    Setting::put('maintenance', true, SettingCast::Boolean);
    Setting::put('default_sizes', ['XS', 'S'], SettingCast::Json);

    expect(Setting::value('shipping_flat_minor'))->toBe(1250)
        ->and(Setting::value('brand_name'))->toBe('Atelier')
        ->and(Setting::value('maintenance'))->toBeTrue()
        ->and(Setting::value('default_sizes'))->toBe(['XS', 'S']);
});

it('round-trips a false boolean rather than losing it to null', function () {
    Setting::put('maintenance', false, SettingCast::Boolean);

    expect(Setting::query()->whereKey('maintenance')->sole()->castValue())->toBeFalse();
});

it('returns the default for a key that does not exist', function () {
    expect(Setting::value('not_a_key', 'fallback'))->toBe('fallback')
        ->and(Setting::value('not_a_key'))->toBeNull();
});

it('keeps a key in its original group when the value changes', function () {
    Setting::put('note_care', 'Wash cold', SettingCast::String, 'notes');
    Setting::put('note_care', 'Wash cold, inside out');

    $setting = Setting::query()->whereKey('note_care')->sole();

    expect($setting->group)->toBe('notes')
        ->and($setting->castValue())->toBe('Wash cold, inside out');
});

it('reads a whole group at once', function () {
    Setting::put('contact_email', 'hello@example.com', SettingCast::String, 'contact');
    Setting::put('contact_hours', 'Mon-Fri', SettingCast::String, 'contact');
    Setting::put('tax_rate_bp', 850, SettingCast::Integer, 'commerce');

    expect(Setting::valuesInGroup('contact'))->toBe([
        'contact_email' => 'hello@example.com',
        'contact_hours' => 'Mon-Fri',
    ])->and(Setting::valuesInGroup('commerce'))->toBe(['tax_rate_bp' => 850]);
});

it('needs no migration to add a key', function () {
    Setting::put('a_brand_new_key', 'value', SettingCast::String, 'commerce');

    expect(Setting::value('a_brand_new_key'))->toBe('value');
});
