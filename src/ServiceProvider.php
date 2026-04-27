<?php

namespace Caesargustav\MauveProducts;

use Statamic\Providers\AddonServiceProvider;

class ServiceProvider extends AddonServiceProvider
{
    protected $fieldtypes = [Fieldtypes\MauveProductPicker::class];

    protected $routes = [
        'cp' => __DIR__ . '/../routes/cp.php',
    ];

    public function bootAddon(): void
    {
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'mauve-products');

        $this->mergeConfigFrom(__DIR__ . '/../config/mauve-products.php', 'mauve-products');

        $this->publishes([
            __DIR__ . '/../config/mauve-products.php' => config_path('mauve-products.php'),
        ], 'mauve-products-config');

        $this->publishes([
            __DIR__ . '/../resources/fieldsets' => resource_path('fieldsets/vendor/mauve-products'),
        ], 'mauve-products-fieldsets');
    }
}
