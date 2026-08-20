<?php

use Caesargustav\MauveProducts\Services\MauveApiClient;

function fakeMauveClientFor(array $byPzn): MauveApiClient
{
    $mock = Mockery::mock(MauveApiClient::class);
    $mock->shouldReceive('fetchProduct')->andReturnUsing(
        fn (string $pzn) => $byPzn[$pzn] ?? null,
    );

    return $mock;
}

function renderProductList(array $data): string
{
    return (string) view('mauve-products::pagebuilder.product_list', $data)->render();
}

test('renders preview notice, list wrapper, and product cards on hits', function () {
    $products = [
        '12345678' => [
            'pzn'       => '12345678',
            'name'      => 'Aspirin 500mg',
            'image_url' => 'https://cdn.example.test/asp.jpg',
            'price'     => '9.99',
        ],
        '23456789' => [
            'pzn'       => '23456789',
            'name'      => 'Ibuprofen 400mg',
            'image_url' => 'https://cdn.example.test/ibu.jpg',
            'price'     => '4.49',
        ],
    ];

    app()->instance(MauveApiClient::class, fakeMauveClientFor($products));

    $html = renderProductList([
        'products' => [
            ['pzn' => '12345678'],
            ['pzn' => '23456789'],
        ],
    ]);

    expect($html)->toContain('data-mauve-preview-notice');
    expect($html)->toContain('data-mauve-product-list');
    expect($html)->toContain('data-pzns="12345678,23456789"');
    expect($html)->toContain('Aspirin 500mg');
    expect($html)->toContain('Vorschau-Preis: 9.99');
    expect($html)->toContain('Ibuprofen 400mg');
    expect($html)->toContain('Vorschau-Preis: 4.49');
});

test('renders fallback card when api returns null but data-pzns stays correct', function () {
    app()->instance(MauveApiClient::class, fakeMauveClientFor([]));

    $html = renderProductList([
        'products' => [
            ['pzn' => '12345678'],
            ['pzn' => '23456789'],
        ],
    ]);

    expect($html)->toContain('data-pzns="12345678,23456789"');
    expect($html)->toContain('Vorschau nicht verfügbar');
    expect($html)->toContain('data-pzn="12345678"');
    expect($html)->toContain('data-pzn="23456789"');
});

test('preserves thirteen and fourteen digit shop article numbers for hydration', function () {
    app()->instance(MauveApiClient::class, fakeMauveClientFor([]));

    $html = renderProductList([
        'products' => [
            ['pzn' => '2601003235819'],
            ['pzn' => '12345678901234'],
        ],
    ]);

    expect($html)->toContain('data-pzns="2601003235819,12345678901234"');
    expect($html)->toContain('data-pzn="2601003235819"');
    expect($html)->toContain('data-pzn="12345678901234"');
});

test('renders optional headline only when provided', function () {
    app()->instance(MauveApiClient::class, fakeMauveClientFor([]));

    $withHeadline = renderProductList([
        'headline' => 'Featured products',
        'products' => [['pzn' => '12345678']],
    ]);

    expect($withHeadline)->toContain('Featured products');
    expect($withHeadline)->toContain('<h2');

    $withoutHeadline = renderProductList([
        'products' => [['pzn' => '12345678']],
    ]);

    expect($withoutHeadline)->not->toContain('<h2');
});
