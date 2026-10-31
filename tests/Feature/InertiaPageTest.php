<?php

test('login route renders an inertia page', function () {
    $this->get('/login')
        ->assertOk()
        ->assertSee('data-page', false)
        ->assertSee('id="app"', false);
});

test('blade root loads the built vite assets', function () {
    $this->get('/login')->assertSee('/build/assets/', false);
});
