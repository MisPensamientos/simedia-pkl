<?php

/**
 * Template ids the server accepts for an account.
 *
 * Default and custom templates now live in the `templates` table. These ids remain the compatibility
 * fallback for drafts and accounts written before that table was the canonical source.
 *
 * Adding a template means adding it to the database catalogue; this list only keeps legacy ids
 * valid for validation.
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
