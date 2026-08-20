<?php

namespace Caesargustav\MauveProducts\Http\Controllers;

use Caesargustav\MauveProducts\Exceptions\MauveApiException;
use Caesargustav\MauveProducts\Services\MauveApiClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductLookupController
{
    public function __construct(private readonly MauveApiClient $client)
    {
    }

    public function show(Request $request): JsonResponse
    {
        $data = $request->validate([
            'pzn' => ['required', 'string', 'regex:/^[0-9]{7,14}$/'],
        ]);

        try {
            $product = $this->client->fetchProduct($data['pzn']);
        } catch (MauveApiException $e) {
            return new JsonResponse(['ok' => false, 'error' => 'unavailable'], 502);
        }

        if ($product === null) {
            return new JsonResponse(['ok' => false, 'error' => 'not_found'], 404);
        }

        return new JsonResponse(['ok' => true, 'product' => $product]);
    }
}
