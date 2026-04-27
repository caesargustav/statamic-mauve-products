<?php

use Caesargustav\MauveProducts\Exceptions\MauveApiException;
use Caesargustav\MauveProducts\Services\MauveApiClient;
use Statamic\Facades\User;

function fakeMauveClient(callable $handler): MauveApiClient
{
    $mock = Mockery::mock(MauveApiClient::class);
    $mock->shouldReceive('fetchProduct')->andReturnUsing($handler);

    return $mock;
}

function authenticateAsCpUser(): void
{
    $user = User::make()
        ->email('admin@example.test')
        ->makeSuper();

    $user->save();

    test()->actingAs($user);
}

test('returns 200 with product on hit', function () {
    authenticateAsCpUser();

    $product = [
        'pzn'       => '12345678',
        'name'      => 'Test Drug',
        'image_url' => 'https://cdn.mauve.de/img/12345678.jpg',
        'price'     => 4.99,
    ];

    app()->instance(MauveApiClient::class, fakeMauveClient(fn (string $pzn) => $product));

    $response = $this->getJson('/cp/mauve-products/lookup?pzn=12345678');

    $response->assertOk()->assertExactJson([
        'ok'      => true,
        'product' => $product,
    ]);
});

test('returns 404 when product is not found', function () {
    authenticateAsCpUser();

    app()->instance(MauveApiClient::class, fakeMauveClient(fn (string $pzn) => null));

    $response = $this->getJson('/cp/mauve-products/lookup?pzn=12345678');

    $response->assertStatus(404)->assertExactJson([
        'ok'    => false,
        'error' => 'not_found',
    ]);
});

test('returns 502 when upstream throws', function () {
    authenticateAsCpUser();

    app()->instance(MauveApiClient::class, fakeMauveClient(function (string $pzn) {
        throw new MauveApiException('upstream down');
    }));

    $response = $this->getJson('/cp/mauve-products/lookup?pzn=12345678');

    $response->assertStatus(502)->assertExactJson([
        'ok'    => false,
        'error' => 'unavailable',
    ]);
});

test('returns 422 when pzn is missing', function () {
    authenticateAsCpUser();

    $response = $this->getJson('/cp/mauve-products/lookup');

    $response->assertStatus(422);
});

test('returns 422 when pzn has bad format', function () {
    authenticateAsCpUser();

    $response = $this->getJson('/cp/mauve-products/lookup?pzn=abc');

    $response->assertStatus(422);
});

test('rejects unauthenticated requests', function () {
    $response = $this->getJson('/cp/mauve-products/lookup?pzn=12345678');

    $response->assertStatus(401);
});
