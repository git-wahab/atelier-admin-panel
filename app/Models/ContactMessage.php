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
}
