<?php

namespace App\Models;

use App\Enums\SubscriberStatus;
use Database\Factories\NewsletterSubscriberFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['email', 'status', 'source', 'subscribed_at', 'unsubscribed_at', 'ip_hash'])]
#[Hidden(['ip_hash'])]
class NewsletterSubscriber extends Model
{
    /** @use HasFactory<NewsletterSubscriberFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SubscriberStatus::class,
            'subscribed_at' => 'datetime',
            'unsubscribed_at' => 'datetime',
        ];
    }

    #[Scope]
    protected function subscribed(Builder $query): void
    {
        $query->where('status', SubscriberStatus::Subscribed);
    }

    /**
     * Re-subscribing an unsubscribed address updates the existing row rather
     * than inserting a duplicate.
     */
    public static function subscribe(string $email, ?string $source = null, ?string $ipHash = null): self
    {
        $subscriber = static::query()->firstOrNew(['email' => strtolower(trim($email))]);

        $subscriber->forceFill([
            'status' => SubscriberStatus::Subscribed,
            'source' => $source ?? $subscriber->source,
            'subscribed_at' => now(),
            'unsubscribed_at' => null,
            'ip_hash' => $ipHash ?? $subscriber->ip_hash,
        ])->save();

        return $subscriber;
    }

    public function unsubscribe(): void
    {
        $this->forceFill([
            'status' => SubscriberStatus::Unsubscribed,
            'unsubscribed_at' => now(),
        ])->save();
    }
}
