<?php

namespace LorePort\Statamic\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use LorePort\Statamic\Tests\TestCase;
use LorePort\Statamic\Widgets\LorePortWidget;
use Statamic\Facades\Role;
use Statamic\Facades\User;

class PopupWidgetSubscribersTest extends TestCase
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

    public function test_the_subscribers_page_lists_and_filters_people(): void
    {
        $this->fakeSubscribers();
        $this->author();

        $this->get(cp_route('loreport.subscribers.index').'?search=sam&list=list_fantasy&status=subscribed')
            ->assertOk()
            ->assertSee('sam@example.com')
            ->assertSee('kit@example.com')
            ->assertSee('<div class="text-xs text-gray-600 dark:text-gray-400" v-pre>Sam {{ config:app.key }}</div>', false);

        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/subscribers?')
            && str_contains($request->url(), 'search=sam') && str_contains($request->url(), 'list=list_fantasy') && str_contains($request->url(), 'status=subscribed'));
    }

    public function test_one_persons_page(): void
    {
        $this->fakeSubscribers();
        $this->author();

        $this->get(cp_route('loreport.subscribers.show', 'sub_1'))
            ->assertOk()
            ->assertSee('Fantasy readers')
            ->assertSee('Signup form')
            ->assertSee('ARC reader');
    }

    public function test_adding_someone_needs_how_they_agreed_or_sends_a_confirmation(): void
    {
        $this->fakeSubscribers();
        $this->author();

        $this->from(cp_route('loreport.subscribers.index'))
            ->post(cp_route('loreport.subscribers.store'), ['email' => 'new@example.com', 'list' => 'list_fantasy', 'mode' => 'agreed'])
            ->assertSessionHasErrors('consent_text');

        $this->post(cp_route('loreport.subscribers.store'), ['email' => 'new@example.com', 'list' => 'list_fantasy', 'mode' => 'agreed', 'consent_text' => 'Toronto book fair'])
            ->assertSessionHas('loreport_success');
        Http::assertSent(fn (Request $request) => $request->method() === 'POST' && str_ends_with($request->url(), '/subscribers')
            && $request['consent'] === true && $request['consent_text'] === 'Toronto book fair');

        $this->post(cp_route('loreport.subscribers.store'), ['email' => 'other@example.com', 'list' => 'list_fantasy', 'mode' => 'confirm'])
            ->assertSessionHas('loreport_success', 'other@example.com has been sent a confirmation email.');
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/signups') && $request['email'] === 'other@example.com');
    }

    public function test_editing_tagging_and_unsubscribing(): void
    {
        $this->fakeSubscribers();
        $this->author();

        $this->post(cp_route('loreport.subscribers.update', 'sub_1'), ['email' => 'sam@new.example', 'name' => 'Sam'])->assertSessionHas('loreport_success');
        $this->post(cp_route('loreport.subscribers.tag', 'sub_1'), ['tag' => 'Street team'])->assertSessionHas('loreport_success');
        $this->post(cp_route('loreport.subscribers.untag', 'sub_1'), ['tag' => 'ARC reader'])->assertSessionHas('loreport_success');
        $this->post(cp_route('loreport.subscribers.unsubscribe', 'sub_1'), ['list' => 'list_fantasy'])->assertSessionHas('loreport_success');

        Http::assertSent(fn (Request $request) => $request->method() === 'PATCH' && $request['email'] === 'sam@new.example');
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/subscribers/sub_1/tags') && $request['tag'] === 'Street team');
        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE' && str_ends_with($request->url(), '/tags/ARC%20reader'));
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/unsubscribe') && $request['list_id'] === 'list_fantasy');
    }

    public function test_viewers_cant_change_anything(): void
    {
        $this->fakeSubscribers();
        config(['statamic.editions.pro' => true]);
        Role::make('viewer')->title('Viewer')->permissions(['access cp', 'view loreport'])->save();
        $this->actingAs(User::make()->email('viewer@example.com')->assignRole('viewer')->save());

        $this->get(cp_route('loreport.subscribers.index'))->assertOk()->assertDontSee('Add someone');
        $this->post(cp_route('loreport.subscribers.unsubscribe', 'sub_1'))->assertForbidden();
        $this->post(cp_route('loreport.subscribers.store'), ['email' => 'x@example.com', 'list' => 'list_arc', 'mode' => 'confirm'])->assertForbidden();

        Http::assertNotSent(fn (Request $request) => $request->method() !== 'GET');
    }
}
