<?php

namespace Caesargustav\MauveProducts\Services;

use Caesargustav\MauveProducts\Exceptions\MauveApiException;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Contracts\Cache\Repository as CacheRepository;

class MauveApiClient
{
    private array $memo = [];

    public function __construct(
        private readonly Client $http,
        private readonly CacheRepository $cache,
        private readonly array $config,
    ) {
    }

    public function fetchProduct(string $pzn): ?array
    {
        if (array_key_exists($pzn, $this->memo)) {
            return $this->memo[$pzn];
        }

        $result = $this->cache->remember(
            "mauve_products.product.{$pzn}",
            (int) ($this->config['cache_ttl'] ?? 86400),
            fn () => $this->requestProduct($pzn),
        );

        $this->memo[$pzn] = $result;

        return $result;
    }

    private function requestProduct(string $pzn): ?array
    {
        $product = $this->fetchJson("/products/{$pzn}", $pzn);
        if ($product === null) {
            return null;
        }

        // Single-product responses are wrapped: {"product": {...}}.
        $product = $product['product'] ?? $product;

        // Prices live on a separate resource and return an array of group-keyed entries.
        $prices = $this->fetchJson("/prices/{$pzn}", $pzn);
        $price = $this->pickPrice($prices['prices'] ?? []);

        return [
            'pzn'       => $product['sku'] ?? $pzn,
            'name'      => isset($product['name']) ? trim((string) $product['name']) : null,
            'image_url' => null, // Mauve API does not expose product pictures for this shop.
            'price'     => $price,
        ];
    }

    private function fetchJson(string $path, string $pzn): ?array
    {
        try {
            $response = $this->http->request('GET', $path, [
                'auth' => [
                    $this->config['basic_auth_user'] ?? '',
                    $this->config['basic_auth_password'] ?? '',
                ],
                'http_errors' => false,
            ]);
        } catch (GuzzleException $e) {
            throw new MauveApiException(
                "Mauve API request failed for PZN {$pzn} ({$path}): {$e->getMessage()}",
                0,
                $e,
            );
        }

        $status = $response->getStatusCode();

        if ($status === 404) {
            return null;
        }

        if ($status !== 200) {
            throw new MauveApiException(
                "Mauve API returned status {$status} for PZN {$pzn} ({$path})"
            );
        }

        $body = json_decode((string) $response->getBody(), true);

        if (! is_array($body)) {
            throw new MauveApiException(
                "Mauve API returned non-JSON body for PZN {$pzn} ({$path})"
            );
        }

        return $body;
    }

    /**
     * Pick the standard customer-group gross price (group 1), falling back to
     * the first entry. Preview prices are illustrative — the shop replaces
     * them with real per-customer pricing at hydration time.
     *
     * @param array<int, array<string, mixed>> $prices
     */
    private function pickPrice(array $prices): ?float
    {
        if ($prices === []) {
            return null;
        }

        $standard = null;
        foreach ($prices as $row) {
            if (($row['group'] ?? null) === 1) {
                $standard = $row;
                break;
            }
        }

        $row = $standard ?? $prices[0];
        $gross = $row['gross'] ?? null;

        return is_numeric($gross) ? (float) $gross : null;
    }
}
