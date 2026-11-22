<?php

namespace App\Models;

use App\Enums\ContactMessageStatus;
use Database\Factories\ContactMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['name', 'email', 'topic', 'order_reference', 'message', 'ip_hash'])]
#[Hidden(['ip_hash'])]
class ContactMessage extends Model
{
    /** @use HasFactory<ContactMessageFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ContactMessageStatus::class,
            'handled_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }

    #[Scope]
    protected function unhandled(Builder $query): void
    {
        $query->where('status', ContactMessageStatus::New);
    }

    public function markHandled(User $by): void
    {
        $this->forceFill([
            'status' => ContactMessageStatus::Handled,
            'handled_at' => now(),
            'handled_by' => $by->getKey(),
        ])->save();
    }

    public function isHandled(): bool
    {
        return $this->status === ContactMessageStatus::Handled;
    }

    /**
     * Who wrote in, searched by the three things a person has in front of them
     * when they come looking: a name, an address, or the order number the
     * message quotes.
     */
    #[Scope]
    protected function search(Builder $query, string $term): void
    {
        $like = '%'.$term.'%';

        $query->where(function (Builder $query) use ($like): void {
            $query->where('name', 'like', $like)
                ->orWhere('email', 'like', $like)
                ->orWhere('order_reference', 'like', $like);
        });
    }

    /**
     * A reply opens in the staff member's own mail client, pre-filled with the
     * subject and the message quoted beneath it.
     *
     * Replying from inside the panel would mean owning deliverability,
     * threading and a sent-items store; at this size the mail client already
     * does all three, and it is where the rest of their correspondence lives.
     */
    public function replyLink(): string
    {
        $quoted = collect(preg_split('/\R/', $this->message) ?: [])
            ->map(fn (string $line) => '> '.$line)
            ->implode("\n");

        $body = sprintf(
            "\n\nOn %s, %s wrote:\n%s\n",
            $this->created_at->format('j F Y'),
            $this->name,
            $quoted,
        );

        return 'mailto:'.rawurlencode($this->email).'?'.http_build_query([
            'subject' => 'Re: '.$this->topic,
            'body' => $body,
        ], encoding_type: PHP_QUERY_RFC3986);
    }
}
