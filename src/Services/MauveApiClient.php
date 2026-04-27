<?php

namespace Caesargustav\MauveProducts\Services;

use Caesargustav\MauveProducts\Exceptions\MauveApiException;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Throwable;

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
        try {
            $response = $this->http->request('GET', "/products/{$pzn}", [
                'auth' => [
                    $this->config['basic_auth_user'] ?? '',
                    $this->config['basic_auth_password'] ?? '',
                ],
                'http_errors' => false,
            ]);
        } catch (ConnectException $e) {
            throw new MauveApiException(
                "Network error contacting mauve API for PZN {$pzn}: {$e->getMessage()}",
                0,
                $e,
            );
        } catch (RequestException $e) {
            throw new MauveApiException(
                "Request error contacting mauve API for PZN {$pzn}: {$e->getMessage()}",
                0,
                $e,
            );
        } catch (Throwable $e) {
            throw new MauveApiException(
                "Unexpected error contacting mauve API for PZN {$pzn}: {$e->getMessage()}",
                0,
                $e,
            );
        }

        $status = $response->getStatusCode();

        if ($status === 404) {
            return null;
        }

        if ($status >= 500) {
            throw new MauveApiException("Mauve API returned {$status} for PZN {$pzn}");
        }

        if ($status < 200 || $status >= 300) {
            throw new MauveApiException("Mauve API returned unexpected status {$status} for PZN {$pzn}");
        }

        $raw = json_decode((string) $response->getBody(), true);

        if (! is_array($raw)) {
            throw new MauveApiException("Mauve API returned non-JSON body for PZN {$pzn}");
        }

        return $this->mapResponse($raw);
    }

    private function mapResponse(array $raw): array
    {
        // field names provisional until first real api.mauve.de response
        return [
            'pzn'       => $raw['pzn'] ?? $raw['sku'] ?? null,
            'name'      => $raw['name'] ?? null,
            'image_url' => $raw['imageUrl'] ?? null,
            'price'     => $raw['price'] ?? null,
        ];
    }
}
