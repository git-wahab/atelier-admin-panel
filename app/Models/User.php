<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * A staff member. There is no self-service registration: accounts are made by
 * `admin:create` or by an existing admin. Deactivating rather than deleting
 * keeps a departing staff member's name on the records they touched.
 */
#[Fillable(['name', 'email', 'password', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            'last_signed_in_at' => 'datetime',
        ];
    }

    /** @return HasMany<OrderStatusEvent, $this> */
    public function orderStatusEvents(): HasMany
    {
        return $this->hasMany(OrderStatusEvent::class);
    }

    /** @return HasMany<StockAdjustment, $this> */
    public function stockAdjustments(): HasMany
    {
        return $this->hasMany(StockAdjustment::class);
    }

    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Blocks sign-in for a deactivated account without deleting its history.
     */
    public function isActive(): bool
    {
        return (bool) $this->is_active;
    }

    public function recordSignIn(): void
    {
        $this->forceFill(['last_signed_in_at' => now()])->saveQuietly();
    }

    /**
     * Why this account cannot be deactivated, or null when it can be.
     *
     * The rule lives on the model so the row and the endpoint cannot disagree:
     * the screen offers the button for exactly the accounts the endpoint
     * accepts, and the reason it shows is the reason the refusal gives.
     *
     * Refusing your own account is also what stops the panel being emptied.
     * Every deactivation is therefore done by somebody else, who is still
     * signed in and still active when it finishes — so one account that can
     * sign in always remains, with no count to keep and nothing to get wrong.
     * `EnsureStaffIsActive` is the other half: without it a deactivated
     * session would still be able to ask, and the invariant would not hold.
     *
     * @param  self|null  $actor  whoever is asking
     */
    public function deactivationBlocker(?self $actor): ?string
    {
        if (! $this->isActive()) {
            return 'That account is already deactivated.';
        }

        if ($actor !== null && $this->is($actor)) {
            return 'You cannot deactivate your own account: you would be signed out with no way back in.';
        }

        return null;
    }
}
