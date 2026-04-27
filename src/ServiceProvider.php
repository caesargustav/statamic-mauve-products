<?php

namespace Caesargustav\MauveProducts;

use Caesargustav\MauveProducts\Services\MauveApiClient;
use Caesargustav\MauveProducts\Tags\MauveProductTag;
use GuzzleHttp\Client;
use Statamic\Providers\AddonServiceProvider;
use Statamic\Statamic;

class ServiceProvider extends AddonServiceProvider
{
    protected $routes = [
        'cp' => __DIR__ . '/../routes/cp.php',
    ];

    protected $fieldtypes = [
        Fieldtypes\MauveProductPicker::class,
    ];

    protected $tags = [
        MauveProductTag::class,
    ];

    // Override Statamic's default (derived from the composer slug) so `mauve-products::` references resolve.
    protected $viewNamespace = 'mauve-products';

    protected $fieldsetNamespace = 'mauve-products';

    public function register(): void
    {
        parent::register();

        $this->mergeConfigFrom(__DIR__ . '/../config/mauve-products.php', 'mauve-products');

        $this->app->singleton(MauveApiClient::class, function ($app) {
            return new MauveApiClient(
                new Client([
                    'base_uri'        => config('mauve-products.api_base_url'),
                    'connect_timeout' => 2,
                    'timeout'         => 5,
                ]),
                $app->make('cache.store'),
                config('mauve-products'),
            );
        });
    }

    public function bootAddon(): void
    {
        $this->publishes([
            __DIR__ . '/../config/mauve-products.php' => config_path('mauve-products.php'),
        ], 'mauve-products-config');

        $this->publishes([
            __DIR__ . '/../resources/dist' => public_path('vendor/mauve-products'),
        ], 'mauve-products-assets');

        $this->loadTranslationsFrom(__DIR__ . '/../resources/lang', 'mauve-products');

        Statamic::script('mauve-products', 'cp.js');
    }
}
