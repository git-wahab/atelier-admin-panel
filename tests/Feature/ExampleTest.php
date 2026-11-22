<?php

/*
 * The framework's boilerplate test, kept in place rather than removed, with
 * its one assertion brought in line with what the root now does.
 *
 * This installation has no public page of its own: the storefront is a
 * separate application that talks to the JSON API, so `/` sends a visitor to
 * the panel instead of rendering anything.
 */

it('sends a visitor at the root to the admin panel', function () {
    $this->get('/')->assertRedirect('/admin');
});
