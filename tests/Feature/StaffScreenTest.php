<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    $this->admin = User::factory()->create(['name' => 'Ada Admin']);
    $this->actingAs($this->admin);
});

it('lists every account with when it last signed in', function () {
    User::factory()->create([
        'name' => 'Grace Hopper',
        'email' => 'grace@example.com',
        'last_signed_in_at' => now()->subDay()->setTime(9, 30),
    ]);

    User::factory()->inactive()->create(['name' => 'Left Already']);

    $this->get(route('admin.staff.index'))
        ->assertOk()
        ->assertSee('Grace Hopper')
        ->assertSee('grace@example.com')
        ->assertSee(now()->subDay()->setTime(9, 30)->format('j M Y, H:i'))
        ->assertSee('Left Already')
        ->assertSee('Deactivated');
});

/*
 * An invitation nobody took up looks exactly like this, which is the one thing
 * this column is read for.
 */
it('says never for somebody who has not signed in yet', function () {
    User::factory()->create(['name' => 'Not Yet', 'last_signed_in_at' => null]);

    $this->get(route('admin.staff.index'))->assertSee('Never');
});

it('invites somebody by emailing them a link to set a password', function () {
    Notification::fake();

    $this->post(route('admin.staff.store'), [
        'name' => 'Grace Hopper',
        'email' => 'grace@example.com',
    ])->assertSessionHasNoErrors();

    $invited = User::query()->where('email', 'grace@example.com')->sole();

    expect($invited->name)->toBe('Grace Hopper')
        ->and($invited->isActive())->toBeTrue()
        ->and($invited->last_signed_in_at)->toBeNull();

    Notification::assertSentTo($invited, ResetPassword::class);
});

/*
 * There is no password field on the invitation, so one posted anyway must not
 * become the account's password: an admin who sets a colleague's first
 * password knows it, and usually mailed it to them in plain text.
 */
it('ignores a password posted with an invitation', function () {
    Notification::fake();

    $this->post(route('admin.staff.store'), [
        'name' => 'Grace Hopper',
        'email' => 'grace@example.com',
        'password' => 'correct-horse-battery',
    ])->assertSessionHasNoErrors();

    $invited = User::query()->where('email', 'grace@example.com')->sole();

    expect(Hash::check('correct-horse-battery', $invited->password))->toBeFalse();
});

/*
 * The two halves of one closure. An invitation and a reset are the same email
 * because they are the same link, and only the words differ: Laravel's default
 * tells a newcomer a reset was requested for an account they have not heard of.
 */
it('words the first email as an invitation, and its link works', function () {
    Notification::fake();

    $this->post(route('admin.staff.store'), [
        'name' => 'Grace Hopper',
        'email' => 'grace@example.com',
    ])->assertSessionHasNoErrors();

    $invited = User::query()->where('email', 'grace@example.com')->sole();

    $mail = null;

    Notification::assertSentTo(
        $invited,
        ResetPassword::class,
        function (ResetPassword $notification) use ($invited, &$mail) {
            $mail = $notification->toMail($invited);

            return true;
        },
    );

    expect($mail->actionText)->toBe('Set your password')
        ->and(implode(' ', $mail->introLines))->not->toContain('reset');

    // Followed, not merely inspected: a link nobody can open is not an
    // invitation, and the wording is the only thing being changed here. The
    // invited person is signed out, which is how they arrive.
    auth()->logout();

    $this->get($mail->actionUrl)->assertOk()->assertSee('grace@example.com');
});

it('words a later one as the reset it is', function () {
    Notification::fake();

    $returning = User::factory()->create(['last_signed_in_at' => now()->subWeek()]);

    $returning->sendPasswordResetNotification('a-token');

    Notification::assertSentTo($returning, ResetPassword::class, function (ResetPassword $notification) use ($returning) {
        expect($notification->toMail($returning)->actionText)->toBe('Choose a new password');

        return true;
    });
});

/*
 * Sign-in matches the address exactly, so an account stored with a capital in
 * it could never be signed in to by typing it the way everybody types it.
 */
it('lower-cases the address it is invited with', function () {
    Notification::fake();

    $this->post(route('admin.staff.store'), [
        'name' => 'Grace Hopper',
        'email' => '  Grace@Example.COM ',
    ])->assertSessionHasNoErrors();

    expect(User::query()->where('email', 'grace@example.com')->exists())->toBeTrue();
});

it('refuses an address somebody already has', function () {
    User::factory()->create(['email' => 'grace@example.com']);

    $this->post(route('admin.staff.store'), [
        'name' => 'Grace Hopper',
        'email' => 'GRACE@example.com',
    ])->assertSessionHasErrors('email');

    expect(User::query()->where('email', 'grace@example.com')->count())->toBe(1);
});

it('deactivates an account without deleting it', function () {
    $leaver = User::factory()->create(['name' => 'Left Already']);

    $this->post(route('admin.staff.deactivate', $leaver))
        ->assertSessionHas('status');

    expect($leaver->fresh()->isActive())->toBeFalse()
        ->and(User::query()->whereKey($leaver->getKey())->exists())->toBeTrue();
});

it('reactivates an account', function () {
    $returner = User::factory()->inactive()->create();

    $this->post(route('admin.staff.reactivate', $returner))
        ->assertSessionHas('status');

    expect($returner->fresh()->isActive())->toBeTrue();
});

/*
 * The two refusals. Either would sign somebody out of a panel they could not
 * get back into — the second one, everybody.
 */
it('refuses to deactivate the account doing the asking', function () {
    User::factory()->create();

    $this->post(route('admin.staff.deactivate', $this->admin))
        ->assertSessionHas('error');

    expect($this->admin->fresh()->isActive())->toBeTrue();
});

/*
 * Deactivating ends the session already open, not merely the next sign-in.
 * Without this the person who clicked Deactivate was told access went straight
 * away while the departing staff member kept the panel for another two hours.
 */
it('signs out a session whose account has been deactivated', function () {
    $leaver = User::factory()->create();

    $this->actingAs($leaver);
    $this->get(route('admin.staff.index'))->assertOk();

    $leaver->update(['is_active' => false]);

    $this->get(route('admin.staff.index'))->assertRedirect(route('login'));
    expect(auth()->check())->toBeFalse();

    // Said plainly: whoever got this far holds a session proving the account is
    // theirs, so there is nothing a silent bounce would be protecting.
    $this->get(route('login'))->assertSee('Your account has been deactivated');
});

/*
 * The invariant the two refusals add up to: every deactivation is done by
 * somebody else, who is active and stays active, so an account that can sign
 * in always remains. There is no count to keep and nothing to get out of step.
 */
it('always leaves somebody able to sign in', function () {
    $other = User::factory()->create();

    $this->post(route('admin.staff.deactivate', $other))->assertSessionHas('status');

    // Only the last active account's owner could ask to deactivate it, and
    // that is the one request this screen refuses.
    $this->post(route('admin.staff.deactivate', $this->admin))->assertSessionHas('error');

    expect(User::query()->active()->count())->toBe(1);
});

/*
 * The screen and the endpoint run the same rule, so a button that is offered
 * is a post that is accepted. Calibrated by removing the `$blocker` check from
 * the row, which fails this.
 */
it('offers a deactivate button for exactly the accounts the endpoint accepts', function () {
    $other = User::factory()->create(['name' => 'Grace Hopper']);

    $html = $this->get(route('admin.staff.index'))->getContent();

    expect($html)->toContain(route('admin.staff.deactivate', $other))
        ->and($html)->not->toContain(route('admin.staff.deactivate', $this->admin));
});

it('has no way to delete a staff account', function () {
    expect(Route::has('admin.staff.destroy'))->toBeFalse();

    $leaver = User::factory()->create();

    $this->delete(route('admin.staff.deactivate', $leaver))->assertMethodNotAllowed();
});

it('links the panel nav at the staff screen', function () {
    $this->get(route('admin.dashboard'))
        ->assertSee(route('admin.staff.index'))
        ->assertSee('Staff');
});
