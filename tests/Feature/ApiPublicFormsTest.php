<?php

use App\Enums\DiscountFailureReason;
use App\Enums\SubscriberStatus;
use App\Models\ContactMessage;
use App\Models\DiscountCode;
use App\Models\NewsletterSubscriber;

use function Pest\Laravel\postJson;

/**
 * The three endpoints a visitor posts to without buying anything: the advisory
 * discount check, the contact form and the newsletter sign-up.
 */
it('answers 200 for a code it can honour, with what the code is worth', function () {
    DiscountCode::factory()->create(['code' => 'WELCOME10', 'type' => 'percent', 'value' => 10]);

    $data = postJson('/api/v1/discounts/validate', ['code' => 'welcome10', 'subtotal' => 36000])
        ->assertOk()->json('data');

    expect($data)->toBe([
        'valid' => true,
        'code' => 'WELCOME10',
        'type' => 'percent',
        'discount' => 3600,
        'message' => '10% off applied',
    ]);
});

it('answers 200 rather than 404 for a code that does not exist', function () {
    $data = postJson('/api/v1/discounts/validate', ['code' => 'NOPE', 'subtotal' => 1000])
        ->assertOk()->json('data');

    expect($data['valid'])->toBeFalse()
        ->and($data['reason'])->toBe(DiscountFailureReason::NotFound->value);
});

it('reports the first failure in the order the spec fixes', function (array $attributes, string $reason) {
    DiscountCode::factory()->create(['code' => 'CODE', 'type' => 'percent', 'value' => 10, ...$attributes]);

    expect(postJson('/api/v1/discounts/validate', ['code' => 'CODE', 'subtotal' => 1000])->json('data.reason'))
        ->toBe($reason);
})->with([
    'inactive' => [['is_active' => false], 'inactive'],
    'not started' => [['starts_at' => now()->addWeek()], 'not_started'],
    'expired' => [['ends_at' => now()->subDay()], 'expired'],
    'exhausted' => [['max_redemptions' => 1, 'times_redeemed' => 1], 'exhausted'],
    'below minimum' => [['min_subtotal_minor' => 5000], 'below_minimum'],
]);

it('names the spend a visitor is short of when the code has a minimum', function () {
    DiscountCode::factory()->create([
        'code' => 'CODE', 'type' => 'percent', 'value' => 10, 'min_subtotal_minor' => 5000,
    ]);

    expect(postJson('/api/v1/discounts/validate', ['code' => 'CODE', 'subtotal' => 1000])->json('data.message'))
        ->toBe('Spend $50.00 to use this code');
});

it('increments nothing, because it is advisory only', function () {
    $code = DiscountCode::factory()->create(['code' => 'CODE', 'type' => 'percent', 'value' => 10]);

    postJson('/api/v1/discounts/validate', ['code' => 'CODE', 'subtotal' => 1000])->assertOk();

    expect($code->fresh()->times_redeemed)->toBe(0);
});

it('stores a contact message and answers in the shape the existing form checks', function () {
    postJson('/api/v1/contact', [
        'name' => 'Ada Lovelace',
        'email' => 'ada@example.com',
        'topic' => 'Sizing',
        'order' => 'AT-7F3K2Q',
        'message' => 'Which size should I pick if I am between two?',
    ])->assertCreated()->assertExactJson(['ok' => true]);

    $message = ContactMessage::query()->sole();

    expect($message->name)->toBe('Ada Lovelace')
        ->and($message->order_reference)->toBe('AT-7F3K2Q')
        ->and($message->ip_hash)->toHaveLength(64);
});

it('rejects a contact message with nothing in it', function () {
    postJson('/api/v1/contact', ['name' => 'Ada', 'email' => 'ada@example.com', 'topic' => 'Hi', 'message' => 'short'])
        ->assertStatus(422)->assertJsonValidationErrors('message');

    expect(ContactMessage::query()->count())->toBe(0);
});

it('accepts a tripped honeypot and silently discards it', function () {
    postJson('/api/v1/contact', [
        'name' => 'Ada',
        'email' => 'ada@example.com',
        'topic' => 'Sizing',
        'message' => 'Which size should I pick?',
        'website' => 'http://spam.example',
    ])->assertCreated()->assertExactJson(['ok' => true]);

    /*
     * Accepted, not refused: a refusal names the field that gave the sender
     * away, and the next attempt leaves it empty.
     */
    expect(ContactMessage::query()->count())->toBe(0);
});

it('subscribes an address to the newsletter', function () {
    postJson('/api/v1/newsletter', ['email' => ' Ada@Example.com ', 'source' => 'footer'])
        ->assertCreated()->assertExactJson(['ok' => true]);

    $subscriber = NewsletterSubscriber::query()->sole();

    expect($subscriber->email)->toBe('ada@example.com')
        ->and($subscriber->source)->toBe('footer')
        ->and($subscriber->status)->toBe(SubscriberStatus::Subscribed);
});

it('answers identically for an address already on the list', function () {
    NewsletterSubscriber::factory()->create(['email' => 'ada@example.com']);

    postJson('/api/v1/newsletter', ['email' => 'ada@example.com'])
        ->assertCreated()->assertExactJson(['ok' => true]);

    /*
     * Same status, same body. Any difference would make this endpoint a
     * membership oracle for whatever address somebody cares to test.
     */
    expect(NewsletterSubscriber::query()->count())->toBe(1);
});

it('discards a newsletter sign-up that trips the honeypot', function () {
    postJson('/api/v1/newsletter', ['email' => 'bot@example.com', 'website' => 'http://spam.example'])
        ->assertCreated()->assertExactJson(['ok' => true]);

    expect(NewsletterSubscriber::query()->count())->toBe(0);
});
