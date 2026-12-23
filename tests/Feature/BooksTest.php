<?php

namespace LorePort\Statamic\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use LorePort\Statamic\Books\Books;
use LorePort\Statamic\Books\BooksChanged;
use LorePort\Statamic\Books\BookSync;
use LorePort\Statamic\Books\BookWebhook;
use LorePort\Statamic\Books\Html;
use LorePort\Statamic\Tests\TestCase;
use Statamic\Facades\User;

class BooksTest extends TestCase
{
    private const PEN = '01jbpen0000000000000000001';

    private const OTHER_PEN = '01jbpen0000000000000000002';

    private const SERIES = '01jqseries0000000000000001';

    private const BOOK_1 = '01jkbook000000000000000001';

    private const BOOK_2 = '01jkbook000000000000000002';

    private const STANDALONE = '01jkbook000000000000000003';

    private const DRAFT = '01jkbook000000000000000004';

    private string $png;

    private array $books;

    private array $series;

    /** What GET /books answers: null for the normal data, or [status, body]. */
    private ?array $booksAnswer = null;

    private int $coverFetches = 0;

    private array $webhookAnswer = [201, ['data' => ['id' => '01jmhook000000000000000001', 'url' => 'x', 'secret' => 'whsec_test']]];

    private array $requests = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'https://author.test']);
        app(Books::class)->clear();
        @unlink(BookWebhook::path());

        $image = imagecreatetruecolor(4, 6);
        ob_start();
        imagepng($image);
        $this->png = (string) ob_get_clean();
        $hash = hash('sha256', $this->png);

        $book = fn (string $id, string $title, array $extra = []) => $extra + [
            'id' => $id, 'pen_name_id' => self::PEN, 'title' => $title, 'slug' => strtolower(str_replace(' ', '-', $title)),
            'subtitle' => null, 'series_id' => null, 'series_name' => null, 'series_number' => null,
            'blurb' => 'A plain blurb.', 'blurb_html' => null, 'card_blurb' => null, 'card_blurb_html' => null,
            'tagline' => null, 'pitch' => null, 'featured' => false, 'cover' => null, 'cover_url' => null,
            'release_date' => '2025-01-01', 'url' => 'https://loreport.test/k4m9/jane/'.$id, 'status' => 'ready', 'page_published' => true,
            'signup_list_id' => null, 'page' => ['sections' => [], 'praise' => [], 'sample' => null],
            'formats' => [], 'retailer_links' => [], 'mood_boards' => [], 'updated_at' => '2026-12-01T10:00:00Z',
        ];
        $this->books = [
            $book(self::BOOK_2, 'Second Tide', ['series_id' => self::SERIES, 'series_name' => 'The Drowned Coast', 'series_number' => '2', 'release_date' => '2026-06-01']),
            $book(self::BOOK_1, 'First Light', [
                'series_id' => self::SERIES, 'series_name' => 'The Drowned Coast', 'series_number' => '1', 'featured' => true,
                'tagline' => 'Every map lies.',
                'blurb_html' => '<p>A map that <em>redraws</em> itself.<script>alert(1)</script></p><p onclick="x()"><a href="javascript:alert(1)">bad</a> <a href="https://good.test/">good</a></p>',
                'cover' => ['url' => 'https://loreport.test/img/cover-1.png', 'width' => 4, 'height' => 6, 'bytes' => strlen($this->png), 'mime' => 'image/png', 'hash' => $hash],
                'signup_list_id' => 'list_fantasy',
                'page' => [
                    'sections' => ['praise', 'join', 'sample', 'series'],
                    'praise' => [['quote' => 'I couldn\'t put it down.', 'by' => 'Starburst Reviews', 'url' => 'https://reviews.test/1']],
                    'sample' => ['title' => 'Chapter One', 'html' => '<p>The map changed at midnight.</p><iframe src="https://evil.test"></iframe>'],
                ],
                'retailer_links' => [['id' => '01jnlink000000000000000001', 'position' => 0, 'retailer' => 'kobo', 'name' => 'Kobo', 'custom_label' => null, 'default_label' => 'Buy on Kobo', 'url' => 'https://www.kobo.com/x', 'go_url' => 'https://loreport.test/k4m9/jane/first-light/go/01jn', 'format_id' => null]],
                'mood_boards' => [
                    ['id' => '01jmboard00000000000000001', 'name' => 'Harbour town', 'url' => 'https://www.pinterest.com/jane/harbour/', 'cover_url' => 'https://loreport.test/img/board.jpg', 'embed_url' => 'https://assets.pinterest.com/ext/embed.html?grid=jane/harbour&src=oembed', 'embed' => true],
                    ['id' => '01jmboard00000000000000002', 'name' => 'Sneaky', 'url' => 'https://evil.test/pinterest.com/', 'cover_url' => null, 'embed_url' => null, 'embed' => false],
                ],
            ]),
            $book(self::STANDALONE, 'Lone Star', ['release_date' => '2027-09-01']),
            $book(self::DRAFT, 'Secret Draft', ['status' => 'draft']),
            $book('01jkbook000000000000000005', 'Other Pen Book', ['pen_name_id' => self::OTHER_PEN]),
        ];
        $this->series = [[
            'id' => self::SERIES, 'pen_name_id' => self::PEN, 'name' => 'The Drowned Coast', 'slug' => 'the-drowned-coast',
            'description' => 'Five books.', 'description_html' => '<p>Five <strong>books</strong>.</p>', 'position' => 0, 'colour' => 3,
            'url' => 'https://loreport.test/k4m9/jane/the-drowned-coast', 'page_published' => true,
            'book_ids' => [self::BOOK_1, self::BOOK_2, self::DRAFT], 'start_book_id' => self::BOOK_1, 'retailer_links' => [],
            'mood_boards' => [], 'updated_at' => '2026-12-01T10:00:00Z',
        ]];

        Http::fake(function (Request $request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            $this->requests[] = $request->method().' '.$path.'?'.parse_url($request->url(), PHP_URL_QUERY);
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $pen = $query['pen_name'] ?? null;
            $mine = fn (array $rows) => array_values(array_filter($rows, fn ($r) => $pen === null || $r['pen_name_id'] === $pen));

            return match (true) {
                $path === '/api/v1/books' => $this->booksAnswer
                    ? Http::response($this->booksAnswer[1], $this->booksAnswer[0], is_string($this->booksAnswer[1]) ? ['Content-Type' => 'text/html'] : [])
                    : Http::response(['data' => $mine($this->books), 'meta' => ['has_more' => false]]),
                $path === '/api/v1/series' => Http::response(['data' => $mine($this->series), 'meta' => ['has_more' => false]]),
                $path === '/api/v1/webhooks' && $request->method() === 'POST' => Http::response($this->webhookAnswer[1], $this->webhookAnswer[0]),
                str_starts_with($path, '/api/v1/webhooks/') => Http::response(null, 204),
                $path === '/api/v1/lists' => Http::response(['data' => $this->lists]),
                $path === '/api/v1/pen-names' => Http::response(['data' => [['id' => self::PEN, 'name' => 'Jane Doe']]]),
                $path === '/img/cover-1.png' => (function () {
                    $this->coverFetches++;

                    return Http::response($this->png, 200, ['Content-Type' => 'image/png']);
                })(),
                default => Http::response(['error' => ['message' => 'Not faked: '.$path]], 404),
            };
        });
    }

    protected function tearDown(): void
    {
        app(Books::class)->clear();
        @unlink(BookWebhook::path());
        parent::tearDown();
    }

    private function turnOn(?string $penName = self::PEN): void
    {
        $this->settings(['books_enabled' => true, 'books_pen_name' => $penName]);
        $this->app->forgetScopedInstances();
        $this->forgetTerminating();
    }

    /**
     * Saving the settings queues "register and sync" for the end of the request
     * (BooksSettingsChanged). Laravel keeps terminating callbacks after they run,
     * so in a test every later request would sync again: drop them.
     */
    private function forgetTerminating(): void
    {
        (new \ReflectionProperty($this->app, 'terminatingCallbacks'))->setValue($this->app, []);
    }

    private function signed(array $event, string $secret = 'whsec_test', ?int $time = null): array
    {
        $body = json_encode($event);
        $time ??= time();

        return [$body, 't='.$time.',v1='.hash_hmac('sha256', $time.'.'.$body, $secret)];
    }

    private function deliver(string $body, string $signature)
    {
        return $this->call('POST', '/!/loreport/webhook', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_LOREPORT_SIGNATURE' => $signature], $body);
    }

    public function test_a_sync_copies_the_pen_names_books_series_and_covers(): void
    {
        $this->turnOn();
        Event::fake([BooksChanged::class]);

        $result = app(BookSync::class)->sync();

        $this->assertTrue($result['ok'], $result['error']);
        $this->assertSame(4, $result['books'], 'The other pen name\'s book isn\'t kept; the draft is (it\'s never shown).');
        $this->assertStringContainsString('pen_name='.self::PEN, implode("\n", $this->requests));
        Event::assertDispatched(BooksChanged::class);

        $books = app(Books::class);
        // Series in order, in reading order, then standalones newest first; never the draft.
        $this->assertSame(['First Light', 'Second Tide', 'Lone Star'], array_column($books->books(), 'title'));
        $this->assertNull($books->book('secret-draft'));
        $this->assertSame('First Light', $books->featured()['title']);
        $this->assertSame(['First Light', 'Second Tide'], array_column($books->books('the-drowned-coast'), 'title'));

        // The cover was copied, named by its hash, and is served with a long cache.
        $book = $books->present($books->book('first-light'));
        $file = hash('sha256', $this->png).'.png';
        $this->assertSame('/!/loreport/covers/'.$file, $book['cover_url']);
        $response = $this->get($book['cover_url']);
        $response->assertOk();
        $this->assertSame($this->png, file_get_contents($response->baseResponse->getFile()->getPathname()));
        $this->assertStringContainsString('immutable', (string) $response->headers->get('Cache-Control'));
        $this->get('/!/loreport/covers/'.str_repeat('0', 64).'.png')->assertNotFound();

        // A second sync with nothing changed fetches no cover and tells nobody.
        Event::fake([BooksChanged::class]);
        app(BookSync::class)->sync();
        $this->assertSame(1, $this->coverFetches);
        Event::assertNotDispatched(BooksChanged::class);
    }

    public function test_what_is_kept_is_cleaned(): void
    {
        $this->turnOn();
        app(BookSync::class)->sync();
        $book = app(Books::class)->book('first-light');

        $this->assertSame('<p>A map that <em>redraws</em> itself.</p><p><a>bad</a> <a href="https://good.test/" rel="noopener">good</a></p>', $book['blurb_html']);
        $this->assertSame('<p>The map changed at midnight.</p>', $book['page']['sample']['html']);
        $this->assertSame(['Harbour town'], array_column($book['mood_boards'], 'name'), 'Only Pinterest\'s own boards.');
        $this->assertSame('<p>Five <strong>books</strong>.</p>', app(Books::class)->series(self::SERIES)['description_html']);

        $this->assertSame('<p style="color: #ff0000">x</p>', Html::clean('<p style="color: #ff0000; background: url(x)" class="a">x</p>'));
        $this->assertSame('', Html::clean('<script>alert(1)</script>'));
        $this->assertSame('<p>Hi</p>', Html::clean('<p>Hi<!-- note --></p>'));
    }

    public function test_an_answer_that_isnt_loreports_changes_nothing(): void
    {
        $this->turnOn();
        app(BookSync::class)->sync();

        $this->booksAnswer = [200, '<html>Checking your browser…</html>'];
        $result = app(BookSync::class)->sync();
        $this->assertFalse($result['ok']);
        $this->assertCount(3, app(Books::class)->books(), 'A firewall\'s page must not empty the site.');
        $this->assertStringContainsString('wasn\'t readable', app(Books::class)->state()['error']);

        $this->booksAnswer = [403, ['error' => ['code' => 'missing_permission', 'message' => 'Nope']]];
        $result = app(BookSync::class)->sync();
        $this->assertStringContainsString('books:read', $result['error']);
        $this->assertCount(3, app(Books::class)->books());
    }

    public function test_webhooks_are_checked_then_applied(): void
    {
        $this->turnOn();
        app(BookSync::class)->sync();
        $this->assertTrue(app(BookWebhook::class)->register());
        $this->assertStringContainsString('"url":"https:\/\/author.test\/!\/loreport\/webhook"', json_encode(Http::recorded(fn ($r) => str_ends_with($r->url(), '/api/v1/webhooks'))->first()[0]->data()));

        $updated = ['title' => 'Second Tide (Revised)', 'updated_at' => '2026-12-02T10:00:00Z'] + $this->books[0];
        $event = ['id' => 'evt', 'type' => 'book.updated', 'created_at' => now()->toIso8601ZuluString(), 'data' => ['book' => $updated]];

        // Wrong secret, old timestamp, no header: refused, nothing changes.
        $this->deliver(...$this->signed($event, 'whsec_wrong'))->assertStatus(401);
        $this->deliver(...$this->signed($event, 'whsec_test', time() - 600))->assertStatus(401);
        $this->deliver(json_encode($event), '')->assertStatus(401);
        $this->assertSame('Second Tide', app(Books::class)->book(self::BOOK_2)['title']);

        $this->deliver(...$this->signed($event))->assertOk();
        $this->app->forgetScopedInstances();
        $this->assertSame('Second Tide (Revised)', app(Books::class)->book(self::BOOK_2)['title']);

        // A retried delivery older than the copy is ignored.
        $older = ['data' => ['book' => ['title' => 'Stale', 'updated_at' => '2026-12-01T09:00:00Z'] + $this->books[0]]] + $event;
        $this->deliver(...$this->signed($older))->assertOk();
        $this->app->forgetScopedInstances();
        $this->assertSame('Second Tide (Revised)', app(Books::class)->book(self::BOOK_2)['title']);

        // Moved to another pen name: gone from this site.
        $moved = ['data' => ['book' => ['pen_name_id' => self::OTHER_PEN, 'updated_at' => '2026-12-03T10:00:00Z'] + $updated]] + $event;
        $this->deliver(...$this->signed($moved))->assertOk();
        $this->app->forgetScopedInstances();
        $this->assertNull(app(Books::class)->book(self::BOOK_2));

        $deleted = ['type' => 'book.deleted', 'data' => ['book' => ['id' => self::BOOK_1, 'pen_name_id' => self::PEN]]] + $event;
        $this->deliver(...$this->signed($deleted))->assertOk();
        $this->app->forgetScopedInstances();
        $this->assertNull(app(Books::class)->book(self::BOOK_1));
        $this->assertSame([], glob(Books::dir().'/covers/*'), 'Its cover went with it.');

        $this->deliver(...$this->signed(['type' => 'webhook.test', 'data' => ['message' => 'hi']] + $event))->assertOk();
    }

    public function test_a_failed_re_registration_keeps_the_working_secret(): void
    {
        $webhook = app(BookWebhook::class);
        $this->assertTrue($webhook->register());

        $this->webhookAnswer = [503, ['error' => ['message' => 'Busy']]];
        $this->assertFalse($webhook->register());
        $this->assertSame('whsec_test', $webhook->stored()['secret']);
        $this->assertSame('Busy', $webhook->stored()['error']);
        $this->assertTrue($webhook->registered());

        $this->webhookAnswer = [422, ['error' => ['message' => 'Invalid', 'fields' => ['url' => ['The address must be on the key\'s website.']]]]];
        $webhook->register();
        $this->assertSame('The address must be on the key\'s website.', $webhook->stored()['error']);
    }

    public function test_the_tags_show_the_copy(): void
    {
        $this->turnOn();
        app(BookSync::class)->sync();

        $grid = $this->antlers('{{ loreport:books link="/books/[slug]" }}');
        $this->assertStringContainsString('<link rel="stylesheet" href="/!/loreport/books.css?v=', $grid);
        $this->assertStringContainsString('<a href="/books/first-light">', $grid);
        $this->assertStringContainsString('Book 1 of The Drowned Coast', $grid);
        $this->assertStringContainsString('href="https://loreport.test/k4m9/jane/first-light/go/01jn?src=author.test"', $grid);
        $this->assertStringNotContainsString('Secret Draft', $grid);
        $this->assertStringNotContainsString('Other Pen Book', $grid);

        $pair = $this->antlers('{{ loreport:books limit="2" }}[{{ title }}|{{ tagline }}]{{ /loreport:books }}');
        $this->assertSame('[First Light|Every map lies.][Second Tide|]', trim($pair));

        $this->assertStringContainsString('loreport-book--featured', $this->antlers('{{ loreport:featured_book }}'));
        $this->assertSame('First Light', trim($this->antlers('{{ loreport:book slug="first-light" }}{{ title }}{{ /loreport:book }}')));
        $this->assertSame('', trim($this->antlers('{{ loreport:book slug="secret-draft" }}')));

        $series = $this->antlers('{{ loreport:series slug="the-drowned-coast" }}');
        $this->assertStringContainsString('Five <strong>books</strong>.', $series);
        $this->assertStringContainsString('Start here', $series);
        $this->assertSame(['[The Drowned Coast:First Light,Second Tide,]'], [trim($this->antlers('{{ loreport:all_series }}[{{ name }}:{{ books }}{{ title }},{{ /books }}]{{ /loreport:all_series }}'))]);
    }

    public function test_the_book_page_shows_the_authors_sections(): void
    {
        $this->fakeLorePort();
        $this->turnOn();
        app(BookSync::class)->sync();

        $page = $this->antlers('{{ loreport:book_page slug="first-light" }}');
        $order = array_map(fn ($needle) => strpos($page, $needle), ['Praise for First Light', 'Hear about new books first', 'Read a sample', 'loreport-book-page__series', 'loreport-boards']);
        $this->assertNotContains(false, $order, $page);
        $sorted = $order;
        sort($sorted);
        $this->assertSame($sorted, $order, 'In the author\'s order, boards last.');
        $this->assertStringContainsString('name="loreport_token"', $page, 'The signup form for the book\'s list.');
        $this->assertStringContainsString('<em>redraws</em>', $page);
        $this->assertStringNotContainsString('<script>alert', $page);
        $this->assertStringNotContainsString('evil.test', $page);
        $this->assertStringContainsString('src="https://assets.pinterest.com/ext/embed.html?grid=jane/harbour&amp;src=oembed"', $page);
        $this->assertSame(1, substr_count($page, 'rel="stylesheet" href="/!/loreport/books.css'), 'The stylesheet once.');

        $only = $this->antlers('{{ loreport:book_page slug="first-light" sections="boards" }}');
        $this->assertStringContainsString('loreport-boards', $only);
        $this->assertStringNotContainsString('Praise for', $only);

        $this->assertSame('', trim($this->antlers('{{ loreport:mood_boards book="second-tide" }}')));
        $this->assertStringContainsString('Harbour town', $this->antlers('{{ loreport:mood_boards book="first-light" }}'));
    }

    public function test_turning_books_on_and_off_in_the_settings(): void
    {
        $this->settings(['books_enabled' => true, 'books_pen_name' => self::PEN]);
        $this->app->terminate();
        $this->forgetTerminating();
        $this->app->forgetScopedInstances();

        $this->assertTrue(app(BookWebhook::class)->registered());
        $this->assertCount(3, app(Books::class)->books());

        $this->settings(['books_enabled' => false]);
        $this->app->terminate();
        $this->forgetTerminating();
        $this->app->forgetScopedInstances();
        $this->assertFalse(is_file(Books::path()));
        $this->assertFalse(is_file(BookWebhook::path()));
        $this->assertNotEmpty(Http::recorded(fn ($r) => $r->method() === 'DELETE' && str_contains($r->url(), '/api/v1/webhooks/01jmhook000000000000000001')));
    }

    public function test_the_control_panel_shows_books_and_syncs(): void
    {
        $this->fakeLorePort();
        $this->actingAs(User::make()->email('author@example.com')->makeSuper()->save());

        $this->get(cp_route('loreport.index'))->assertOk()->assertSee('turn on &quot;Show my books&quot;', false);

        $this->settings(['books_enabled' => true]);
        $this->forgetTerminating();
        $this->post(cp_route('loreport.books.sync'))->assertRedirect()->assertSessionHas('loreport_success', 'Synced 5 books and 1 series from LorePort.');
        $this->get(cp_route('loreport.index'))->assertOk()->assertSee('5 books and 1 series from LorePort')->assertSee('loreport:book_page');

        // An editor without the LorePort permission can't sync.
        $this->actingAs(User::make()->email('editor@example.com')->save());
        $this->assertContains($this->post(cp_route('loreport.books.sync'))->status(), [302, 403]);
        $this->assertSame(5, app(Books::class)->state()['books']);
    }

    public function test_the_sync_command(): void
    {
        $this->artisan('loreport:books')->expectsOutputToContain('Books is turned off')->assertSuccessful();
        $this->turnOn();
        $this->artisan('loreport:books')->expectsOutputToContain('Synced 4 books and 1 series')->assertSuccessful();
        $this->assertTrue(app(BookWebhook::class)->registered());
    }
}
