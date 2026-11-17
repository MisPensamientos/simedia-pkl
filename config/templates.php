<?php

/**
 * Template ids the server accepts for an account.
 *
 * The catalogue itself is a client definition (`resources/js/configs/templates.ts`): the server
 * never renders a template, it only stores which one an account picked. This list is therefore the
 * server's half of that agreement — a place to validate against without a templates table.
 *
 * Adding a template means adding its id here and in the client catalogue; a test keeps the two
 * lists from drifting apart.
 */
return [

    'ids' => [
        'simedia-single-portal',
        'simedia-portal-pine',
        'simedia-portal-ink',
        'simedia-portal-ember',
        'simedia-single-halftone',
        'simedia-single-mono',
        'simedia-carousel-newsroom',
        'simedia-carousel-broadcast',
        'simedia-carousel-evening',
        'simedia-carousel-instadeck',
    ],

];
