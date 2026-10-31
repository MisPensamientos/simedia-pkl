<?php

test('root route renders an inertia page', function () {
    $this->get('/')
        ->assertOk()
        ->assertSee('data-page', false)
        ->assertSee('id="app"', false);
});

test('blade root loads the built vite assets', function () {
    $this->get('/')->assertSee('/build/assets/', false);
});
