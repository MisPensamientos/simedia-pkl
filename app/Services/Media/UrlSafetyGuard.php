<?php

namespace App\Services\Media;

use Closure;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;

/**
 * Refuses URLs that point at this machine or a private network.
 *
 * Redirects are followed one hop at a time so the next URL is checked before it is requested. A
 * public host that redirects to 127.0.0.1 or a cloud metadata address therefore cannot be used as
 * a proxy into the local network.
 */
final class UrlSafetyGuard
{
    /** @var Closure(string): array<int, string>|null */
    private readonly ?Closure $resolver;

    /**
     * @param  (callable(string): array<int, string>)|null  $resolver
     */
    public function __construct(?callable $resolver = null)
    {
        $this->resolver = $resolver === null ? null : Closure::fromCallable($resolver);
    }

    public function assertPublic(string $url): void
    {
        $parts = parse_url($url);

        if (! is_array($parts)) {
            throw $this->invalid('The address must be a valid URL.');
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));

        if (! in_array($scheme, ['http', 'https'], true)) {
            throw $this->invalid('Only http and https addresses are supported.');
        }

        $host = trim((string) ($parts['host'] ?? ''), '[]');

        if ($host === '') {
            throw $this->invalid('The address must include a host.');
        }

        $addresses = $this->resolve($host);

        if ($addresses === []) {
            throw $this->invalid('The address host could not be resolved.');
        }

        $ipv4 = array_values(array_filter(
            $addresses,
            static fn (string $address): bool => filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false,
        ));
        $ipv6 = array_values(array_filter(
            $addresses,
            static fn (string $address): bool => filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false,
        ));

        if ($ipv4 !== []) {
            foreach ($ipv4 as $address) {
                if (! $this->isPublicAddress($address)) {
                    throw $this->invalid('The address must be on a public host.');
                }
            }

            return;
        }

        if ($ipv6 === []) {
            throw $this->invalid('The address must be on a public host.');
        }

        foreach ($ipv6 as $address) {
            if (! $this->isPublicAddress($address)) {
                throw $this->invalid('The address must be on a public host.');
            }
        }
    }

    /**
     * @param  array<string, string>  $headers
     */
    public function getFollowingSafeRedirects(
        string $url,
        int $timeoutSeconds = 15,
        int $maxRedirects = 5,
        array $headers = [],
    ): Response {
        return $this->follow('get', $url, $timeoutSeconds, $maxRedirects, $headers);
    }

    public function headFollowingSafeRedirects(
        string $url,
        int $timeoutSeconds = 10,
        int $maxRedirects = 5,
    ): Response {
        return $this->follow('head', $url, $timeoutSeconds, $maxRedirects, []);
    }

    /**
     * @param  array<string, string>  $headers
     */
    private function follow(string $method, string $url, int $timeoutSeconds, int $maxRedirects, array $headers): Response
    {
        $this->assertPublic($url);

        for ($hop = 0; $hop <= $maxRedirects; $hop++) {
            $options = ['allow_redirects' => false];

            $host = trim((string) (parse_url($url, PHP_URL_HOST) ?? ''), '[]');
            $hasIpv4 = $host !== '' && array_filter(
                $this->resolve($host),
                static fn (string $address): bool => filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false,
            ) !== [];

            if ($hasIpv4) {
                $options['force_ip_resolve'] = 'v4';
            }

            $response = Http::withOptions($options)
                ->withHeaders($headers)
                ->timeout($timeoutSeconds)
                ->{$method}($url);

            if (! in_array($response->status(), [301, 302, 303, 307, 308], true)) {
                return $response;
            }

            $location = $response->header('Location');

            if (! is_string($location) || trim($location) === '') {
                throw $this->invalid('The address redirected without a destination.');
            }

            if ($hop >= $maxRedirects) {
                throw $this->invalid('The address redirected too many times.');
            }

            $url = (string) UriResolver::resolve(
                new Uri($url),
                new Uri(trim($location)),
            );

            $this->assertPublic($url);
        }

        throw $this->invalid('The address redirected too many times.');
    }

    /**
     * @return array<int, string>
     */
    private function resolve(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return [$host];
        }

        if ($this->resolver !== null) {
            return array_values(array_filter(
                ($this->resolver)($host),
                static fn (mixed $address): bool => is_string($address) && $address !== '',
            ));
        }

        $addresses = [];
        $records = @dns_get_record($host, DNS_A | DNS_AAAA);

        if (is_array($records)) {
            foreach ($records as $record) {
                $address = $record['ip'] ?? $record['ipv6'] ?? null;

                if (is_string($address) && $address !== '') {
                    $addresses[] = $address;
                }
            }
        }

        if ($addresses === []) {
            $addresses = gethostbynamel($host) ?: [];
        }

        return array_values(array_unique($addresses));
    }

    private function isPublicAddress(string $address): bool
    {
        if (filter_var(
            $address,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE,
        ) === false) {
            return false;
        }

        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            return true;
        }

        $ip = ip2long($address);

        if ($ip === false) {
            return false;
        }

        // PHP's reserved flag does not cover shared address space or benchmarking ranges.
        foreach ([
            ['0.0.0.0', 8],
            ['100.64.0.0', 10],
            ['169.254.0.0', 16],
            ['192.0.0.0', 24],
            ['192.0.2.0', 24],
            ['198.18.0.0', 15],
            ['198.51.100.0', 24],
            ['203.0.113.0', 24],
            ['240.0.0.0', 4],
        ] as [$network, $prefix]) {
            $base = ip2long($network);
            $mask = $prefix === 0 ? 0 : (~0 << (32 - $prefix)) & 0xFFFFFFFF;

            if (($ip & $mask) === ($base & $mask)) {
                return false;
            }
        }

        return true;
    }

    private function invalid(string $message): ValidationException
    {
        return ValidationException::withMessages(['url' => $message]);
    }
}
