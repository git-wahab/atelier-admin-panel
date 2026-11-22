<?php

namespace App\Listeners;

use App\Models\User;
use Illuminate\Auth\Events\Login;

/**
 * Stamps the staff index's "last sign-in" column. Saved quietly so it does not
 * touch updated_at, which would make every sign-in look like an account edit.
 */
class RecordSignIn
{
    public function handle(Login $event): void
    {
        if ($event->user instanceof User) {
            $event->user->recordSignIn();
        }
    }
}
