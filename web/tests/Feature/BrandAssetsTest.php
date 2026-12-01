<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Le logo : les pages le désignent, et chaque image désignée existe bien. */
class BrandAssetsTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_point_to_logo_files_that_exist(): void
    {
        $this->withoutVite();
        $pages = $this->get('/')->assertOk()->getContent().$this->get('/connexion')->assertOk()->getContent();

        preg_match_all('#(?:href|src)="(/(?:images/marque/[^"]+|favicon\.ico|manifest\.webmanifest))"#', $pages, $found);

        $this->assertContains('/images/marque/logo-horizontal.webp', $found[1]);
        $this->assertContains('/manifest.webmanifest', $found[1]);
        foreach (array_unique($found[1]) as $path) {
            $this->assertGreaterThan(0, (int) @filesize(public_path($path)), $path);
        }
    }

    public function test_the_phone_icons_have_the_announced_sizes(): void
    {
        $manifest = json_decode((string) file_get_contents(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('Gaby', $manifest['short_name']);
        foreach ($manifest['icons'] as $icon) {
            [$width, $height] = getimagesize(public_path($icon['src']));
            $this->assertSame($icon['sizes'], "{$width}x{$height}", $icon['src']);
        }
    }
}
