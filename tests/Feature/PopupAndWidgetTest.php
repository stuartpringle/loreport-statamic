<?php

namespace LorePort\Statamic\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use LorePort\Statamic\Tests\TestCase;
use LorePort\Statamic\Widgets\LorePortWidget;
use Statamic\Facades\Role;
use Statamic\Facades\User;

class PopupAndWidgetTest extends TestCase
{
    private array $people = [
        ['id' => 'sub_1', 'email' => 'sam@example.com', 'name' => 'Sam {{ config:app.key }}', 'tags' => ['ARC reader'], 'newsletters_opened' => 3, 'link_clicks' => 1, 'created_at' => '2026-11-13T10:00:00Z',
            'lists' => [['list_id' => 'list_fantasy', 'status' => 'subscribed', 'consent_source' => 'form', 'consented_at' => '2026-11-13T10:00:00Z', 'confirmed_at' => '2026-11-13T10:01:00Z', 'unsubscribed_at' => null]]],
        ['id' => 'sub_2', 'email' => 'kit@example.com', 'name' => null, 'tags' => [], 'newsletters_opened' => 0, 'link_clicks' => 0, 'created_at' => '2026-11-12T10:00:00Z',
            'lists' => [['list_id' => 'list_arc', 'status' => 'pending', 'consent_source' => 'api', 'consented_at' => '2026-11-12T10:00:00Z', 'confirmed_at' => null, 'unsubscribed_at' => null]]],
    ];

    private function fakeSubscribers(): void
    {
        Http::fake(function (Request $request) {
            $path = parse_url($request->url(), PHP_URL_PATH);

            return match (true) {
                $path === '/api/v1/lists' => Http::response(['data' => $this->lists]),
                $path === '/api/v1/me' => Http::response(['data' => ['account' => ['name' => 'Ada'], 'key' => ['abilities' => []]]]),
                str_starts_with($path, '/api/v1/lists/') => Http::response(['data' => ['counts' => ['subscribed' => 10, 'pending' => 2, 'unsubscribed' => 1]]]),
                $path === '/api/v1/subscribers' && $request->method() === 'GET' => Http::response(['data' => $this->people, 'meta' => ['page' => 1, 'per_page' => 25, 'total' => 2, 'has_more' => false]]),
                $path === '/api/v1/subscribers' && $request->method() === 'POST' => Http::response(['outcome' => 'subscribed', 'data' => $this->people[0]], 201),
                $path === '/api/v1/signups' => Http::response(['outcome' => 'pending_confirmation'], 201),
                $path === '/api/v1/subscribers/sub_1' && $request->method() === 'GET' => Http::response(['data' => $this->people[0]]),
                str_starts_with($path, '/api/v1/subscribers/sub_1') => Http::response(['data' => $this->people[0]]),
                default => Http::response(['data' => []]),
            };
        });
    }

    private function author(): void
    {
        $this->actingAs(User::make()->email('author@example.com')->makeSuper()->save());
    }

    public function test_the_popup_and_its_button(): void
    {
        $this->fakeLorePort();
        $this->settings(['default_list' => 'list_fantasy']);

        $html = $this->antlers('{{ loreport:popup_button text="Join the Signal" }} {{ loreport:popup title="Join the newsletter" delay="20" }}');

        $this->assertStringContainsString('<button type="button" class="loreport-popup-button" data-loreport-open="">Join the Signal</button>', $html);
        $this->assertStringContainsString('<dialog id="loreport-popup" class="loreport-popup" aria-label="Join the newsletter" data-loreport-delay="20">', $html);
        $this->assertStringContainsString('data-loreport-close', $html);
        $this->assertStringContainsString('loreport-signup--plain', $html, 'No card inside the popup.');
        $this->assertStringContainsString('name="loreport_consent"', $html);

        // Without parameters, the popup takes its heading and delay from Settings.
        $this->settings(['default_list' => 'list_fantasy', 'popup_title' => 'Get chapter one free', 'popup_delay' => 15]);
        $this->app->forgetScopedInstances();
        $fromSettings = $this->antlers('{{ loreport:popup id="from-settings" }}');
        $this->assertStringContainsString('aria-label="Get chapter one free" data-loreport-delay="15"', $fromSettings);

        $custom = $this->antlers('{{ loreport:popup_button class="btn btn-blue" popup="books" }}<strong>Books</strong>{{ /loreport:popup_button }}');
        $this->assertStringContainsString('<button type="button" class="btn btn-blue" data-loreport-open="books"><strong>Books</strong></button>', $custom);
    }

    public function test_the_dashboard_widget_shows_totals_and_newest_subscribers(): void
    {
        $this->fakeSubscribers();
        $this->author();

        $widget = new LorePortWidget;
        $widget->setConfig(['count' => 8]);
        $html = (string) $widget->html()->render();

        $this->assertStringContainsString('20', $html, 'Subscribed across both lists.');
        $this->assertStringContainsString('sam@example.com', $html);
        $this->assertStringContainsString('Fantasy readers', $html);
        $this->assertStringContainsString('Awaiting confirmation', $html);
    }

    public function test_the_widget_remembers_that_the_key_cant_read_subscribers(): void
    {
        Http::fake(['loreport.test/api/v1/subscribers*' => Http::response(['error' => ['message' => 'Forbidden']], 403)]);

        $stats = app(\LorePort\Statamic\Stats::class);
        $this->assertNull($stats->recentSubscribers());
        $this->assertNull($stats->recentSubscribers());

        $this->assertCount(1, Http::recorded(fn ($request) => str_contains($request->url(), '/subscribers')), 'Asked once, not on every dashboard view.');
    }
}
