<?php

use App\Enums\ContactMessageStatus;
use App\Models\ContactMessage;
use App\Models\User;

beforeEach(function () {
    $this->staff = User::factory()->create();
    $this->actingAs($this->staff);
});

it('opens on what nobody has answered yet', function () {
    $waiting = ContactMessage::factory()->create(['topic' => 'Where is my parcel']);
    $done = ContactMessage::factory()->handled()->create(['topic' => 'Already dealt with']);

    $this->get(route('admin.messages.index'))
        ->assertOk()
        ->assertSee($waiting->topic)
        ->assertDontSee($done->topic)
        ->assertSee('New messages — what nobody has answered yet.');
});

it('shows the rest when the filter is widened', function () {
    $done = ContactMessage::factory()->handled()->create(['topic' => 'Already dealt with']);

    $this->get(route('admin.messages.index', ['status' => 'all']))
        ->assertOk()
        ->assertSee($done->topic)
        ->assertDontSee('what nobody has answered yet');
});

it('falls back to the default rather than trusting an unknown status', function () {
    ContactMessage::factory()->create(['topic' => 'Where is my parcel']);
    ContactMessage::factory()->handled()->create(['topic' => 'Already dealt with']);

    $this->get(route('admin.messages.index', ['status' => 'nonsense']))
        ->assertOk()
        ->assertSee('Where is my parcel')
        ->assertDontSee('Already dealt with');
});

it('finds a writer by name, address or the order they quote', function () {
    $byName = ContactMessage::factory()->create(['name' => 'Abigail Abernathy']);
    $byEmail = ContactMessage::factory()->create(['email' => 'parker.wilfredo@example.org']);
    $byOrder = ContactMessage::factory()->create(['order_reference' => 'AT-AC8K4A']);
    $other = ContactMessage::factory()->create(['name' => 'Someone Else']);

    foreach (['Abigail' => $byName, 'wilfredo' => $byEmail, 'AC8K4A' => $byOrder] as $term => $expected) {
        $rows = $this->get(route('admin.messages.index', ['q' => $term, 'status' => 'all']))
            ->assertOk()
            ->viewData('messages');

        expect($rows->pluck('id')->all())->toBe([$expected->id], "searching for {$term}");
    }

    expect($other->id)->toBeInt();
});

it('marks a message handled against the person who did it', function () {
    $message = ContactMessage::factory()->create();

    $this->from(route('admin.messages.show', $message))
        ->post(route('admin.messages.handle', $message))
        ->assertRedirect(route('admin.messages.show', $message))
        ->assertSessionHas('status', 'Marked handled.');

    $message->refresh();

    expect($message->status)->toBe(ContactMessageStatus::Handled)
        ->and($message->handled_by)->toBe($this->staff->id)
        ->and($message->handled_at)->not->toBeNull();
});

/*
 * Two people reading the same inbox both press the button. The second press is
 * a message, not a silent rewrite of who dealt with it.
 */
it('keeps the first handler when a second person presses the button', function () {
    $first = User::factory()->create();
    $message = ContactMessage::factory()->handled($first)->create();
    $handledAt = $message->handled_at;

    $this->post(route('admin.messages.handle', $message))
        ->assertSessionHas('status', 'That message was already marked handled.');

    $message->refresh();

    expect($message->handled_by)->toBe($first->id)
        ->and($message->handled_at->toIso8601String())->toBe($handledAt->toIso8601String());
});

it('offers a reply that quotes what was written', function () {
    $message = ContactMessage::factory()->create([
        'email' => 'writer@example.org',
        'topic' => 'A question',
        'message' => "First line\nSecond line",
    ]);

    $link = $message->replyLink();

    expect($link)->toStartWith('mailto:writer%40example.org?')
        ->and(urldecode($link))->toContain('subject=Re: A question')
        ->and(urldecode($link))->toContain('> First line')
        ->and(urldecode($link))->toContain('> Second line');
});

it('reads a message without letting staff rewrite it', function () {
    $message = ContactMessage::factory()->create([
        'topic' => 'Where is my parcel',
        'message' => 'It has been three weeks.',
    ]);

    $content = $this->get(route('admin.messages.show', $message))
        ->assertOk()
        ->assertSee('Where is my parcel')
        ->assertSee('It has been three weeks.')
        ->getContent();

    /* No field posts the message back anywhere. */
    expect($content)->not->toContain('name="message"');
});

it('gathers the other messages from the same address', function () {
    $message = ContactMessage::factory()->create(['email' => 'writer@example.org']);
    $earlier = ContactMessage::factory()->create([
        'email' => 'writer@example.org',
        'topic' => 'An earlier question',
    ]);
    $stranger = ContactMessage::factory()->create(['topic' => 'Nothing to do with it']);

    $this->get(route('admin.messages.show', $message))
        ->assertOk()
        ->assertSee($earlier->topic)
        ->assertDontSee($stranger->topic);
});

it('says plainly when the inbox is empty', function () {
    $this->get(route('admin.messages.index'))
        ->assertOk()
        ->assertSee('Nothing new.');
});

it('keeps a signed-out visitor out of the inbox', function () {
    auth()->logout();

    $this->get(route('admin.messages.index'))->assertRedirect(route('login'));
});

/* A newline between the time and the full stop reads as a stray gap. */
it('closes the handled line without a gap before the full stop', function () {
    $message = ContactMessage::factory()->handled($this->staff)->create();

    $this->get(route('admin.messages.show', $message))
        ->assertOk()
        ->assertSee('</time>.', escape: false);
});
