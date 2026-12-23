<?php

namespace LorePort\Statamic\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use LorePort\Statamic\Signups\FormToken;
use LorePort\Statamic\Signups\RetryQueue;
use LorePort\Statamic\Tests\TestCase;

class SignupFormTest extends TestCase
{
    private function signup(array $fields = [], bool $json = true, array $headers = [])
    {
        $fields += [
            'loreport_form' => 'loreport-signup-1',
            'loreport_token' => FormToken::make('list_fantasy', now()->getTimestamp() - 10),
            'loreport_email' => 'reader@example.com',
            'loreport_name' => 'Sam',
            'loreport_source' => '/books/starling',
            'loreport_consent' => '1',
        ];

        return $json
            ? $this->postJson('/!/loreport/signup', $fields, $headers)
            : $this->post('/!/loreport/signup', $fields, $headers);
    }

    public function test_the_tag_renders_a_form_for_the_default_list(): void
    {
        $this->fakeLorePort();
        $this->settings(['default_list' => 'list_fantasy']);

        $html = $this->antlers('{{ loreport:form title="Get the next chapter first" layout="inline" style="plain" }}');

        $this->assertStringContainsString('loreport-signup--inline', $html);
        $this->assertStringContainsString('loreport-signup--plain', $html);
        $this->assertStringContainsString('Get the next chapter first', $html);
        $this->assertStringContainsString('Yes, email me about new books.', $html, 'The list\'s consent statement is shown.');
        $this->assertStringContainsString('action="/!/loreport/signup"', $html, 'A path, so it works behind any proxy.');
        $this->assertStringContainsString('/!/loreport/form.css?v=', $html);
        $this->assertMatchesRegularExpression('/name="loreport_token" value="([^"]+)"/', $html);
        preg_match('/name="loreport_token" value="([^"]+)"/', $html, $m);
        $this->assertSame('list_fantasy', FormToken::read(html_entity_decode($m[1]))['list_id']);

        // A second form on the page gets its own ID and doesn't repeat the stylesheet.
        $second = $this->antlers('{{ loreport:form list="list_arc" name="false" }}');
        $this->assertStringContainsString('id="loreport-signup-2"', $second);
        $this->assertStringNotContainsString('form.css', $second);
        $this->assertStringNotContainsString('loreport_name', $second);
    }

    public function test_the_tag_pair_gives_custom_markup_what_it_needs(): void
    {
        $this->fakeLorePort();

        $html = $this->antlers('{{ loreport:form list="list_fantasy" }}<form action="{{ action }}">{{ fields }}<input name="{{ email_field }}"><small>{{ consent }}</small></form>{{ /loreport:form }}');

        $this->assertStringContainsString('action="/!/loreport/signup"', $html);
        $this->assertStringContainsString('name="loreport_token"', $html);
        $this->assertStringContainsString('name="loreport_website"', $html);
        $this->assertStringContainsString('<input name="loreport_email">', $html);
        $this->assertStringContainsString('Yes, email me about new books.', $html);
        $this->assertStringNotContainsString('loreport-signup__form', $html, 'No built-in markup.');
    }

    public function test_without_a_key_or_list_visitors_see_nothing(): void
    {
        config(['loreport.api_key' => null]);
        $this->assertSame('', trim($this->antlers('{{ loreport:form list="list_fantasy" }}')));

        config(['loreport.api_key' => 'lp_test']);
        $this->assertSame('', trim($this->antlers('{{ loreport:form }}')), 'No default list chosen yet.');
    }

    public function test_a_signup_is_sent_with_the_readers_consent_details(): void
    {
        $this->fakeLorePort();

        $this->signup([], true, ['User-Agent' => 'Reader Browser', 'REMOTE_ADDR' => '203.0.113.7'])
            ->assertOk()
            ->assertJson(['status' => 'pending', 'message' => 'Almost done: check your inbox and click the link to confirm.']);

        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://loreport.test/api/v1/signups'
                && $request->hasHeader('Authorization', 'Bearer lp_test')
                && $request['email'] === 'reader@example.com'
                && $request['name'] === 'Sam'
                && $request['list_id'] === 'list_fantasy'
                && $request['user_agent'] === 'Reader Browser'
                && $request['source'] === 'statamic:form:/books/starling'
                && $request['consent_text'] === 'Yes, email me about new books.';
        });
    }

    public function test_tags_from_the_tag_and_settings_go_with_the_signup(): void
    {
        $this->fakeLorePort();
        $this->settings(['default_list' => 'list_fantasy', 'signup_tags' => ['Website']]);

        $html = $this->antlers('{{ loreport:form :tags="book_tags" }}', ['book_tags' => ['Starling page', 'website', 'Bad|name, split']]);
        preg_match('/name="loreport_token" value="([^"]+)"/', $html, $m);
        $token = FormToken::read(html_entity_decode($m[1]));
        $this->assertSame(['Starling page', 'website', 'Bad name split'], $token['tags']);

        $this->travel(5)->seconds();
        $this->signup(['loreport_token' => html_entity_decode($m[1])])->assertOk();
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/signups')
            && $request['tags'] === ['Starling page', 'website', 'Bad name split']);

        // A string works too, and the tag pair carries them in its token.
        $pair = $this->antlers('{{ loreport:form tags="Book 2, Book 2 " }}{{ fields }}{{ /loreport:form }}');
        preg_match('/name="loreport_token" value="([^"]+)"/', $pair, $m);
        $this->assertSame(['Book 2'], FormToken::read(html_entity_decode($m[1]))['tags']);

        // Without the form's own tags, the site's are still sent.
        $this->signup(['loreport_email' => 'other@example.com'])->assertOk();
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/signups') && $request['email'] === 'other@example.com' && $request['tags'] === ['Website']);
    }

    public function test_tags_cant_be_changed_by_the_reader(): void
    {
        $this->fakeLorePort();
        $token = FormToken::make('list_fantasy', now()->getTimestamp() - 10, ['Starling page']);
        [, $signature] = explode('.', $token);
        $forged = rtrim(strtr(base64_encode('list_fantasy|'.(now()->getTimestamp() - 10).'|Free money'), '+/', '-_'), '=').'.'.$signature;

        $this->signup(['loreport_token' => $forged, 'tags' => ['Hacked']])->assertStatus(400);
        $this->signup(['loreport_token' => $token, 'tags' => ['Hacked'], 'loreport_tags' => 'Hacked'])->assertOk();
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/signups') && $request['tags'] === ['Starling page']);
        Http::assertNotSent(fn (Request $request) => in_array('Hacked', (array) ($request['tags'] ?? []), true) || in_array('Free money', (array) ($request['tags'] ?? []), true));
    }

    public function test_without_javascript_the_reader_returns_to_the_page_with_the_answer(): void
    {
        $this->fakeLorePort(['outcome' => 'subscribed']);

        $this->signup([], false, ['Referer' => 'http://localhost/books/starling?ref=home#top'])
            ->assertRedirect('/books/starling?ref=home&loreport_status=subscribed&loreport_form=loreport-signup-1#loreport-signup-1');

        // A referer on another site isn't followed.
        $this->signup(['loreport_email' => 'two@example.com'], false, ['Referer' => 'https://evil.example/'])
            ->assertRedirect('/?loreport_status=subscribed&loreport_form=loreport-signup-1#loreport-signup-1');

        // Behind a proxy the request's host is the container's, but APP_URL's host is the site's.
        config(['app.url' => 'https://author.example']);
        $this->signup(['loreport_email' => 'three@example.com'], false, ['Referer' => 'https://author.example/news'])
            ->assertRedirect('/news?loreport_status=subscribed&loreport_form=loreport-signup-1#loreport-signup-1');
    }

    public function test_the_answer_shows_on_the_page_after_a_plain_post(): void
    {
        $this->fakeLorePort();
        $this->settings(['default_list' => 'list_fantasy']);
        $this->app['request']->query->set('loreport_form', 'loreport-signup-1');
        $this->app['request']->query->set('loreport_status', 'pending');

        $html = $this->antlers('{{ loreport:form }}');

        $this->assertStringContainsString('is-done', $html);
        $this->assertStringContainsString('loreport-signup__message is-good', $html);
        $this->assertStringContainsString('Almost done', $html);
    }

    public function test_with_custom_markup_the_answer_shows_only_in_the_form_that_was_sent(): void
    {
        $this->fakeLorePort();
        $this->app['request']->query->set('loreport_form', 'loreport-signup-2');
        $this->app['request']->query->set('loreport_status', 'pending');

        $pair = '{{ loreport:form list="list_fantasy" }}<form id="{{ id }}">{{ fields }}[{{ message }}]</form>{{ /loreport:form }}';
        $html = $this->antlers($pair.$pair);

        $this->assertStringContainsString('<form id="loreport-signup-1"><input type="hidden" name="loreport_form" value="loreport-signup-1">', $html);
        $this->assertSame(1, substr_count($html, 'Almost done'), 'Only the second form, the one that was sent.');
        $this->assertMatchesRegularExpression('/id="loreport-signup-2">.*\[Almost done/s', $html);
    }

    public function test_bots_get_a_thank_you_and_nothing_is_sent(): void
    {
        $this->fakeLorePort();

        // The hidden field filled in.
        $this->signup(['loreport_website' => 'http://spam.example'])->assertOk()->assertJson(['status' => 'subscribed']);
        // Sent less than two seconds after the page was shown.
        $this->signup(['loreport_token' => FormToken::make('list_fantasy')])->assertOk()->assertJson(['status' => 'subscribed']);

        Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/signups'));
    }

    public function test_a_forged_token_or_swapped_list_is_refused(): void
    {
        $this->fakeLorePort();
        $token = FormToken::make('list_fantasy', now()->getTimestamp() - 10);
        [$payload, $signature] = explode('.', $token);
        $swapped = rtrim(strtr(base64_encode('list_arc|'.(now()->getTimestamp() - 10)), '+/', '-_'), '=').'.'.$signature;

        $this->signup(['loreport_token' => $swapped])->assertStatus(400)->assertJson(['status' => 'expired']);
        $this->signup(['loreport_token' => 'nonsense'])->assertStatus(400);

        Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/signups'));
    }

    public function test_bad_addresses_and_blocked_addresses(): void
    {
        $this->fakeLorePort();
        $this->signup(['loreport_email' => 'not an email'])->assertStatus(400)->assertJson(['status' => 'invalid']);

        $this->fakeLorePort(['error' => ['code' => 'validation_failed', 'message' => 'Blocked', 'fields' => ['email' => ['Blocked']]]], 422);
        $this->signup()->assertStatus(400)->assertJson(['status' => 'refused']);
    }

    public function test_the_consent_box_must_be_ticked(): void
    {
        $this->fakeLorePort();
        $this->settings(['default_list' => 'list_arc']);

        $html = $this->antlers('{{ loreport:form }}');
        $this->assertMatchesRegularExpression('/<input type="checkbox" name="loreport_consent" value="1" required>\s*<span>Yes, email me news and updates from /', $html, 'A list without its own statement gets a plain one.');

        $this->signup(['loreport_consent' => ''])->assertStatus(400)->assertJson(['status' => 'consent']);
        Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/signups'));
    }

    public function test_one_address_can_only_sign_up_a_few_times_in_ten_minutes(): void
    {
        $this->fakeLorePort();
        config(['loreport.signups_per_ip' => 2]);

        $this->signup(['loreport_email' => 'a@example.com'])->assertOk();
        $this->signup(['loreport_email' => 'b@example.com'])->assertOk();
        $this->signup(['loreport_email' => 'c@example.com'])->assertStatus(400)->assertJson(['status' => 'limited']);
    }

    public function test_signups_wait_and_are_retried_when_lorePort_is_down(): void
    {
        $this->fakeLorePort(503);

        $this->signup()->assertOk()->assertJson(['status' => 'queued']);
        $queue = app(RetryQueue::class);
        $this->assertSame(1, $queue->count());

        // Not due yet: nothing is sent.
        $this->artisan('loreport:retry')->expectsOutputToContain('Sent 0, still waiting 1')->assertSuccessful();

        // Five minutes later LorePort is back.
        $this->travel(6)->minutes();
        $this->fakeLorePort();
        $this->artisan('loreport:retry')->expectsOutputToContain('Sent 1, still waiting 0')->assertSuccessful();
        $this->assertSame(0, $queue->count());

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/signups') && $request['email'] === 'reader@example.com');
    }

    public function test_a_waiting_signup_is_dropped_after_a_week(): void
    {
        $this->fakeLorePort(503);
        $this->signup()->assertJson(['status' => 'queued']);

        $this->travel(8)->days();
        $this->artisan('loreport:retry')->expectsOutputToContain('given up 1')->assertSuccessful();
        $this->assertSame(0, app(RetryQueue::class)->count());
    }

    public function test_a_form_shown_over_a_month_ago_asks_for_a_reload(): void
    {
        $this->fakeLorePort();

        $this->signup(['loreport_token' => FormToken::make('list_fantasy', now()->subDays(29)->getTimestamp())])->assertOk();
        $this->signup(['loreport_email' => 'b@example.com', 'loreport_token' => FormToken::make('list_fantasy', now()->subDays(31)->getTimestamp())])
            ->assertStatus(400)->assertJson(['status' => 'expired']);
        Http::assertSentCount(2); // the lists, and one signup
    }

    public function test_turnstile_stops_bots_when_its_keys_are_set(): void
    {
        $verdict = ['success' => true];
        $cloudflareDown = false;
        Http::fake(['challenges.cloudflare.com/*' => function () use (&$verdict, &$cloudflareDown) {
            return $cloudflareDown ? Http::response('', 503) : Http::response($verdict);
        }]);
        $this->fakeLorePort();
        $this->settings(['default_list' => 'list_fantasy']);

        // Off without keys: no widget, nothing asked.
        $this->assertStringNotContainsString('cf-turnstile', $this->antlers('{{ loreport:form }}'));
        $this->signup()->assertOk();
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'challenges.cloudflare.com'));

        config(['loreport.turnstile' => ['site_key' => '1x00000000000000000000AA', 'secret' => 'test-secret']]);
        $this->app->forgetScopedInstances();
        $html = $this->antlers('{{ loreport:form }}');
        $this->assertStringContainsString('class="loreport-signup__turnstile cf-turnstile" data-sitekey="1x00000000000000000000AA"', $html);
        $this->assertStringContainsString('challenges.cloudflare.com/turnstile/v0/api.js', $html);
        $this->assertStringContainsString('cf-turnstile', $this->antlers('{{ loreport:form }}{{ fields }}{{ /loreport:form }}'), 'Custom markup gets it in {{ fields }}.');

        // No answer, or a failed one: refused, and nothing reaches LorePort.
        $this->signup(['loreport_email' => 'a@readers.test'])->assertStatus(400)->assertJson(['status' => 'robot']);
        $verdict = ['success' => false, 'error-codes' => ['invalid-input-response']];
        $this->signup(['loreport_email' => 'b@readers.test', 'cf-turnstile-response' => 'bad'])->assertStatus(400)->assertJson(['status' => 'robot']);
        Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/signups') && in_array($request['email'], ['a@readers.test', 'b@readers.test'], true));

        // A good answer goes through, checked with the secret and the reader's IP.
        $verdict = ['success' => true];
        $this->signup(['loreport_email' => 'c@readers.test', 'cf-turnstile-response' => 'good'])->assertOk();
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'siteverify') && $request['secret'] === 'test-secret' && $request['response'] === 'good' && $request['remoteip'] === '127.0.0.1');
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/signups') && $request['email'] === 'c@readers.test');

        // Cloudflare down: readers aren't all turned away (the limits still apply).
        $cloudflareDown = true;
        $this->signup(['loreport_email' => 'd@readers.test', 'cf-turnstile-response' => 'any'])->assertOk();
    }

    public function test_settings_are_read_on_statamic_versions_that_look_for_the_wrong_file(): void
    {
        $this->fakeLorePort();
        $this->settings(['default_list' => 'list_fantasy', 'popup_title' => 'Join the Signal']);

        // Statamic before 6.34 looked for resources/addons/statamic.yaml and found nothing.
        $real = app(\Statamic\Contracts\Addons\SettingsRepository::class);
        $this->app->instance(\Statamic\Contracts\Addons\SettingsRepository::class, new class($real) extends \Statamic\Addons\FileSettingsRepository
        {
            public function __construct(private $real) {}

            public function find(string $addon): ?\Statamic\Contracts\Addons\Settings
            {
                return null;
            }
        });

        $this->assertSame('list_fantasy', \LorePort\Statamic\Settings::defaultList());
        $this->assertSame('Join the Signal', \LorePort\Statamic\Settings::get('popup_title'));
        $this->assertSame('fallback', \LorePort\Statamic\Settings::get('not_set', 'fallback'));
        $this->assertStringContainsString('aria-label="Join the Signal"', $this->antlers('{{ loreport:popup }}'));
    }

    public function test_a_form_on_an_old_cached_page_gets_a_fresh_token(): void
    {
        $this->fakeLorePort();
        // Statamic's half cache keeps a page until its content changes: this form was made 90 days ago.
        $old = FormToken::make('list_fantasy', now()->subDays(90)->getTimestamp(), ['Signal']);
        $this->assertNull(FormToken::read($old));

        $fresh = $this->postJson('/!/loreport/token', ['loreport_token' => $old])
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json('token');
        $read = FormToken::read($fresh);
        $this->assertSame(['list_fantasy', ['Signal']], [$read['list_id'], $read['tags']], 'Same list and tags.');

        // Sent straight away with the new token: not taken for a bot.
        $this->signup(['loreport_token' => $fresh])->assertOk()->assertJson(['status' => 'pending']);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/signups') && $request['tags'] === ['Signal']);

        // Only a token this site signed can be renewed.
        $this->postJson('/!/loreport/token', ['loreport_token' => substr($old, 0, -2).'xx'])->assertStatus(422)->assertJson(['token' => null]);
        $this->postJson('/!/loreport/token', [])->assertStatus(422);
    }

    public function test_the_whole_site_has_a_limit_an_hour(): void
    {
        $this->fakeLorePort();
        config(['loreport.signups_per_ip' => 100, 'loreport.signups_per_hour' => 2]);

        foreach (['198.51.100.1', '198.51.100.2'] as $i => $ip) {
            $this->withServerVariables(['REMOTE_ADDR' => $ip])->signup(['loreport_email' => "r{$i}@example.com"])->assertOk();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.3'])->signup(['loreport_email' => 'r3@example.com'])
            ->assertStatus(400)->assertJson(['status' => 'limited']);

        $this->travel(61)->minutes();
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.3'])->signup(['loreport_email' => 'r3@example.com'])->assertOk();
    }

    public function test_the_same_address_again_isnt_sent_twice(): void
    {
        $this->fakeLorePort(['outcome' => 'subscribed']);

        $this->signup()->assertJson(['status' => 'subscribed']);
        $this->signup(['loreport_email' => 'Reader@Example.com'])->assertJson(['status' => 'subscribed']);

        $this->assertCount(1, Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/signups')));
    }

    public function test_waiting_signups_are_encrypted_and_dropped_after_a_week_without_the_scheduler(): void
    {
        $this->fakeLorePort(503);
        $this->signup()->assertJson(['status' => 'queued']);
        $queue = app(RetryQueue::class);

        $this->assertStringNotContainsString('reader@example.com', (string) file_get_contents($queue->path()));
        $this->assertSame('reader@example.com', $queue->all()[0]['signup']['email']);

        $this->travel(8)->days();
        $this->assertSame(0, $queue->count(), 'Gone when read, whether or not loreport:retry ran.');
    }

    public function test_a_full_queue_turns_new_signups_away_rather_than_dropping_earlier_ones(): void
    {
        $queue = new RetryQueue(storage_path('framework/testing/full-queue.json'));
        @unlink($queue->path());
        $first = new \ReflectionClassConstant(RetryQueue::class, 'LIMIT');
        for ($i = 0; $i < $first->getValue(); $i++) {
            $queue->push(['email' => "r{$i}@example.com", 'list_id' => 'list_fantasy']);
        }

        $this->assertFalse($queue->push(['email' => 'late@example.com', 'list_id' => 'list_fantasy']));
        $this->assertSame('r0@example.com', $queue->all()[0]['signup']['email']);
        @unlink($queue->path());
    }

    public function test_a_signup_for_a_deleted_list_isnt_retried(): void
    {
        $this->fakeLorePort(503);
        $this->signup()->assertJson(['status' => 'queued']);

        $this->travel(6)->minutes();
        $this->fakeLorePort(404);
        $this->artisan('loreport:retry')->assertSuccessful();
        $this->assertSame(0, app(RetryQueue::class)->count());
    }

    public function test_when_lorePort_is_down_pages_dont_keep_asking_for_the_lists(): void
    {
        Http::fake(['loreport.test/api/v1/lists' => Http::response(['error' => ['message' => 'Down']], 503)]);
        $this->settings(['default_list' => 'list_fantasy']);

        $this->antlers('{{ loreport:form }}');
        $this->antlers('{{ loreport:form }}');
        $this->antlers('{{ loreport:form }}');

        $this->assertCount(1, Http::recorded(fn (Request $request) => str_ends_with($request->url(), '/lists')));
    }

    public function test_the_stylesheet_and_script_are_served(): void
    {
        $this->get('/!/loreport/form.css')->assertOk()->assertHeader('Content-Type', 'text/css; charset=utf-8');
        $this->get('/!/loreport/form.js')->assertOk();
        $this->get('/!/loreport/composer.json')->assertNotFound();
    }
}
