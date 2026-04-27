<?php

use Caesargustav\MauveProducts\Http\Controllers\ProductLookupController;
use Illuminate\Support\Facades\Route;

Route::get('mauve-products/lookup', [ProductLookupController::class, 'show'])
    ->name('mauve-products.lookup');
