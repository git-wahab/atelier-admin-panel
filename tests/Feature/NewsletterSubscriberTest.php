<?php

use App\Enums\SubscriberStatus;
use App\Models\NewsletterSubscriber;

it('subscribes an address once', function () {
    NewsletterSubscriber::subscribe('ada@example.com', 'footer');

    expect(NewsletterSubscriber::count())->toBe(1)
        ->and(NewsletterSubscriber::first()->status)->toBe(SubscriberStatus::Subscribed)
        ->and(NewsletterSubscriber::first()->source)->toBe('footer');
});

it('updates the existing row instead of inserting a duplicate', function () {
    NewsletterSubscriber::subscribe('ada@example.com', 'footer');
    NewsletterSubscriber::subscribe('ada@example.com', 'homepage');

    expect(NewsletterSubscriber::count())->toBe(1)
        ->and(NewsletterSubscriber::first()->source)->toBe('homepage');
});

it('re-subscribes an unsubscribed address on the same row', function () {
    $subscriber = NewsletterSubscriber::factory()->unsubscribed()->create(['email' => 'ada@example.com']);

    expect($subscriber->status)->toBe(SubscriberStatus::Unsubscribed);

    NewsletterSubscriber::subscribe('ada@example.com');

    expect(NewsletterSubscriber::count())->toBe(1)
        ->and($subscriber->fresh()->status)->toBe(SubscriberStatus::Subscribed)
        ->and($subscriber->fresh()->unsubscribed_at)->toBeNull();
});

it('normalises the address so case cannot create a second row', function () {
    NewsletterSubscriber::subscribe('Ada@Example.com');
    NewsletterSubscriber::subscribe('ada@example.com');

    expect(NewsletterSubscriber::count())->toBe(1)
        ->and(NewsletterSubscriber::first()->email)->toBe('ada@example.com');
});

it('stamps the time an address unsubscribed', function () {
    $subscriber = NewsletterSubscriber::factory()->create();

    $subscriber->unsubscribe();

    expect($subscriber->fresh()->status)->toBe(SubscriberStatus::Unsubscribed)
        ->and($subscriber->fresh()->unsubscribed_at)->not->toBeNull()
        ->and(NewsletterSubscriber::subscribed()->count())->toBe(0);
});

it('keeps the ip hash out of the array form', function () {
    $subscriber = NewsletterSubscriber::factory()->create();

    expect($subscriber->toArray())->not->toHaveKey('ip_hash');
});
