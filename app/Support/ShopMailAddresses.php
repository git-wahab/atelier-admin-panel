<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Who the shop writes as, and who it writes to internally.
 */
class ShopMailAddresses
{
    /**
     * Where a customer's reply goes.
     *
     * The sending address is a single one on the shop's own domain, set in
     * the environment, and nobody reads it. A customer replying to their
     * confirmation means to reach a person, so the reply goes to the contact
     * address instead.
     *
     * Null when that setting still holds its seeded placeholder, because a
     * Reply-To that is not an address makes the whole message unsendable —
     * and losing the confirmation is far worse than losing the reply route.
     */
    public static function replyTo(): ?string
    {
        $address = trim((string) Setting::value('contact_email', ''));

        return filter_var($address, FILTER_VALIDATE_EMAIL) === false ? null : $address;
    }

    /**
     * Everybody who can sign in to the panel.
     *
     * Staff notifications go to the accounts on the Staff screen rather than
     * to a setting, because these are the only addresses the application
     * knows are real: they are sign-in credentials, and somebody has used
     * them. Deactivating an account stops their mail with no second list to
     * remember to update.
     *
     * A shared inbox is handled by inviting it as a staff member, which is
     * what the invitation flow is for.
     *
     * @return Collection<int, User>
     */
    public static function staff(): Collection
    {
        return User::query()->active()->orderBy('name')->get();
    }
}
