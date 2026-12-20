<?php

declare(strict_types=1);

namespace FullStackStudio\Content\Tests\Laravel;

use Illuminate\Support\Facades\Blade;

/** `content.product_search.enabled` off: no routes, and the field is a plain form without the script. */
final class ProductSearchDisabledTest extends LaravelTestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app['config']->set('content.product_search.enabled', false);
    }

    public function testThereAreNoRoutesAndTheScriptIsNotLoaded(): void
    {
        $this->get('/_fsc/products/search?q=ryzen')->assertNotFound();
        $this->get('/_fsc/products/field.js')->assertNotFound();

        $html = Blade::render('<x-content::product-search locale="nl" />');

        self::assertStringContainsString('<form class="fsc-psearch__form" method="get" action="/zoeken"', $html);
        self::assertStringNotContainsString('<script', $html);
    }
}
