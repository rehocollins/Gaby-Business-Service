<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\Support\UsesDemoCatalog;
use Tests\TestCase;

/** La page « Comment acheter » : visible de tous, avec la vidéo, le PDF et les étapes en texte. */
class GuideTest extends TestCase
{
    use RefreshDatabase, UsesDemoCatalog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->seedDemoCatalog();
    }

    public function test_a_visitor_finds_the_video_the_pdf_and_every_step_in_text(): void
    {
        $steps = File::json(resource_path('guide/etapes.json'));
        $this->assertCount(10, $steps);

        $response = $this->get('/comment-acheter')->assertOk()
            ->assertSee('src="/comment-acheter/video"', false)
            ->assertSee('href="/guide/guide-achat.pdf"', false)
            ->assertSee('Aucun compte n’est nécessaire');
        foreach ($steps as $step) {
            $response->assertSeeText($step['titre'])->assertSeeText($step['texte']);
        }
        foreach (['guide-achat.pdf', 'guide-achat.mp4', 'guide-achat-affiche.jpg'] as $file) {
            $this->assertGreaterThan(10_000, File::size(public_path("guide/$file")));
        }
    }

    public function test_the_video_can_be_sent_piece_by_piece(): void
    {
        $this->get('/comment-acheter/video', ['Range' => 'bytes=0-99'])
            ->assertStatus(206)->assertHeader('Content-Type', 'video/mp4')->assertHeader('Content-Length', '100');
    }

    public function test_the_guide_is_offered_on_the_home_cart_and_checkout_pages(): void
    {
        foreach (['/', '/panier', '/commande'] as $page) {
            $this->get($page)->assertOk()->assertSee('/comment-acheter', false);
        }
    }
}
