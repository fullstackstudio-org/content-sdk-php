<?php

declare(strict_types=1);

namespace FullStackStudio\Content\Tests\Unit;

use FullStackStudio\Content\Html;
use FullStackStudio\Content\Images;
use PHPUnit\Framework\TestCase;

/**
 * The Hub now returns absolute media URLs (`https://content.example/api/media/<id>`). The SDK still has to cope with the relative form
 * (older Hub, cached responses), so both are covered: an absolute `url` is left alone, and the srcset variants are built on top of it.
 */
final class AbsoluteMediaUrlTest extends TestCase
{
    private const ID = '11111111-2222-4333-8444-555555555555';

    public function testAbsoluteInputIsLeftAlone(): void
    {
        $url = 'https://content.example.test/api/media/' . self::ID;

        $this->assertSame($url, Html::absolute('https://other.example', $url));
        $this->assertSame($url, Html::absolute('https://content.example.test', '/api/media/' . self::ID));
    }

    public function testDescribeKeepsAnAbsoluteUrlAndBuildsAbsoluteVariantUrls(): void
    {
        $url = 'https://content.example.test/api/media/' . self::ID;
        $image = Images::describe(['url' => $url, 'width' => 1200, 'height' => 800, 'contentType' => 'image/png', 'alt' => 'x'], 'https://site.example', '100vw', ['webp']);

        $this->assertSame($url, $image['src']);
        $this->assertStringContainsString($url . '?w=320&format=webp 320w', (string) $image['srcset']);
        $this->assertStringNotContainsString('site.example', (string) $image['srcset']);

        foreach (explode(', ', (string) $image['srcset']) as $candidate) {
            $this->assertStringStartsWith('https://content.example.test/api/media/', $candidate);
        }
    }

    public function testRelativeInputStillGetsTheBaseUrl(): void
    {
        $image = Images::describe(['url' => '/api/media/' . self::ID, 'width' => 1200, 'height' => 800, 'contentType' => 'image/png'], 'https://content.example.test', '100vw', ['webp', 'avif']);

        $this->assertSame('https://content.example.test/api/media/' . self::ID, $image['src']);
        $this->assertCount(2, $image['sources']);
        $this->assertStringStartsWith('https://content.example.test/api/media/', $image['sources'][0]['srcset']);
    }
}
