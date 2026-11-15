<?php

namespace LorePort\Statamic\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use LorePort\Statamic\Client;
use LorePort\Statamic\Connection;
use LorePort\Statamic\Tests\TestCase;
use Statamic\Facades\Role;
use Statamic\Facades\User;

/** The LorePort menu: LorePort's own pages in a frame, and the Settings page. */
class ControlPanelTest extends TestCase
{
    private function author(): void
    {
        $this->actingAs(User::make()->email('author@example.com')->makeSuper()->save());
    }

    public function test_the_embedded_pages_frame_lorePort_and_keep_their_path(): void
    {
        $this->author();

        $this->get(cp_route('loreport.embedded', 'subscribers'))
            ->assertOk()
            ->assertSee('id="loreport-frame"', false)
            ->assertSee('data-path="/subscribers"', false)
            ->assertSee('data-origin="https://loreport.test"', false);

        // A path from the frame is kept on reload, but only within that section.
        $this->get(cp_route('loreport.embedded', 'newsletters').'?path=/newsletters/abc/edit')->assertSee('data-path="/newsletters/abc/edit"', false);
        $this->get(cp_route('loreport.embedded', 'lists').'?path=/billing')->assertSee('data-path="/lists"', false);
        $this->get(cp_route('loreport.embedded', 'lists').'?path=//evil.example/lists')->assertSee('data-path="/lists"', false);
    }

    public function test_the_frame_gets_a_one_use_sign_in_link(): void
    {
        Http::fake(['loreport.test/api/v1/embed-sessions' => Http::response(['data' => ['url' => 'https://loreport.test/embed/start/abc', 'origin' => 'http://localhost']], 201)]);
        $this->author();

        $this->postJson(cp_route('loreport.embed-link'), ['path' => '/lists'])
            ->assertOk()->assertJson(['url' => 'https://loreport.test/embed/start/abc']);
        $this->postJson(cp_route('loreport.embed-link'), ['path' => '/billing'])->assertOk();

        Http::assertSent(fn (Request $request) => $request['path'] === '/lists');
        Http::assertSent(fn (Request $request) => $request['path'] === '/subscribers'); // /billing isn't allowed
    }

    public function test_it_explains_what_the_key_needs(): void
    {
        Http::fake(['loreport.test/api/v1/embed-sessions' => Http::sequence()
            ->push(['error' => ['code' => 'forbidden', 'message' => 'Missing dashboard:embed']], 403)
            ->push(['error' => ['code' => 'no_website', 'message' => 'No website']], 403)]);
        $this->author();

        $this->postJson(cp_route('loreport.embed-link'), [])->assertStatus(400)
            ->assertJsonPath('message', fn ($m) => str_contains($m, '"Show Subscribers, Lists and Newsletters inside your website"'))
            ->assertJsonPath('open', 'https://loreport.test/subscribers');
        $this->postJson(cp_route('loreport.embed-link'), [])->assertStatus(400)
            ->assertJsonPath('message', fn ($m) => str_contains($m, 'http://localhost'));
    }

    public function test_the_website_page_shows_the_connection_and_how_to(): void
    {
        Http::fake([
            'loreport.test/api/v1/me' => Http::response(['data' => ['account' => ['name' => 'Ada Starling Books'], 'key' => ['abilities' => ['lists:read', 'signups:write']]]]),
            'loreport.test/api/v1/lists/*' => Http::response(['data' => ['counts' => ['subscribed' => 812]]]),
            'loreport.test/api/v1/lists' => Http::response(['data' => $this->lists]),
        ]);
        $this->author();

        $this->get(cp_route('loreport.index'))
            ->assertOk()
            ->assertSee('Ada Starling Books')
            ->assertSee('dashboard:embed')
            ->assertSee('Fantasy readers')
            ->assertSee('812')
            ->assertSee('<code v-pre>{{ loreport:popup }}</code>', false);
    }

    public function test_without_a_key_it_says_how_to_connect(): void
    {
        config(['loreport.api_key' => null]);
        $this->author();

        $this->get(cp_route('loreport.index'))->assertOk()->assertSee('LOREPORT_API_KEY');
        $this->get(cp_route('loreport.embedded', 'subscribers'))->assertOk()->assertSee('Connect LorePort first');
        Http::assertNothingSent();
    }

    public function test_people_without_the_permission_cant_use_it(): void
    {
        $this->actingAs(User::make()->email('visitor@example.com')->save());
        $this->get(cp_route('loreport.embedded', 'subscribers'))->assertRedirect();

        config(['statamic.editions.pro' => true]);
        Role::make('editor')->title('Editor')->permissions(['access cp'])->save();
        $this->actingAs(User::make()->email('editor@example.com')->assignRole('editor')->save());
        $this->get(cp_route('loreport.embedded', 'subscribers'))->assertForbidden();
        $this->postJson(cp_route('loreport.embed-link'), [])->assertForbidden();
        $this->get(cp_route('loreport.index'))->assertForbidden();
    }

    public function test_connecting_with_a_pasted_key(): void
    {
        config(['loreport.api_key' => null]);
        Http::fake(['loreport.test/api/v1/me' => Http::response(['data' => ['account' => ['name' => 'Ada Starling Books'], 'key' => ['abilities' => []]]])]);
        $this->author();

        $this->from(cp_route('loreport.index'))->post(cp_route('loreport.connect'), ['key' => 'nonsense'])->assertSessionHas('loreport_error');
        $this->assertNull(Connection::source());

        $this->post(cp_route('loreport.connect'), ['key' => 'lp_'.str_repeat('a', 40)])
            ->assertSessionHas('loreport_success', 'Connected to LorePort as Ada Starling Books.');
        $this->assertSame('stored', Connection::source());
        $this->assertSame('lp_'.str_repeat('a', 40), app(Client::class)->key());
        $this->assertStringNotContainsString('lp_', (string) file_get_contents(Connection::path()), 'Stored encrypted.');
    }

    public function test_disconnecting_revokes_the_key_and_forgets_the_account(): void
    {
        config(['loreport.api_key' => null]);
        Connection::store('lp_'.str_repeat('b', 40));
        $this->settings(['default_list' => 'list_fantasy', 'popup_title' => 'Hi', 'forms' => [['form' => ['contact'], 'list' => 'list_arc', 'consent_field' => 'subscribe']]]);
        app(\LorePort\Statamic\Signups\RetryQueue::class)->push(['email' => 'waiting@example.com', 'list_id' => 'list_arc']);
        Http::fake(['loreport.test/api/v1/me' => Http::response(['data' => ['revoked' => true]])]);
        $this->author();

        $this->post(cp_route('loreport.disconnect'), ['revoke' => '1'])
            ->assertSessionHas('loreport_success', fn ($m) => str_contains($m, 'revoked'));

        Http::assertSent(fn (Request $request) => $request->method() === 'DELETE' && str_ends_with($request->url(), '/api/v1/me'));
        $this->assertNull(Connection::source());
        $this->assertSame(0, app(\LorePort\Statamic\Signups\RetryQueue::class)->count());
        $this->assertSame('', \LorePort\Statamic\Settings::defaultList());
        $this->assertSame([], \LorePort\Statamic\Settings::forms(), 'The form mapping keeps its other settings but has no list.');
        $this->assertSame('Hi', \LorePort\Statamic\Settings::get('popup_title'));
    }

    public function test_a_key_in_env_is_disconnected_in_env(): void
    {
        $this->author();
        $this->from(cp_route('loreport.index'))->post(cp_route('loreport.disconnect'), ['revoke' => '1'])
            ->assertSessionHas('loreport_error', fn ($m) => str_contains($m, '.env'));
        Http::assertNothingSent();
    }
}
