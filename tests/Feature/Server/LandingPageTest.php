<?php

use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['inertia.testing.ensure_pages_exist' => false]);
});

it('only tells, deferred, whether the server is online, for its mark', function (bool $online) {
    fakeServer(['online' => $online]);

    $this->get(route('root'))
        ->assertSuccessful()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Root/RootPage', false)
            ->missing('online')
            ->loadDeferredProps(fn (Assert $reload) => $reload
                ->where('online', $online)
                ->missing('server')
                ->missing('overview')
                ->missing('activity')));
})->with(['online' => true, 'offline' => false]);
