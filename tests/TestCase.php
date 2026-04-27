<?php

namespace Caesargustav\MauveProducts\Tests;

use Statamic\Testing\AddonTestCase;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;

abstract class TestCase extends AddonTestCase
{
    use PreventsSavingStacheItemsToDisk;

    protected string $addonServiceProvider = \Caesargustav\MauveProducts\ServiceProvider::class;
}
