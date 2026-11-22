<?php

use App\Models\User;
use Illuminate\Support\Facades\Hash;

it('creates an active admin account', function () {
    $this->artisan('admin:create', [
        '--name' => 'Ada Lovelace',
        '--email' => 'ada@example.com',
        '--password' => 'correct-horse-battery',
    ])->assertSuccessful();

    $user = User::query()->sole();

    expect($user->name)->toBe('Ada Lovelace')
        ->and($user->email)->toBe('ada@example.com')
        ->and($user->isActive())->toBeTrue()
        ->and(Hash::check('correct-horse-battery', $user->password))->toBeTrue();
});

it('refuses an email that already has an account', function () {
    User::factory()->create(['email' => 'ada@example.com']);

    $this->artisan('admin:create', [
        '--name' => 'Imposter',
        '--email' => 'ada@example.com',
        '--password' => 'correct-horse-battery',
    ])->assertFailed();

    expect(User::count())->toBe(1);
});

it('refuses a password short enough to guess', function () {
    $this->artisan('admin:create', [
        '--name' => 'Ada Lovelace',
        '--email' => 'ada@example.com',
        '--password' => 'short',
    ])->assertFailed();

    expect(User::count())->toBe(0);
});

it('never hands a deactivated account to the active scope', function () {
    User::factory()->create(['is_active' => false]);

    expect(User::count())->toBe(1)
        ->and(User::active()->count())->toBe(0);
});
