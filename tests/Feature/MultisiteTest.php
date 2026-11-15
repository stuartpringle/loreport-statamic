<?php

namespace LorePort\Statamic\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use LorePort\Statamic\Signups\FormToken;
use LorePort\Statamic\Tests\TestCase;
use Statamic\Facades\Site;

/** Multi-site setups: a default list per site, and readers answered in their site's language. */
class MultisiteTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['statamic.system.multisite' => true, 'statamic.editions.pro' => true]);
        Site::setSites([
            'en' => ['name' => 'English', 'url' => '/', 'locale' => 'en_CA', 'lang' => 'en'],
            'fr' => ['name' => 'Français', 'url' => '/fr/', 'locale' => 'fr_CA', 'lang' => 'fr'],
        ]);
        $this->settings([
            'default_list' => 'list_fantasy',
            'site_lists' => [['site' => ['fr'], 'list' => 'list_arc']],
        ]);
    }

    private function listIn(string $html): string
    {
        preg_match('/name="loreport_token" value="([^"]+)"/', $html, $m);

        return FormToken::read(html_entity_decode($m[1]))['list_id'];
    }

    public function test_each_site_can_have_its_own_default_list(): void
    {
        $this->fakeLorePort();

        Site::setCurrent('en');
        $this->assertSame('list_fantasy', $this->listIn($this->antlers('{{ loreport:form }}')));

        Site::setCurrent('fr');
        app()->setLocale('fr');
        $html = $this->antlers('{{ loreport:form }}');
        $this->assertSame('list_arc', $this->listIn($html));
        $this->assertStringContainsString('name="loreport_site" value="fr"', $html);
        $this->assertStringContainsString('M’abonner', $html, 'The form itself is in French.');
        $this->assertStringContainsString('Je peux me désabonner en tout temps.', $html, 'So is the plain consent statement.');

        // A list named on the tag still wins.
        $this->assertSame('list_fantasy', $this->listIn($this->antlers('{{ loreport:form list="list_fantasy" }}')));
    }

    public function test_the_answer_comes_back_in_the_sites_language(): void
    {
        $this->fakeLorePort();
        $fields = [
            'loreport_token' => FormToken::make('list_arc', now()->getTimestamp() - 10),
            'loreport_email' => 'lectrice@example.com',
            'loreport_consent' => '1',
        ];

        $this->postJson('/!/loreport/signup', $fields + ['loreport_site' => 'fr'])
            ->assertOk()->assertJson(['message' => 'Presque terminé : vérifiez votre boîte de réception et cliquez sur le lien pour confirmer.']);
        $this->postJson('/!/loreport/signup', ['loreport_email' => 'nope'] + $fields + ['loreport_site' => 'fr'])
            ->assertStatus(400)->assertJson(['message' => 'Veuillez entrer une adresse courriel valide.']);

        // An unknown site, or none: the default language.
        $this->postJson('/!/loreport/signup', ['loreport_email' => 'nope'] + $fields + ['loreport_site' => 'xx'])
            ->assertJson(['message' => 'Please enter a valid email address.']);
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/signups') && $request['list_id'] === 'list_arc');
    }
}
