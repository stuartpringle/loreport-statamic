<?php

namespace LorePort\Statamic\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use LorePort\Statamic\Books\Books;
use LorePort\Statamic\Books\BooksChanged;
use LorePort\Statamic\Books\BookSync;
use LorePort\Statamic\Books\BookWebhook;
use LorePort\Statamic\Books\PressKit;
use LorePort\Statamic\Books\Progress;
use LorePort\Statamic\Tests\TestCase;

/** Writing progress and the press kit: copies kept beside the books, shown by {{ loreport:progress }} and {{ loreport:press_kit }}. */
class ProgressAndPressKitTest extends TestCase
{
    private const PEN = '01jbpen0000000000000000001';

    private const OTHER_PEN = '01jbpen0000000000000000002';

    private const DRAFTING = '01jkbook000000000000000001';

    private const EDITING = '01jkbook000000000000000002';

    /** What GET /progress answers: [status, body]. */
    private array $progressAnswer;

    /** What GET /press-kits answers: [status, body]. */
    private array $kitAnswer;

    private array $requests = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'https://author.test']);
        app(Books::class)->clear();
        @unlink(BookWebhook::path());

        $this->progressAnswer = [200, [
            'data' => [
                [
                    'book_id' => self::DRAFTING, 'pen_name_id' => self::PEN, 'title' => 'The Ember Crown', 'line' => '62% drafted', 'percent' => 62,
                    'stage' => 'drafting', 'stage_label' => 'Being written', 'words' => 55800, 'word_goal' => 90000,
                    'url' => 'https://loreport.test/k4m9/jane/the-ember-crown', 'cover_url' => null,
                    'event_line' => 'Being written for 50K November 2027: 32,000 words',
                ],
                [
                    'book_id' => self::EDITING, 'pen_name_id' => self::PEN, 'title' => 'Ash & <b>Bone</b>', 'line' => 'In editing', 'percent' => null,
                    'stage' => 'editing', 'stage_label' => 'In editing', 'words' => 0, 'word_goal' => null,
                    'url' => null, 'cover_url' => null, 'event_line' => null,
                ],
                ['book_id' => 'not-an-id', 'title' => 'Bad'],
            ],
            'events' => [
                [
                    'title' => '50K November 2027', 'heading' => 'My 50K November 2027', 'line' => '32,000 of 50,000 words', 'percent' => 64,
                    'words' => 32000, 'goal' => 50000, 'starts_on' => '2027-11-01', 'ends_on' => '2027-11-30', 'won' => false,
                    'book_id' => self::DRAFTING, 'book_title' => 'The Ember Crown',
                ],
            ],
        ]];
        $this->kitAnswer = [200, ['data' => [$this->kit()]]];

        $book = fn (string $id, string $title, string $slug, string $status) => [
            'id' => $id, 'pen_name_id' => self::PEN, 'title' => $title, 'slug' => $slug, 'status' => $status,
            'release_date' => '2027-03-17', 'page_published' => true, 'url' => 'https://loreport.test/k4m9/jane/'.$slug, 'updated_at' => '2026-12-01T10:00:00Z',
        ];

        Http::fake(function (Request $request) use ($book) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            $this->requests[] = $request->method().' '.$path.'?'.parse_url($request->url(), PHP_URL_QUERY);

            return match ($path) {
                '/api/v1/progress' => Http::response($this->progressAnswer[1], $this->progressAnswer[0]),
                '/api/v1/press-kits' => Http::response($this->kitAnswer[1], $this->kitAnswer[0]),
                '/api/v1/books' => Http::response(['data' => [
                    $book(self::DRAFTING, 'The Ember Crown', 'the-ember-crown', 'draft'),
                    $book(self::EDITING, 'Ash and Bone', 'ash-and-bone', 'ready'),
                ], 'meta' => ['has_more' => false]]),
                '/api/v1/series' => Http::response(['data' => [], 'meta' => ['has_more' => false]]),
                '/api/v1/webhooks' => Http::response(['data' => ['id' => '01jmhook000000000000000001', 'url' => 'x', 'secret' => 'whsec_test']], 201),
                '/api/v1/lists' => Http::response(['data' => $this->lists]),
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

    private function kit(array $extra = []): array
    {
        return $extra + [
            'pen_name_id' => self::PEN, 'source' => 'loreport', 'url' => 'https://loreport.test/k4m9/jane/press', 'public' => true,
            'bios' => ['line' => 'Jane Doe writes cozy horror.', 'short' => "Jane writes \"cozy\" horror.\nShe lives by the sea.", 'long' => ''],
            'pronunciation' => 'JANE DOH', 'pronouns' => 'she/her', 'based_in' => 'Vancouver Island', 'genres' => '<i>Cozy horror</i>',
            'photos' => [['url' => 'https://loreport.test/img/jane.jpg', 'credit' => 'Photo: Lee Marsh'], ['url' => 'http://insecure.test/x.jpg', 'credit' => ''], ['url' => 'javascript:alert(1)']],
            'books' => [[
                'id' => self::EDITING, 'title' => 'The Ember Crown', 'series' => 'Book 1 of The Ember Saga', 'release_date' => '2027-03-17',
                'pitch' => 'A crown that burns.', 'blurb' => 'Plain.', 'blurb_html' => '<p>She <em>burns</em>.<script>alert(1)</script></p>',
                'comps' => 'Fourth Wing meets The Night Circus', 'content_notes' => 'Grief',
                'cover_url' => 'https://loreport.test/img/cover.jpg', 'isbns' => [['format' => 'paperback', 'label' => 'Paperback', 'isbn' => '9781234567897']],
                'praise' => [['quote' => 'Glorious.', 'by' => 'A Reviewer', 'url' => '']], 'url' => 'https://loreport.test/k4m9/jane/the-ember-crown',
            ]],
            'topics' => ['Writing horror that comforts', 'Bad <script>x</script>'],
            'questions' => ['Why the sea?'],
            'appearances' => ['Cozy Crime Podcast, ep. 112 https://podcast.test/112.', 'Sneaky "https://evil.test/a" onclick=x'],
            'contact' => ['label' => 'Publicity', 'email' => 'press@example.com'],
            'numbers' => ['readers' => 4200, 'open_rate' => 52],
            'download_url' => 'https://loreport.test/k4m9/jane/press/download', 'sheet_url' => 'https://loreport.test/k4m9/jane/press/sheet',
            'updated_at' => '2026-12-22T18:00:00Z',
        ];
    }

    private function turnOn(?string $penName = self::PEN): void
    {
        $this->settings(['books_enabled' => true, 'books_pen_name' => $penName]);
        $this->app->forgetScopedInstances();
        (new \ReflectionProperty($this->app, 'terminatingCallbacks'))->setValue($this->app, []);
    }

    /** As on a reader's page: not the console, so refreshes wait until after the page. */
    private function asReader(): void
    {
        (new \ReflectionProperty($this->app, 'isRunningInConsole'))->setValue($this->app, false);
    }

    private function asked(string $what): int
    {
        return count(array_filter($this->requests, fn ($r) => str_contains($r, '/api/v1/'.$what)));
    }

    public function test_the_progress_bars(): void
    {
        $this->turnOn();
        app(BookSync::class)->sync();

        $html = $this->antlers('{{ loreport:progress }}');
        $this->assertStringContainsString('pen_name='.self::PEN, implode("\n", $this->requests));
        $this->assertStringContainsString('<link rel="stylesheet" href="/!/loreport/books.css?v=', $html);
        $this->assertStringContainsString('aria-valuenow="62"', $html);
        $this->assertStringContainsString('style="width: 62%"', $html);
        $this->assertStringContainsString('62% drafted', $html);
        $this->assertStringContainsString('Being written for 50K November 2027: 32,000 words', $html);
        $this->assertStringContainsString('My 50K November 2027', $html);
        $this->assertStringContainsString('Ash &amp; Bone', $html, 'Plain text, escaped.');
        $this->assertStringNotContainsString('<b>', $html);
        $this->assertSame(1, substr_count($html, 'role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="62"'), 'No bar without a word goal.');
        $this->assertStringNotContainsString('words</span>', $html, 'No word count unless asked.');
        $this->assertStringNotContainsString('<a ', $html, 'No links by default.');

        $words = $this->antlers('{{ loreport:progress words="true" link="loreport" events="false" }}');
        $this->assertStringContainsString('55,800 of 90,000 words', $words);
        $this->assertStringContainsString('<a href="https://loreport.test/k4m9/jane/the-ember-crown">The Ember Crown</a>', $words);
        $this->assertStringNotContainsString('50K November', $words);

        // An address on this site only for books readers can see on it (the draft isn't linked).
        $own = $this->antlers('{{ loreport:progress link="/books/[slug]" }}');
        $this->assertStringContainsString('<a href="/books/ash-and-bone">', $own);
        $this->assertStringNotContainsString('/books/the-ember-crown', $own);

        // One book, by slug (a draft's too), with its events.
        $one = $this->antlers('{{ loreport:progress book="the-ember-crown" title="false" }}');
        $this->assertStringContainsString('62% drafted', $one);
        $this->assertStringContainsString('My 50K November 2027', $one);
        $this->assertStringNotContainsString('In editing', $one);
        $this->assertStringNotContainsString('loreport-progress__title">The Ember Crown', $one);
        $this->assertStringContainsString('In editing', $this->antlers('{{ loreport:progress book="'.self::EDITING.'" }}'));
        $this->assertStringNotContainsString('50K', $this->antlers('{{ loreport:progress book="'.self::EDITING.'" }}'));

        $pair = $this->antlers('{{ loreport:progress }}{{ books }}[{{ title }}:{{ percent }}:{{ stage }}]{{ /books }}{{ events }}<{{ heading }}>{{ /events }}{{ /loreport:progress }}');
        $this->assertSame('[The Ember Crown:62:drafting][Ash & Bone::editing]<My 50K November 2027>', trim($pair));

        $this->assertSame(1, $this->asked('progress'), 'Asked once, then the copy.');
    }

    public function test_nothing_shows_while_books_is_off(): void
    {
        $this->assertSame('', trim($this->antlers('{{ loreport:progress }}{{ loreport:press_kit }}')));
        $this->assertSame(0, $this->asked('progress') + $this->asked('press-kits'));

        $this->progressAnswer = [200, ['data' => [], 'events' => []]];
        $this->turnOn();
        $this->assertSame('', trim($this->antlers('{{ loreport:progress }}')), 'Nothing shared: nothing shown.');
    }

    public function test_readers_never_wait_and_the_last_good_copy_stays(): void
    {
        $this->turnOn();
        app(Progress::class)->refresh();
        $this->asReader();
        Event::fake([BooksChanged::class]);

        // Fresh: the copy, no request.
        $this->assertStringContainsString('62% drafted', $this->antlers('{{ loreport:progress }}'));
        $this->assertSame(1, $this->asked('progress'));

        // Stale: still the copy on the page, then refreshed once the page has been sent.
        $this->travel(61)->minutes();
        $this->progressAnswer[1]['data'][0]['line'] = '70% drafted';
        $this->assertStringContainsString('62% drafted', $this->antlers('{{ loreport:progress }}{{ loreport:progress }}'));
        $this->assertSame(1, $this->asked('progress'), 'Not while the page is made.');
        $this->app->terminate();
        $this->assertSame(2, $this->asked('progress'), 'Once, after the page.');
        Event::assertDispatched(BooksChanged::class);
        $this->app->forgetScopedInstances();
        $this->assertStringContainsString('70% drafted', $this->antlers('{{ loreport:progress }}'));

        // LorePort down: the last good copy stays, and it isn't asked again for five minutes.
        (new \ReflectionProperty($this->app, 'terminatingCallbacks'))->setValue($this->app, []);
        $this->travel(61)->minutes();
        $this->progressAnswer = [503, ['error' => ['message' => 'Down']]];
        $this->app->forgetScopedInstances();
        $this->antlers('{{ loreport:progress }}');
        $this->app->terminate();
        $this->assertSame(3, $this->asked('progress'));
        (new \ReflectionProperty($this->app, 'terminatingCallbacks'))->setValue($this->app, []);
        $this->app->forgetScopedInstances();
        $this->assertStringContainsString('70% drafted', $this->antlers('{{ loreport:progress }}'));
        $this->app->terminate();
        $this->assertSame(3, $this->asked('progress'));
        $this->assertSame('Down', app(Progress::class)->state()['error']);

        // A firewall's page isn't LorePort's answer either.
        $this->travel(6)->minutes();
        $this->progressAnswer = [200, ['html' => 'Checking your browser']];
        $this->assertFalse(app(Progress::class)->refresh());
        $this->assertStringContainsString('70% drafted', $this->antlers('{{ loreport:progress }}'));
    }

    public function test_an_unchanged_answer_leaves_cached_pages_alone(): void
    {
        $this->turnOn();
        app(Progress::class)->refresh();
        Event::fake([BooksChanged::class]);
        app(Progress::class)->refresh();
        app(PressKit::class)->refresh();
        app(PressKit::class)->refresh();
        Event::assertDispatchedTimes(BooksChanged::class, 1);
    }

    public function test_a_copy_for_another_pen_name_or_key_isnt_shown(): void
    {
        $this->turnOn();
        app(Progress::class)->refresh();
        $this->assertCount(2, app(Progress::class)->items());

        $this->turnOn(self::OTHER_PEN);
        $this->progressAnswer = [503, []];
        $this->assertSame([], app(Progress::class)->items());

        $this->turnOn();
        $this->assertCount(2, app(Progress::class)->items());
        config(['loreport.api_key' => 'lp_another_account']);
        $this->app->forgetScopedInstances();
        $this->assertSame([], app(Progress::class)->items());
    }

    public function test_the_press_kit(): void
    {
        $this->turnOn();

        $html = $this->antlers('{{ loreport:press_kit }}{{ loreport:press_kit }}');
        $this->assertStringContainsString('Say it JANE DOH · she/her · Vancouver Island · Cozy horror', $html);
        $this->assertStringContainsString('href="https://loreport.test/k4m9/jane/press/download"', $html);
        $this->assertStringContainsString('data-loreport-copy="Jane writes &quot;cozy&quot; horror.', $html);
        $this->assertStringContainsString('Jane writes &quot;cozy&quot; horror.<br>', $html);
        $this->assertStringContainsString('src="https://loreport.test/img/jane.jpg"', $html);
        $this->assertStringNotContainsString('insecure.test', $html);
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringContainsString('<p>She <em>burns</em>.</p>', $html);
        $this->assertStringContainsString('For fans of Fourth Wing meets The Night Circus', $html);
        $this->assertStringContainsString('ISBN: Paperback 9781234567897', $html);
        $this->assertStringContainsString('Bad x', $html);
        $this->assertStringNotContainsString('<script>x', $html);
        $this->assertStringNotContainsString('alert(1)', $html);
        $this->assertStringContainsString('ep. 112 <a href="https://podcast.test/112" rel="noopener">https://podcast.test/112</a>.', $html);
        $this->assertStringContainsString('Sneaky &quot;<a href="https://evil.test/a" rel="noopener">https://evil.test/a</a>&quot; onclick=x', $html);
        $this->assertStringContainsString('About 4,200 readers', $html);
        $this->assertStringContainsString('52% typical open rate', $html);
        $this->assertStringNotContainsString('press@example.com', $html, 'The address only as character references.');
        $this->assertStringContainsString(PressKit::obfuscate('press@example.com'), $html);
        $this->assertSame('press@example.com', html_entity_decode(PressKit::obfuscate('press@example.com')));
        $this->assertSame(1, substr_count($html, '<script>'), 'The Copy script once per page.');
        $this->assertSame(1, substr_count($html, 'rel="stylesheet"'), 'The stylesheet once per page.');

        $short = $this->antlers('{{ loreport:press_kit books="false" downloads="false" }}');
        $this->assertStringNotContainsString('The Ember Crown', $short);
        $this->assertStringNotContainsString('/press/download', $short);

        $pair = $this->antlers('{{ loreport:press_kit }}{{ bios }}[{{ label }}]{{ /bios }}{{ books }}{{ title }}{{ /books }}|{{ contact:label }}{{ /loreport:press_kit }}');
        $this->assertSame('[In one line][Short]The Ember Crown|Publicity', trim($pair));

        $this->assertSame(1, $this->asked('press-kits'));
    }

    public function test_a_press_kit_kept_elsewhere_is_a_link_and_none_is_nothing(): void
    {
        $this->turnOn();
        $this->kitAnswer = [200, ['data' => [$this->kit(['source' => 'own', 'url' => 'https://janedoe.test/press'])]]];
        $html = $this->antlers('{{ loreport:press_kit }}');
        $this->assertStringContainsString('<a href="https://janedoe.test/press">Press kit</a>', $html);
        $this->assertStringNotContainsString('Vancouver Island', $html);
        $this->assertStringNotContainsString('navigator.clipboard', $html);

        app(PressKit::class)->forget();
        $this->kitAnswer = [200, ['data' => []]];
        $this->app->forgetScopedInstances();
        $this->assertSame('', trim($this->antlers('{{ loreport:press_kit }}')));
    }

    public function test_the_refresh_command(): void
    {
        $this->artisan('loreport:progress')->expectsOutputToContain('Books is turned off')->assertSuccessful();
        $this->assertSame(0, $this->asked('progress'));

        $this->turnOn();
        $this->artisan('loreport:progress')->expectsOutputToContain('Press kit refreshed')->assertSuccessful();
        $this->artisan('loreport:progress')->doesntExpectOutputToContain('Press kit')->assertSuccessful();
        $this->assertSame([2, 1], [$this->asked('progress'), $this->asked('press-kits')], 'The press kit only every three hours.');
        $this->artisan('loreport:progress --force')->assertSuccessful();
        $this->assertSame(2, $this->asked('press-kits'));

        $this->progressAnswer = [403, ['error' => ['code' => 'missing_permission', 'message' => 'Nope']]];
        $this->artisan('loreport:progress')->expectsOutputToContain('books:read')->assertFailed();
    }

    public function test_turning_books_off_removes_the_copies(): void
    {
        $this->turnOn();
        app(Progress::class)->refresh();
        app(PressKit::class)->refresh();
        $this->assertFileExists(Progress::path());

        app(Books::class)->clear();
        $this->assertFileDoesNotExist(Progress::path());
        $this->assertFileDoesNotExist(PressKit::path());
    }

    public function test_the_tags_in_blade(): void
    {
        $this->turnOn();
        $dir = sys_get_temp_dir().'/loreport-statamic-views';
        @mkdir($dir, 0775, true);
        file_put_contents($dir.'/bprogress.blade.php', '<s:loreport:progress words="true" /><s:loreport:press_kit :books="false" />');
        \Illuminate\Support\Facades\View::addLocation($dir);

        $html = view('bprogress')->render();
        $this->assertStringContainsString('55,800 of 90,000 words', $html);
        $this->assertStringContainsString('loreport-press-kit', $html);
        $this->assertStringNotContainsString('Fourth Wing', $html);
    }
}
