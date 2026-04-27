<?php

use Caesargustav\MauveProducts\Exceptions\MauveApiException;
use Caesargustav\MauveProducts\Fieldtypes\MauveProductPicker;
use Caesargustav\MauveProducts\Services\MauveApiClient;
use Illuminate\Support\Facades\Validator;
use Statamic\Fields\Field;

function bindFakeMauveClient(callable $handler): \Mockery\MockInterface
{
    $mock = Mockery::mock(MauveApiClient::class);
    $mock->shouldReceive('fetchProduct')->andReturnUsing($handler);
    app()->instance(MauveApiClient::class, $mock);

    return $mock;
}

function makeProductsField(array $value): Field
{
    return (new Field('products', ['type' => 'mauve_product_picker']))
        ->setValue($value);
}

function validateField(Field $field): \Illuminate\Contracts\Validation\Validator
{
    return Validator::make(
        [$field->handle() => $field->value()],
        $field->rules()
    );
}

test('passes when PZN resolves to a product', function () {
    bindFakeMauveClient(fn (string $pzn) => [
        'pzn' => $pzn, 'name' => 'Drug', 'image_url' => null, 'price' => 1.0,
    ]);

    $validator = validateField(makeProductsField([['pzn' => '12345678']]));

    expect($validator->fails())->toBeFalse();
});

test('fails when PZN is unknown to the API', function () {
    bindFakeMauveClient(fn (string $pzn) => null);

    $validator = validateField(makeProductsField([['pzn' => '12345678']]));

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->first('products.0.pzn'))
        ->toContain('12345678');
});

test('fails when the API throws (cold cache + outage)', function () {
    bindFakeMauveClient(function (string $pzn) {
        throw new MauveApiException('upstream down');
    });

    $validator = validateField(makeProductsField([['pzn' => '12345678']]));

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->first('products.0.pzn'))
        ->toContain('12345678');
});

test('fails on invalid PZN format and never calls the API', function () {
    $mock = Mockery::mock(MauveApiClient::class);
    // The closure-based API rule must not be added for malformed PZNs.
    $mock->shouldNotReceive('fetchProduct');
    app()->instance(MauveApiClient::class, $mock);

    $validator = validateField(makeProductsField([['pzn' => 'abc']]));

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->first('products.0.pzn'))->not->toBe('');
});

test('fails when the array is empty', function () {
    $mock = Mockery::mock(MauveApiClient::class);
    $mock->shouldNotReceive('fetchProduct');
    app()->instance(MauveApiClient::class, $mock);

    $validator = validateField(makeProductsField([]));

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->first('products'))->not->toBe('');
});

test('process() deduplicates while preserving order', function () {
    $out = (new MauveProductPicker)->process([
        ['pzn' => '12345678'],
        ['pzn' => '12345678'],
        ['pzn' => '23456789'],
    ]);

    expect($out)->toBe([
        ['pzn' => '12345678'],
        ['pzn' => '23456789'],
    ]);
});

test('process() trims whitespace', function () {
    $out = (new MauveProductPicker)->process([
        ['pzn' => '  12345678  '],
    ]);

    expect($out)->toBe([['pzn' => '12345678']]);
});

test('process() drops empty rows', function () {
    $out = (new MauveProductPicker)->process([
        ['pzn' => ''],
        ['pzn' => '12345678'],
    ]);

    expect($out)->toBe([['pzn' => '12345678']]);
});
