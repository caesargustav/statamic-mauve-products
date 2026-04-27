<?php

namespace Caesargustav\MauveProducts\Tags;

use Caesargustav\MauveProducts\Exceptions\MauveApiException;
use Caesargustav\MauveProducts\Services\MauveApiClient;
use Statamic\Tags\Tags;

class MauveProductTag extends Tags
{
    protected static $handle = 'mauve_product';

    public function index()
    {
        $pzn = trim((string) $this->params->get('pzn', ''));

        if ($pzn === '') {
            return null;
        }

        try {
            return app(MauveApiClient::class)->fetchProduct($pzn);
        } catch (MauveApiException $e) {
            report($e);

            return null;
        }
    }
}
