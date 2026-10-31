<?php

test('the root route redirects to the dashboard', function () {
    $this->get('/')->assertRedirect('/simedia/home');
});
