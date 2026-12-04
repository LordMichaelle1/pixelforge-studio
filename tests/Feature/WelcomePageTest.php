<?php

use Inertia\Testing\AssertableInertia as Assert;

test('the landing page quotes the markup the app actually charges', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Welcome')
            ->where('markupBps', config('pixelforge.markup_bps')));
});
