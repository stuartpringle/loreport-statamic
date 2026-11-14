<?php

namespace LorePort\Statamic\Tests\Feature;

use Illuminate\Support\Facades\Http;
use LorePort\Statamic\Tests\TestCase;
use Statamic\Facades\Role;
use Statamic\Facades\User;

class ControlPanelTest extends TestCase
{
    private function fakeAccount(): void
    {
        Http::fake([
            'loreport.test/api/v1/me' => Http::response(['data' => ['account' => ['id' => 'acc', 'name' => 'Ada Starling Books'], 'key' => ['abilities' => ['lists:read', 'signups:write', 'newsletters:read']]]]),
            'loreport.test/api/v1/lists' => Http::response(['data' => $this->lists]),
            'loreport.test/api/v1/lists/list_fantasy' => Http::response(['data' => ['id' => 'list_fantasy', 'counts' => ['subscribed' => 812, 'pending' => 14, 'unsubscribed' => 40]]]),
            'loreport.test/api/v1/lists/list_arc' => Http::response(['data' => ['id' => 'list_arc', 'counts' => ['subscribed' => 25, 'pending' => 0, 'unsubscribed' => 1]]]),
            'loreport.test/api/v1/newsletters?per_page=5' => Http::response(['data' => [
                ['id' => 'nl1', 'subject' => 'Book 3 is out! {{ config:app.key }}', 'list_id' => 'list_fantasy', 'status' => 'sent', 'finished_at' => '2026-11-12T16:03:00Z'],
                ['id' => 'nl2', 'subject' => 'Cover reveal', 'list_id' => 'list_arc', 'status' => 'draft', 'created_at' => '2026-11-13T10:00:00Z'],
            ]]),
            'loreport.test/api/v1/newsletters/nl1' => Http::response(['data' => ['stats' => ['sent' => 812, 'opened_by' => null, 'clicked_by' => 133, 'unsubscribed' => 4]]]),
            'loreport.test/api/v1/usage' => Http::response(['error' => ['code' => 'forbidden', 'message' => 'Missing usage:read']], 403),
        ]);
    }

    public function test_the_page_shows_lists_and_newsletter_results(): void
    {
        $this->fakeAccount();
        $this->settings(['default_list' => 'list_fantasy']);
        $this->actingAs(User::make()->email('author@example.com')->makeSuper()->save());

        $this->get(cp_route('loreport.index'))
            ->assertOk()
            ->assertSee('Ada Starling Books')
            ->assertSee('Fantasy readers')
            ->assertSee('812')
            ->assertSee('133 (16%)')
            ->assertSee('Cover reveal')
            // Text from LorePort is never compiled as part of the page's Vue template.
            ->assertSee('<div class="font-medium" v-pre>Book 3 is out! {{ config:app.key }}</div>', false);
    }

    public function test_without_a_key_the_page_explains_what_to_do(): void
    {
        config(['loreport.api_key' => null]);
        $this->actingAs(User::make()->email('author@example.com')->makeSuper()->save());

        $this->get(cp_route('loreport.index'))->assertOk()->assertSee('LOREPORT_API_KEY');
        Http::assertNothingSent();
    }

    public function test_people_without_the_permission_cant_see_it(): void
    {
        // Not even into the control panel.
        $this->actingAs(User::make()->email('visitor@example.com')->save());
        $this->get(cp_route('loreport.index'))->assertRedirect();

        // Into the control panel, but without "view loreport" (roles need Statamic Pro).
        config(['statamic.editions.pro' => true]);
        Role::make('editor')->title('Editor')->permissions(['access cp'])->save();
        $this->actingAs(User::make()->email('editor@example.com')->assignRole('editor')->save());
        $this->get(cp_route('loreport.index'))->assertForbidden();

        Role::find('editor')->addPermission('view loreport')->save();
        $this->fakeAccount();
        $this->get(cp_route('loreport.index'))->assertOk();
    }
}
