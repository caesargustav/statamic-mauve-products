<?php

use Caesargustav\MauveProducts\Exceptions\MauveApiException;
use Caesargustav\MauveProducts\Services\MauveApiClient;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository as CacheRepository;

$makeClient = function (array $responses, ?array &$historyContainer = null, array $configOverrides = []) {
    $mock = new MockHandler($responses);
    $stack = HandlerStack::create($mock);

    $historyContainer = [];
    $stack->push(Middleware::history($historyContainer));

    $http = new Client([
        'handler'  => $stack,
        'base_uri' => 'https://api.mauve.de',
    ]);

    $cache = new CacheRepository(new ArrayStore());

    $config = array_merge([
        'api_base_url'        => 'https://api.mauve.de',
        'basic_auth_user'     => 'shop-user',
        'basic_auth_password' => 'shop-pass',
        'cache_ttl'           => 86400,
    ], $configOverrides);

    return [new MauveApiClient($http, $cache, $config), $cache];
};

$productBody = function (string $sku, string $name = 'Test Drug'): string {
    return (string) json_encode([
        'product' => [
            'sku'  => $sku,
            'name' => $name,
        ],
    ]);
};

$pricesBody = function (string $sku, float $gross = 9.99, int $group = 1): string {
    return (string) json_encode([
        'prices' => [
            ['sku' => $sku, 'group' => $group, 'gross' => $gross, 'currency' => 'EUR'],
        ],
    ]);
};

test('200 success returns mapped array with price from /prices', function () use ($makeClient, $productBody, $pricesBody) {
    [$client] = $makeClient([
        new Response(200, [], $productBody('12345678', 'Test Drug')),
        new Response(200, [], $pricesBody('12345678', 9.99, 1)),
    ]);

    $product = $client->fetchProduct('12345678');

    expect($product)->toBeArray()
        ->and($product)->toHaveKeys(['pzn', 'name', 'image_url', 'price'])
        ->and($product['pzn'])->toBe('12345678')
        ->and($product['name'])->toBe('Test Drug')
        ->and($product['image_url'])->toBeNull()
        ->and($product['price'])->toBe(9.99);
});

test('product 404 returns null without calling prices', function () use ($makeClient) {
    $history = [];
    [$client] = $makeClient([new Response(404)], $history);

    expect($client->fetchProduct('00000000'))->toBeNull();
    expect($history)->toHaveCount(1);
});

test('product 500 throws MauveApiException', function () use ($makeClient) {
    [$client] = $makeClient([new Response(500)]);

    expect(fn () => $client->fetchProduct('12345678'))->toThrow(MauveApiException::class);
});

test('network error throws MauveApiException', function () use ($makeClient) {
    $exception = new ConnectException(
        'Connection refused',
        new Request('GET', 'https://api.mauve.de/products/12345678'),
    );

    [$client] = $makeClient([$exception]);

    expect(fn () => $client->fetchProduct('12345678'))->toThrow(MauveApiException::class);
});

test('per-request memo: second call hits memo, not HTTP', function () use ($makeClient, $productBody, $pricesBody) {
    $history = [];
    [$client] = $makeClient([
        new Response(200, [], $productBody('12345678')),
        new Response(200, [], $pricesBody('12345678')),
    ], $history);

    $client->fetchProduct('12345678');
    $client->fetchProduct('12345678');

    expect($history)->toHaveCount(2);
});

test('cache hit across instances: a second client reads cache, no HTTP', function () use ($productBody, $pricesBody) {
    $sharedCache = new CacheRepository(new ArrayStore());

    $config = [
        'api_base_url'        => 'https://api.mauve.de',
        'basic_auth_user'     => 'u',
        'basic_auth_password' => 'p',
        'cache_ttl'           => 86400,
    ];

    $firstHistory = [];
    $firstMock = new MockHandler([
        new Response(200, [], $productBody('12345678')),
        new Response(200, [], $pricesBody('12345678')),
    ]);
    $firstStack = HandlerStack::create($firstMock);
    $firstStack->push(Middleware::history($firstHistory));
    $firstHttp = new Client(['handler' => $firstStack, 'base_uri' => 'https://api.mauve.de']);
    $firstClient = new MauveApiClient($firstHttp, $sharedCache, $config);

    $firstClient->fetchProduct('12345678');
    expect($firstHistory)->toHaveCount(2);

    $secondHistory = [];
    $secondMock = new MockHandler([]);
    $secondStack = HandlerStack::create($secondMock);
    $secondStack->push(Middleware::history($secondHistory));
    $secondHttp = new Client(['handler' => $secondStack, 'base_uri' => 'https://api.mauve.de']);
    $secondClient = new MauveApiClient($secondHttp, $sharedCache, $config);

    $result = $secondClient->fetchProduct('12345678');

    expect($secondHistory)->toHaveCount(0)
        ->and($result)->toBeArray()
        ->and($result['pzn'])->toBe('12345678');
});

test('non-JSON 200 body throws MauveApiException', function () use ($makeClient) {
    [$client] = $makeClient([new Response(200, [], 'not json')]);

    expect(fn () => $client->fetchProduct('12345678'))->toThrow(MauveApiException::class);
});

test('per-request memo caches null on 404 (single HTTP call across two fetches)', function () use ($makeClient) {
    $history = [];
    [$client] = $makeClient([new Response(404)], $history);

    $first = $client->fetchProduct('12345678');
    $second = $client->fetchProduct('12345678');

    expect($first)->toBeNull()
        ->and($second)->toBeNull()
        ->and($history)->toHaveCount(1);
});

test('basic auth header is set on outgoing requests', function () use ($makeClient, $productBody, $pricesBody) {
    $history = [];
    [$client] = $makeClient([
        new Response(200, [], $productBody('12345678')),
        new Response(200, [], $pricesBody('12345678')),
    ], $history, [
        'basic_auth_user'     => 'shop-user',
        'basic_auth_password' => 'shop-pass',
    ]);

    $client->fetchProduct('12345678');

    expect($history)->toHaveCount(2);

    foreach ($history as $entry) {
        expect($entry['request']->getHeaderLine('Authorization'))
            ->toBe('Basic ' . base64_encode('shop-user:shop-pass'));
    }
});

test('prices 404 yields null price but keeps product data', function () use ($makeClient, $productBody) {
    [$client] = $makeClient([
        new Response(200, [], $productBody('12345678', 'Test Drug')),
        new Response(404),
    ]);

    $product = $client->fetchProduct('12345678');

    expect($product)->toBeArray()
        ->and($product['name'])->toBe('Test Drug')
        ->and($product['price'])->toBeNull();
});

test('picks group=1 standard price over other groups', function () use ($makeClient, $productBody) {
    $prices = (string) json_encode([
        'prices' => [
            ['sku' => '12345678', 'group' => 23, 'gross' => 7.66],
            ['sku' => '12345678', 'group' => 1,  'gross' => 5.99],
            ['sku' => '12345678', 'group' => 9,  'gross' => 5.99],
        ],
    ]);

    [$client] = $makeClient([
        new Response(200, [], $productBody('12345678')),
        new Response(200, [], $prices),
    ]);

    $product = $client->fetchProduct('12345678');

    expect($product['price'])->toBe(5.99);
});

test('falls back to first price entry when no group=1 row is present', function () use ($makeClient, $productBody) {
    $prices = (string) json_encode([
        'prices' => [
            ['sku' => '12345678', 'group' => 23, 'gross' => 7.66],
            ['sku' => '12345678', 'group' => 9,  'gross' => 5.99],
        ],
    ]);

    [$client] = $makeClient([
        new Response(200, [], $productBody('12345678')),
        new Response(200, [], $prices),
    ]);

    $product = $client->fetchProduct('12345678');

    expect($product['price'])->toBe(7.66);
});

test('trims whitespace from product name', function () use ($makeClient, $pricesBody) {
    $body = (string) json_encode([
        'product' => [
            'sku'  => '12345678',
            'name' => '  Spaced Drug  ',
        ],
    ]);

    [$client] = $makeClient([
        new Response(200, [], $body),
        new Response(200, [], $pricesBody('12345678')),
    ]);

    $product = $client->fetchProduct('12345678');

    expect($product['name'])->toBe('Spaced Drug');
});
