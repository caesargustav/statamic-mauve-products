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

test('200 success returns mapped array', function () use ($makeClient) {
    $body = json_encode([
        'pzn'      => '12345678',
        'name'     => 'Test Drug',
        'imageUrl' => 'https://cdn.mauve.de/img/12345678.jpg',
        'price'    => '9.99',
    ]);

    [$client] = $makeClient([new Response(200, [], $body)]);

    $product = $client->fetchProduct('12345678');

    expect($product)->toBeArray()
        ->and($product)->toHaveKeys(['pzn', 'name', 'image_url', 'price'])
        ->and($product['pzn'])->toBe('12345678')
        ->and($product['name'])->toBe('Test Drug')
        ->and($product['image_url'])->toBe('https://cdn.mauve.de/img/12345678.jpg')
        ->and($product['price'])->toBe('9.99');
});

test('404 returns null', function () use ($makeClient) {
    [$client] = $makeClient([new Response(404)]);

    expect($client->fetchProduct('00000000'))->toBeNull();
});

test('500 throws MauveApiException', function () use ($makeClient) {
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

test('per-request memo: second call within same instance hits memo, not HTTP', function () use ($makeClient) {
    $body = json_encode(['pzn' => '12345678', 'name' => 'X', 'imageUrl' => null, 'price' => null]);

    $history = [];
    [$client] = $makeClient([new Response(200, [], $body)], $history);

    $client->fetchProduct('12345678');
    $client->fetchProduct('12345678');

    expect($history)->toHaveCount(1);
});

test('cache hit across instances: a second client reads cache, no HTTP', function () {
    $body = json_encode(['pzn' => '12345678', 'name' => 'X', 'imageUrl' => null, 'price' => null]);

    $sharedCache = new CacheRepository(new ArrayStore());

    $config = [
        'api_base_url'        => 'https://api.mauve.de',
        'basic_auth_user'     => 'u',
        'basic_auth_password' => 'p',
        'cache_ttl'           => 86400,
    ];

    $firstHistory = [];
    $firstMock = new MockHandler([new Response(200, [], $body)]);
    $firstStack = HandlerStack::create($firstMock);
    $firstStack->push(Middleware::history($firstHistory));
    $firstHttp = new Client(['handler' => $firstStack, 'base_uri' => 'https://api.mauve.de']);
    $firstClient = new MauveApiClient($firstHttp, $sharedCache, $config);

    $firstClient->fetchProduct('12345678');
    expect($firstHistory)->toHaveCount(1);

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

test('basic auth header is set on outgoing request', function () use ($makeClient) {
    $body = json_encode(['pzn' => '12345678', 'name' => 'X', 'imageUrl' => null, 'price' => null]);

    $history = [];
    [$client] = $makeClient([new Response(200, [], $body)], $history, [
        'basic_auth_user'     => 'shop-user',
        'basic_auth_password' => 'shop-pass',
    ]);

    $client->fetchProduct('12345678');

    expect($history)->toHaveCount(1);

    $request = $history[0]['request'];
    expect($request->getHeaderLine('Authorization'))
        ->toBe('Basic ' . base64_encode('shop-user:shop-pass'));
});
