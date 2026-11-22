<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;

it('shows the sign-in screen to a guest', function () {
    $this->get('/login')
        ->assertOk()
        ->assertSee('Sign in')
        ->assertSee('Staff access only.');
});

it('sends a guest asking for the panel to the sign-in screen', function () {
    $this->get('/admin')->assertRedirect('/login');
});

it('signs active staff in and lands them on the dashboard', function () {
    $user = User::factory()->create(['email' => 'staff@example.com']);

    $this->post('/login', [
        'email' => 'staff@example.com',
        'password' => 'password',
    ])->assertRedirect('/admin');

    expect(auth()->id())->toBe($user->id);
});

it('records the moment of signing in', function () {
    $user = User::factory()->create([
        'email' => 'staff@example.com',
        'last_signed_in_at' => null,
    ]);

    $this->post('/login', ['email' => 'staff@example.com', 'password' => 'password']);

    expect($user->refresh()->last_signed_in_at)->not->toBeNull();
});

it('refuses a deactivated account even with the right password', function () {
    User::factory()->inactive()->create(['email' => 'left@example.com']);

    $this->post('/login', [
        'email' => 'left@example.com',
        'password' => 'password',
    ])->assertSessionHasErrors('email');

    expect(auth()->check())->toBeFalse();
});

/**
 * A different message for a deactivated account than for a wrong password
 * would tell an outsider which addresses are staff addresses.
 */
it('says the same thing for a deactivated account as for a wrong password', function () {
    User::factory()->inactive()->create(['email' => 'left@example.com']);
    User::factory()->create(['email' => 'here@example.com']);

    $deactivated = $this->post('/login', [
        'email' => 'left@example.com',
        'password' => 'password',
    ])->assertSessionHasErrors('email');

    $this->flushSession();

    $wrongPassword = $this->post('/login', [
        'email' => 'here@example.com',
        'password' => 'not-the-password',
    ])->assertSessionHasErrors('email');

    expect($deactivated->getSession()->get('errors')->get('email'))
        ->toBe($wrongPassword->getSession()->get('errors')->get('email'));
});

it('has no registration route at all', function () {
    expect(Route::has('register'))->toBeFalse();

    $this->get('/register')->assertNotFound();
});

it('shows the password reset request screen', function () {
    $this->get('/forgot-password')
        ->assertOk()
        ->assertSee('Reset your password');
});

it('keeps a signed-in staff member out of the sign-in screen', function () {
    $this->actingAs(User::factory()->create())
        ->get('/login')
        ->assertRedirect('/admin');
});

it('signs a staff member out', function () {
    $this->actingAs(User::factory()->create())
        ->post('/logout')
        ->assertRedirect('/');

    expect(auth()->check())->toBeFalse();
});

it('shows the password confirmation screen to a signed-in staff member', function () {
    $this->actingAs(User::factory()->create())
        ->get('/user/confirm-password')
        ->assertOk()
        ->assertSee('Confirm your password');
});

it('offers both an authenticator code and a recovery code', function () {
    // The empty bag stands in for the one the session middleware shares during
    // a real request.
    $html = (string) $this->withViewErrors([])->blade('@include("auth.two-factor-challenge")');

    expect($html)->toContain('Authentication code');
    expect($html)->toContain('Recovery code');
    expect($html)->toContain('recovery: false');
});

/**
 * Neither code field is required, because either one is acceptable. That means
 * a server-side error can land on the pane Alpine is hiding, so the pane opens
 * on whichever field failed.
 */
it('opens the challenge on the recovery pane when that is the field that failed', function () {
    $html = (string) $this->withViewErrors(['recovery_code' => 'That code is not right.'])
        ->blade('@include("auth.two-factor-challenge")');

    expect($html)->toContain('recovery: true');
    expect($html)->toContain('That code is not right.');
});

/*
 * The checkbox field posts a hidden `remember=0` so an unticked box sends
 * something rather than nothing. Fortify reads it with `boolean()`, so a zero
 * is false — but a reader with `filled()` would see the hidden value and
 * remember every sign-in, so the two cases are pinned here.
 */
it('does not remember a sign-in where the box was left unticked', function () {
    User::factory()->create(['email' => 'staff@example.com', 'remember_token' => null]);

    $this->post('/login', [
        'email' => 'staff@example.com',
        'password' => 'password',
        'remember' => '0',
    ]);

    // Laravel leaves the column blank rather than null, so emptiness is the
    // honest assertion: no token was issued.
    expect(auth()->user()->getRememberToken())->toBeEmpty();
});

it('remembers a sign-in where the box was ticked', function () {
    User::factory()->create(['email' => 'staff@example.com', 'remember_token' => null]);

    $this->post('/login', [
        'email' => 'staff@example.com',
        'password' => 'password',
        'remember' => '1',
    ]);

    expect(auth()->user()->getRememberToken())->not->toBeEmpty();
});

/*
 * Blade does not compile directives inside a component's attribute value, so
 * an @js() or {{ }} written there reaches the browser as literal text and
 * Alpine fails to parse the expression. Nothing about the page looks wrong
 * until it is opened, which is why it is pinned here.
 */
it('leaves no uncompiled Blade directive in the markup it sends', function () {
    $html = (string) $this->withViewErrors([])->blade('@include("auth.two-factor-challenge")');

    expect($html)->not->toContain('@js(');
    expect($html)->not->toContain('$errors->');
    expect($html)->toContain('x-data="{ recovery: false }"');
});
