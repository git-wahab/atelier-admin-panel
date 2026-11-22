<?php

use App\Http\Controllers\Admin\FaqController;
use App\Models\Faq;
use App\Models\User;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function faqRow(array $overrides = []): array
{
    return array_merge([
        'id' => '',
        'question' => 'How long does delivery take?',
        'answer' => 'Three to five working days.',
        'is_active' => '1',
        'remove' => '0',
    ], $overrides);
}

it('saves the order the rows were submitted in', function () {
    $first = Faq::factory()->create(['question' => 'First', 'position' => 0]);
    $second = Faq::factory()->create(['question' => 'Second', 'position' => 1]);

    /* Dragged: the second row now posts ahead of the first. */
    $this->put(route('admin.faqs.update'), ['entries' => [
        faqRow(['id' => $second->id, 'question' => 'Second']),
        faqRow(['id' => $first->id, 'question' => 'First']),
    ]])->assertSessionHasNoErrors();

    expect($second->fresh()->position)->toBe(0)
        ->and($first->fresh()->position)->toBe(1);
});

it('creates a row that arrives without an id', function () {
    $this->put(route('admin.faqs.update'), ['entries' => [
        faqRow(['question' => 'Do you ship abroad?', 'answer' => 'Not yet.']),
    ]])->assertSessionHasNoErrors();

    $entry = Faq::query()->sole();

    expect($entry->question)->toBe('Do you ship abroad?')
        ->and($entry->position)->toBe(0)
        ->and($entry->is_active)->toBeTrue();
});

it('edits a question in place', function () {
    $entry = Faq::factory()->create(['question' => 'Old wording']);

    $this->put(route('admin.faqs.update'), ['entries' => [
        faqRow(['id' => $entry->id, 'question' => 'New wording']),
    ]])->assertSessionHasNoErrors();

    expect($entry->fresh()->question)->toBe('New wording');
});

it('switches an entry off without deleting it', function () {
    $entry = Faq::factory()->create(['is_active' => true]);

    $this->put(route('admin.faqs.update'), ['entries' => [
        faqRow(['id' => $entry->id, 'is_active' => '0']),
    ]])->assertSessionHasNoErrors();

    expect($entry->fresh()->is_active)->toBeFalse();
});

it('deletes a row ticked for removal', function () {
    $kept = Faq::factory()->create(['question' => 'Kept']);
    $gone = Faq::factory()->create(['question' => 'Gone']);

    $this->put(route('admin.faqs.update'), ['entries' => [
        faqRow(['id' => $kept->id, 'question' => 'Kept']),
        faqRow(['id' => $gone->id, 'question' => 'Gone', 'remove' => '1']),
    ]])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('status', 'Questions saved. One question removed.');

    expect(Faq::query()->pluck('question')->all())->toBe(['Kept']);
});

/*
 * A row on its way out has nothing worth validating, and half-filled it would
 * fail rules about the very fields being deleted.
 */
it('lets a row be removed even when it is empty', function () {
    $entry = Faq::factory()->create();

    $this->put(route('admin.faqs.update'), ['entries' => [
        faqRow(['id' => $entry->id, 'question' => '', 'answer' => '', 'remove' => '1']),
    ]])->assertSessionHasNoErrors();

    expect(Faq::query()->count())->toBe(0);
});

it('refuses a question with no answer', function () {
    $this->put(route('admin.faqs.update'), ['entries' => [
        faqRow(['answer' => '']),
    ]])->assertSessionHasErrors('entries.0.answer');
});

/*
 * Laravel flashes the original request input, so an error has to land beside
 * the row it is about however the rows were numbered coming in.
 */
it('lands the error on the row it belongs to', function () {
    $this->put(route('admin.faqs.update'), ['entries' => [
        faqRow(),
        faqRow(['question' => '']),
    ]])
        ->assertSessionHasErrors('entries.1.question')
        ->assertSessionDoesntHaveErrors('entries.0.question');
});

it('counts the homepage line off the controller, not off a second number', function () {
    $content = $this->get(route('admin.faqs.index'))->assertOk()->getContent();

    expect($content)->toContain('shows the first '.FaqController::ON_HOMEPAGE.' that are switched on')
        ->and($content)->toContain('faqRows('.Faq::query()->count().', 0, '.FaqController::ON_HOMEPAGE.')');
});

it('says plainly when there are no questions yet', function () {
    $this->get(route('admin.faqs.index'))
        ->assertOk()
        ->assertSee('No questions yet.');
});

it('gives the typed rows back after a failed save', function () {
    $entry = Faq::factory()->create(['question' => 'Stored wording']);

    $this->from(route('admin.faqs.index'))
        ->put(route('admin.faqs.update'), ['entries' => [
            faqRow(['id' => $entry->id, 'question' => 'Typed wording', 'answer' => '']),
        ]])
        ->assertSessionHasErrors('entries.0.answer');

    $this->get(route('admin.faqs.index'))
        ->assertOk()
        ->assertSee('value="Typed wording"', escape: false)
        ->assertDontSee('value="Stored wording"', escape: false);
});

it('keeps a signed-out visitor off the screen', function () {
    auth()->logout();

    $this->get(route('admin.faqs.index'))->assertRedirect(route('login'));
});

/*
 * The server renders the tick from old input; an Alpine scope started at
 * `false` writes itself into the box on init and unticks it. The counter above
 * the buttons is seeded from the same old input, so the page then contradicts
 * itself: "saving will delete 1 question", with nothing ticked and the row
 * undimmed. Calibrated by seeding the scope `false` again, which fails this.
 */
it('keeps a removal ticked when the save comes back with errors', function () {
    $keep = Faq::factory()->create(['question' => 'Keep me', 'position' => 0]);
    $drop = Faq::factory()->create(['question' => 'Drop me', 'position' => 1]);

    $html = $this->from(route('admin.faqs.index'))
        ->followingRedirects()
        ->put(route('admin.faqs.update'), ['entries' => [
            faqRow(['id' => $keep->id, 'question' => '']),
            faqRow(['id' => $drop->id, 'remove' => '1']),
        ]])
        ->assertOk()
        ->getContent();

    expect($html)->toContain('{ removed: true }')
        ->and(Faq::query()->whereKey($drop->id)->exists())->toBeTrue();
});

/*
 * The order is editorial, so it cannot be mouse-only. The buttons move the row
 * itself rather than a position field, which keeps the rendered order the only
 * copy of the order.
 */
it('offers a way to reorder without a mouse', function () {
    Faq::factory()->create();

    $this->get(route('admin.faqs.index'))
        ->assertSee('Move this question up')
        ->assertSee('Move this question down');
});

/*
 * A save that destroys data wears the panel's danger tone, like the variant
 * and image screens; the muted one is for a save that loses nothing.
 */
it('warns about deletion in the tone the panel keeps for it', function () {
    Faq::factory()->create();

    $this->get(route('admin.faqs.index'))
        ->assertSee('bg-admin-danger/10', escape: false)
        ->assertSee('gone for good');
});
