<?php

namespace Tests\Feature;

use App\Jobs\FetchLinkPreview;
use App\Models\Review;
use App\Models\User;
use App\Services\LinkPreviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class LinkPreviewTest extends TestCase
{
    use RefreshDatabase;

    /**
     * What each test host resolves to. The suite never asks a real DNS
     * server: a name means what the test says it means.
     *
     * @var array<string, list<string>>
     */
    private array $dns = [
        'example.com' => ['93.184.215.14'],
        'cdn.example.net' => ['151.101.1.69'],
        'interne.example.com' => ['10.0.0.5'],
        'double.example.com' => ['93.184.215.14', '192.168.0.4'],
        'v6.example.com' => ['::1'],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(
            LinkPreviewService::class,
            new LinkPreviewService(fn (string $host): array => $this->dns[$host] ?? [])
        );
    }

    public function test_publishing_with_a_link_queues_the_preview(): void
    {
        Queue::fake();
        $author = User::factory()->create();

        $this->actingAs($author, 'sanctum')->postJson('/api/reviews', [
            'content' => 'Un article qui vaut le détour.',
            'link' => 'https://example.com/article',
        ])->assertStatus(201);

        Queue::assertPushed(FetchLinkPreview::class);
    }

    public function test_publishing_without_a_link_queues_nothing(): void
    {
        Queue::fake();
        $author = User::factory()->create();

        $this->actingAs($author, 'sanctum')->postJson('/api/reviews', [
            'content' => 'Un avis sans lien.',
        ])->assertStatus(201);

        Queue::assertNotPushed(FetchLinkPreview::class);
    }

    public function test_the_metadata_of_a_page_is_extracted(): void
    {
        Http::fake([
            'example.com/*' => Http::response(<<<'HTML'
                <html><head>
                <meta property="og:title" content="Le titre de la page">
                <meta property="og:description" content="Une description  sur   plusieurs espaces.">
                <meta property="og:image" content="/visuel.jpg">
                <meta property="og:site_name" content="Example">
                <title>Titre de repli</title>
                </head><body>x</body></html>
                HTML, 200, ['Content-Type' => 'text/html']),
        ]);

        $preview = app(LinkPreviewService::class)->fetch('https://example.com/article');

        $this->assertSame('Le titre de la page', $preview['title']);
        $this->assertSame('Une description sur plusieurs espaces.', $preview['description']);
        // L'image relative devient absolue.
        $this->assertSame('https://example.com/visuel.jpg', $preview['image']);
        $this->assertSame('Example', $preview['site_name']);
    }

    public function test_a_page_without_a_title_produces_no_card(): void
    {
        Http::fake([
            'example.com/*' => Http::response('<html><body>rien</body></html>', 200, ['Content-Type' => 'text/html']),
        ]);

        $this->assertNull(app(LinkPreviewService::class)->fetch('https://example.com/vide'));
    }

    public function test_a_private_address_is_never_fetched(): void
    {
        Http::fake();

        foreach ([
            'http://localhost/admin',
            'http://127.0.0.1:8000/api/health',
            'http://192.168.1.10/',
            'http://169.254.169.254/latest/meta-data/',
            'file:///etc/passwd',
        ] as $url) {
            $this->assertNull(
                app(LinkPreviewService::class)->fetch($url),
                $url.' ne doit jamais être appelé'
            );
        }

        Http::assertNothingSent();
    }

    public function test_the_job_stores_the_preview_on_the_review(): void
    {
        Http::fake([
            '*' => Http::response(
                '<html><head><meta property="og:title" content="Un titre"></head></html>',
                200,
                ['Content-Type' => 'text/html']
            ),
        ]);

        $review = Review::factory()->create(['link' => 'https://example.com/page']);

        (new FetchLinkPreview($review->id))->handle(app(LinkPreviewService::class));

        $review->refresh();
        $this->assertSame('Un titre', $review->link_preview['title']);
        $this->assertNotNull($review->link_preview_at);
    }

    public function test_a_redirect_to_a_private_address_is_not_followed(): void
    {
        Http::fake([
            'example.com/*' => Http::response('', 302, ['Location' => 'http://169.254.169.254/latest/meta-data/']),
            '169.254.169.254/*' => Http::response('<title>secret</title>', 200, ['Content-Type' => 'text/html']),
        ]);

        $this->assertNull(app(LinkPreviewService::class)->fetch('https://example.com/rebond'));

        Http::assertSentCount(1);
    }

    public function test_a_redirect_to_a_name_that_resolves_inside_is_not_followed(): void
    {
        Http::fake([
            'example.com/*' => Http::response('', 301, ['Location' => 'https://interne.example.com/admin']),
            'interne.example.com/*' => Http::response('<title>admin</title>', 200, ['Content-Type' => 'text/html']),
        ]);

        $this->assertNull(app(LinkPreviewService::class)->fetch('https://example.com/rebond'));

        Http::assertSentCount(1);
    }

    public function test_a_redirect_to_a_public_page_is_followed(): void
    {
        Http::fake([
            'example.com/*' => Http::response('', 302, ['Location' => 'https://cdn.example.net/article']),
            'cdn.example.net/*' => Http::response(
                '<html><head><meta property="og:title" content="Arrivee"></head></html>',
                200,
                ['Content-Type' => 'text/html']
            ),
        ]);

        $preview = app(LinkPreviewService::class)->fetch('https://example.com/rebond');

        $this->assertSame('Arrivee', $preview['title']);
    }

    public function test_a_relative_redirect_stays_on_the_same_site(): void
    {
        Http::fake([
            'example.com/ancien' => Http::response('', 302, ['Location' => '/nouveau']),
            'example.com/nouveau' => Http::response(
                '<html><head><title>Nouvelle adresse</title></head></html>',
                200,
                ['Content-Type' => 'text/html']
            ),
        ]);

        $preview = app(LinkPreviewService::class)->fetch('https://example.com/ancien');

        $this->assertSame('Nouvelle adresse', $preview['title']);
    }

    public function test_an_endless_chain_of_redirects_gives_up(): void
    {
        Http::fake([
            'example.com/*' => Http::response('', 302, ['Location' => 'https://example.com/encore']),
        ]);

        $this->assertNull(app(LinkPreviewService::class)->fetch('https://example.com/boucle'));

        Http::assertSentCount(4);
    }

    public function test_a_name_with_one_private_answer_is_refused(): void
    {
        Http::fake();

        foreach (['https://double.example.com/', 'https://v6.example.com/', 'http://[::1]/', 'http://[::ffff:10.0.0.1]/', 'https://inconnu.example.org/'] as $url) {
            $this->assertNull(app(LinkPreviewService::class)->fetch($url), $url.' ne doit jamais être appelé');
        }

        Http::assertNothingSent();
    }
}
