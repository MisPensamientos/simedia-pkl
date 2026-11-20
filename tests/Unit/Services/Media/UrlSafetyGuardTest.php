<?php

use App\Services\Media\UrlSafetyGuard;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class);

function publicUrlGuard(): UrlSafetyGuard
{
    return new UrlSafetyGuard(fn (string $host): array => $host === 'public.example'
        ? ['93.184.216.34']
        : ['93.184.216.34']);
}

test('a public URL is accepted', function () {
    expect(fn () => publicUrlGuard()->assertPublic('https://example.com/photo.jpg'))
        ->not->toThrow(ValidationException::class);
});

test('private, reserved, loopback, and non-http URLs are rejected', function (string $url) {
    expect(fn () => publicUrlGuard()->assertPublic($url))
        ->toThrow(ValidationException::class);
})->with([
    'loopback' => 'http://127.0.0.1/a.jpg',
    'metadata service' => 'http://169.254.169.254/latest',
    'private range' => 'http://10.0.0.1/x',
    'ipv6 loopback' => 'http://[::1]/a',
    'cgnat' => 'http://100.64.0.1/a.jpg',
    'mapped ipv6 loopback' => 'http://[::ffff:127.0.0.1]/a',
    'file scheme' => 'file:///etc/passwd',
]);

test('a redirect to a private address is rejected before that hop is requested', function () {
    Http::fake([
        'https://public.example/go' => Http::response('', 302, ['Location' => 'http://127.0.0.1/secret']),
        'http://127.0.0.1/secret' => Http::response('secret'),
    ]);

    $guard = publicUrlGuard();

    expect(fn () => $guard->getFollowingSafeRedirects('https://public.example/go'))
        ->toThrow(ValidationException::class);

    Http::assertSentCount(1);
});

test('a redirect chain longer than five hops is rejected', function () {
    Http::fake(function ($request) {
        $number = (int) basename(parse_url($request->url(), PHP_URL_PATH));

        return Http::response('', 302, ['Location' => 'https://public.example/'.($number + 1)]);
    });

    expect(fn () => publicUrlGuard()->getFollowingSafeRedirects('https://public.example/0', maxRedirects: 5))
        ->toThrow(ValidationException::class);

    Http::assertSentCount(6);
});
