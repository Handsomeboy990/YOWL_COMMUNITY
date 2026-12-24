<?php

namespace App\Services;

use Closure;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Reads the metadata a page publishes about itself, so a cited link can be
 * shown as a card rather than as a bare address.
 *
 * Everything here treats the remote page as hostile: only http and https are
 * followed, private and loopback addresses are refused so the server cannot be
 * used to probe the network it sits in, the response is size capped, and every
 * extracted field is length limited before it reaches the database.
 */
class LinkPreviewService
{
    private const TIMEOUT = 6;

    private const MAX_BYTES = 512 * 1024;

    private const CACHE_HOURS = 24;

    private const MAX_REDIRECTS = 3;

    /**
     * Turns a host name into the addresses it points to. Injected so the
     * tests decide what a name resolves to instead of asking the network.
     *
     * @var Closure(string): list<string>
     */
    private Closure $resolver;

    /**
     * @param  (Closure(string): list<string>)|null  $resolver
     */
    public function __construct(?Closure $resolver = null)
    {
        $this->resolver = $resolver ?? fn (string $host): array => self::resolve($host);
    }

    /**
     * @return array{title: ?string, description: ?string, image: ?string, site_name: ?string}|null
     */
    public function fetch(string $url): ?array
    {
        if ($this->publicAddressOf($url) === null) {
            return null;
        }

        // Deux membres citant la meme adresse ne la telechargent pas deux fois.
        return Cache::remember(
            'link-preview.'.sha1($url),
            now()->addHours(self::CACHE_HOURS),
            fn () => $this->download($url)
        );
    }

    /**
     * Redirects are followed by hand, one hop at a time, because the address
     * check has to run again on every hop: a public page answering 302 to
     * an internal address would otherwise walk straight past it. Each
     * request is also pinned to the address that was checked, so a name
     * that resolves to something else a moment later reaches nothing new.
     *
     * @return array{title: ?string, description: ?string, image: ?string, site_name: ?string}|null
     */
    private function download(string $url): ?array
    {
        try {
            for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
                $address = $this->publicAddressOf($url);
                if ($address === null) {
                    return null;
                }

                $response = $this->request($url, $address);

                if (! $response->redirect()) {
                    break;
                }

                $location = $response->header('Location');
                if (! $location) {
                    return null;
                }
                $url = $this->absoluteUrl($location, $url);
                if ($url === null) {
                    return null;
                }
            }

            if (! $response->successful()) {
                return null;
            }

            $type = $response->header('Content-Type');
            if ($type && ! str_contains(strtolower($type), 'html')) {
                return null;
            }

            $html = substr($response->body(), 0, self::MAX_BYTES);
            $meta = $this->parse($html, $url);

            // Une carte sans titre n'apporte rien de plus qu'un lien nu.
            return $meta['title'] ? $meta : null;
        } catch (\Throwable $e) {
            Log::info('Link preview failed for '.$url.': '.$e->getMessage());

            return null;
        }
    }

    private function request(string $url, string $address): Response
    {
        $parts = parse_url($url);
        $host = trim($parts['host'], '[]');
        $port = $parts['port'] ?? (($parts['scheme'] === 'https') ? 443 : 80);
        $pinned = str_contains($address, ':') ? '['.$address.']' : $address;

        return Http::timeout(self::TIMEOUT)
            ->withHeaders([
                'User-Agent' => 'YOWL-linkpreview/1.0 (+https://yowl.community)',
                'Accept' => 'text/html,application/xhtml+xml',
            ])
            ->withOptions([
                'allow_redirects' => false,
                'curl' => [CURLOPT_RESOLVE => [$host.':'.$port.':'.$pinned]],
            ])
            ->get($url);
    }

    /**
     * Resolve a Location header against the page that sent it.
     */
    private function absoluteUrl(string $location, string $base): ?string
    {
        $location = trim($location);

        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $location)) {
            return $location;
        }

        $parts = parse_url($base);
        if (! $parts || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }

        $origin = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');

        if (str_starts_with($location, '//')) {
            return $parts['scheme'].':'.$location;
        }
        if (str_starts_with($location, '/')) {
            return $origin.$location;
        }

        $path = $parts['path'] ?? '/';
        $directory = substr($path, 0, (int) strrpos($path, '/') + 1);

        return $origin.$directory.$location;
    }

    /**
     * @return array{title: ?string, description: ?string, image: ?string, site_name: ?string}
     */
    private function parse(string $html, string $url): array
    {
        return [
            'title' => $this->clean(
                $this->meta($html, 'og:title')
                ?? $this->meta($html, 'twitter:title')
                ?? $this->titleTag($html),
                160
            ),
            'description' => $this->clean(
                $this->meta($html, 'og:description')
                ?? $this->meta($html, 'twitter:description')
                ?? $this->meta($html, 'description'),
                300
            ),
            'image' => $this->absolute(
                $this->meta($html, 'og:image') ?? $this->meta($html, 'twitter:image'),
                $url
            ),
            'site_name' => $this->clean($this->meta($html, 'og:site_name'), 60)
                ?? parse_url($url, PHP_URL_HOST),
        ];
    }

    private function meta(string $html, string $name): ?string
    {
        // property= et name= sont tous deux utilises selon les sites, et
        // l'ordre des attributs varie.
        $escaped = preg_quote($name, '/');
        $patterns = [
            '/<meta[^>]+(?:property|name)\s*=\s*["\']'.$escaped.'["\'][^>]*content\s*=\s*["\']([^"\']*)["\']/i',
            '/<meta[^>]+content\s*=\s*["\']([^"\']*)["\'][^>]*(?:property|name)\s*=\s*["\']'.$escaped.'["\']/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $html, $matches)) {
                return $matches[1];
            }
        }

        return null;
    }

    private function titleTag(string $html): ?string
    {
        return preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $m) ? $m[1] : null;
    }

    private function clean(?string $value, int $max): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim(html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $value = preg_replace('/\s+/u', ' ', $value);

        return $value === '' ? null : mb_substr($value, 0, $max);
    }

    /**
     * Turn a relative image reference into an absolute one, and refuse
     * anything that is not an http address.
     */
    private function absolute(?string $image, string $base): ?string
    {
        if (! $image) {
            return null;
        }

        $image = trim($image);

        if (str_starts_with($image, '//')) {
            $image = (parse_url($base, PHP_URL_SCHEME) ?: 'https').':'.$image;
        } elseif (str_starts_with($image, '/')) {
            $parts = parse_url($base);
            $image = $parts['scheme'].'://'.$parts['host'].$image;
        }

        $scheme = parse_url($image, PHP_URL_SCHEME);

        return in_array($scheme, ['http', 'https'], true) ? mb_substr($image, 0, 2048) : null;
    }

    /**
     * The public address a URL may be fetched from, or null when it must not
     * be fetched at all.
     *
     * Without this the endpoint would happily fetch http://localhost or a
     * private address on behalf of whoever pasted it, which turns the server
     * into a probe of its own network. Every address a name resolves to is
     * checked, IPv6 included: one private answer is enough to refuse.
     */
    private function publicAddressOf(string $url): ?string
    {
        $parts = parse_url($url);
        if (! $parts || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            return null;
        }

        $host = strtolower(trim($parts['host'] ?? '', '[]'));
        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.localhost')) {
            return null;
        }

        $addresses = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : ($this->resolver)($host);
        if ($addresses === []) {
            return null;
        }

        foreach ($addresses as $address) {
            if (! self::isPublic($address)) {
                return null;
            }
        }

        return $addresses[0];
    }

    private static function isPublic(string $address): bool
    {
        // ::ffff:10.0.0.1 is 10.0.0.1 in disguise.
        if (preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', $address, $m)) {
            $address = $m[1];
        }

        // The global range also leaves out shared, documentation and
        // benchmarking blocks that the private and reserved flags let through.
        return (bool) filter_var(
            $address,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE | FILTER_FLAG_GLOBAL_RANGE
        );
    }

    /**
     * @return list<string>
     */
    private static function resolve(string $host): array
    {
        $records = @dns_get_record($host, DNS_A | DNS_AAAA) ?: [];
        $addresses = [];
        foreach ($records as $record) {
            $addresses[] = $record['ip'] ?? $record['ipv6'] ?? null;
        }
        $addresses = array_values(array_filter($addresses));

        if ($addresses === []) {
            $fallback = gethostbyname($host);
            if ($fallback !== $host) {
                $addresses[] = $fallback;
            }
        }

        return $addresses;
    }
}
