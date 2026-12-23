<?php

namespace LorePort\Statamic\Tests\Feature;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use LorePort\Statamic\Fieldtypes\LorePortList;
use LorePort\Statamic\Tests\TestCase;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Form;
use Statamic\Fields\Field;

class FormsAndFieldtypeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $form = Form::make('contact')->title('Contact');
        $form->save();
        Blueprint::make('contact')->setNamespace('forms')->setContents(['fields' => [
            ['handle' => 'name', 'field' => ['type' => 'text']],
            ['handle' => 'email', 'field' => ['type' => 'text', 'validate' => ['required', 'email']]],
            ['handle' => 'message', 'field' => ['type' => 'textarea']],
            ['handle' => 'subscribe', 'field' => ['type' => 'checkboxes', 'options' => ['yes' => 'Email me news about new books']]],
        ]])->save();

        $this->settings(['forms' => [
            ['form' => ['contact'], 'list' => 'list_arc', 'consent_field' => 'subscribe', 'email_field' => 'email', 'name_field' => 'name'],
        ]]);
    }

    private function send(array $fields)
    {
        return $this->post('/!/forms/contact', $fields + ['name' => 'Sam', 'email' => 'reader@example.com', 'message' => 'Loved the book']);
    }

    public function test_ticking_the_consent_field_signs_the_person_up(): void
    {
        $this->fakeLorePort(['outcome' => 'subscribed']);

        $this->send(['subscribe' => ['yes']])->assertRedirect();

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/signups')
            && $request['email'] === 'reader@example.com'
            && $request['name'] === 'Sam'
            && $request['list_id'] === 'list_arc'
            && $request['source'] === 'statamic:form:contact'
            // The consent record is the wording of the box they ticked.
            && str_contains((string) $request['consent_text'], 'Email me news about new books'));
    }

    public function test_a_form_can_tag_the_people_it_signs_up(): void
    {
        $this->fakeLorePort(['outcome' => 'subscribed']);
        $this->settings([
            'signup_tags' => ['Website'],
            'forms' => [['form' => ['contact'], 'list' => 'list_arc', 'consent_field' => 'subscribe', 'tags' => ['Contact form', 'website']]],
        ]);

        $this->send(['subscribe' => ['yes']])->assertRedirect();

        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/signups') && $request['tags'] === ['Contact form', 'website']);
    }

    public function test_with_turnstile_on_a_form_signs_up_only_readers_who_pass(): void
    {
        $verdict = ['success' => false];
        Http::fake(['challenges.cloudflare.com/*' => function () use (&$verdict) {
            return Http::response($verdict);
        }]);
        $this->fakeLorePort(['outcome' => 'subscribed']);
        config(['loreport.turnstile' => ['site_key' => '1x00000000000000000000AA', 'secret' => 'test-secret']]);

        // The widget for the form's own markup.
        $this->assertStringContainsString('data-sitekey="1x00000000000000000000AA"', $this->antlers('{{ loreport:turnstile }}'));

        // No answer, or a failed one: the message is saved, but nobody is signed up.
        $this->send(['subscribe' => ['yes'], 'email' => 'a@readers.test'])->assertRedirect();
        $this->send(['subscribe' => ['yes'], 'email' => 'b@readers.test', 'cf-turnstile-response' => 'bad'])->assertRedirect();
        Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/signups'));

        $verdict = ['success' => true];
        $this->send(['subscribe' => ['yes'], 'email' => 'c@readers.test', 'cf-turnstile-response' => 'good'])->assertRedirect();
        Http::assertSent(fn (Request $request) => str_ends_with($request->url(), '/signups') && $request['email'] === 'c@readers.test');
    }

    public function test_people_who_sent_a_form_before_it_was_connected_can_be_imported(): void
    {
        // Sent before the form was set up in Settings: nobody was signed up then.
        $this->settings(['forms' => []]);
        $form = Form::find('contact');
        $make = function (array $data, string $date) use ($form) {
            // A submission's date is its ID (a Unix time).
            $form->makeSubmission()->id((string) \Illuminate\Support\Carbon::parse($date, 'UTC')->getTimestamp())->data($data)->saveQuietly();
        };
        $make(['name' => 'Sam', 'email' => 'Sam@Readers.test', 'subscribe' => ['yes']], '2025-05-02 10:00:00');
        $make(['name' => 'Sam again', 'email' => 'sam@readers.test', 'subscribe' => ['yes']], '2025-06-01 10:00:00');
        $make(['name' => 'Kit', 'email' => 'kit@readers.test', 'subscribe' => []], '2025-05-03 10:00:00');
        $make(['name' => 'Bot', 'email' => 'not an address', 'subscribe' => ['yes']], '2025-05-04 10:00:00');
        $make(['name' => 'Ana', 'email' => 'ana@readers.test', 'subscribe' => ['yes']], '2025-05-05 10:00:00');

        $sent = [];
        Http::fake([
            'loreport.test/api/v1/imports' => function (Request $request) use (&$sent) {
                $sent['create'] = $request->data();

                return Http::response(['data' => ['id' => 'imp_1', 'status' => 'receiving']], 201);
            },
            'loreport.test/api/v1/imports/imp_1/rows' => function (Request $request) use (&$sent) {
                $sent['rows'] = $request['rows'];

                return Http::response(['data' => ['received' => count($request['rows'])]], 202);
            },
            'loreport.test/api/v1/imports/imp_1/start' => Http::response(['data' => ['id' => 'imp_1', 'status' => 'queued']], 202),
        ]);
        $this->fakeLorePort();
        $this->settings(['signup_tags' => ['Website'], 'forms' => [
            ['form' => ['contact'], 'list' => 'list_arc', 'consent_field' => 'subscribe', 'email_field' => 'email', 'name_field' => 'name', 'tags' => ['Contact form']],
        ]]);

        $import = app(\LorePort\Statamic\Imports\FormImport::class);
        $this->assertSame(2, $import->forms()['contact']['people'], 'Ticked, valid, once per address.');

        $result = $import->run('contact');
        $this->assertTrue($result['ok']);
        $this->assertSame(['list_id' => 'list_arc', 'service' => 'other', 'consent_statement' => 'Ticked "Subscribe: Email me news about new books" on the Contact form on '.rtrim(config('app.url'), '/').'.'], $sent['create']);
        $this->assertSame([
            ['email' => 'sam@readers.test', 'name' => 'Sam', 'status' => 'unconfirmed', 'signed_up_at' => '2025-05-02 10:00:00', 'tags' => ['Contact form', 'Website']],
            ['email' => 'ana@readers.test', 'name' => 'Ana', 'status' => 'unconfirmed', 'signed_up_at' => '2025-05-05 10:00:00', 'tags' => ['Contact form', 'Website']],
        ], $sent['rows'], 'The first time they agreed; never emailed unless the author chooses "subscribed".');

        $this->assertSame('subscribed', $import->rows('contact', 'subscribed')[0]['status']);
    }

    public function test_the_control_panel_offers_the_import(): void
    {
        $this->settings(['forms' => []]);
        Form::find('contact')->makeSubmission()->data(['email' => 'sam@readers.test', 'subscribe' => ['yes']])->saveQuietly();
        $rows = null;
        Http::fake([
            'loreport.test/api/v1/imports' => Http::response(['data' => ['id' => 'imp_2']], 201),
            'loreport.test/api/v1/imports/imp_2/rows' => function (Request $request) use (&$rows) {
                $rows = $request['rows'];

                return Http::response(['data' => ['received' => 1]], 202);
            },
            'loreport.test/api/v1/imports/imp_2/start' => Http::response(['data' => ['id' => 'imp_2', 'status' => 'queued']], 202),
        ]);
        $this->fakeLorePort();
        $this->settings(['default_list' => 'list_fantasy', 'forms' => [['form' => ['contact'], 'list' => 'list_arc', 'consent_field' => 'subscribe']]]);
        $this->actingAs(\Statamic\Facades\User::make()->email('author@example.com')->makeSuper()->save());

        $this->get(cp_route('loreport.index'))->assertOk()
            ->assertSee('People who sent a form before it was connected')
            ->assertSee('Contact: 1 person ticked the box');

        $this->post(cp_route('loreport.forms.import'), ['form' => 'contact', 'status' => 'subscribed'])
            ->assertSessionHas('loreport_success');
        $this->assertSame('subscribed', $rows[0]['status']);
    }

    public function test_the_import_says_when_the_key_lacks_the_permission(): void
    {
        $this->settings(['forms' => []]);
        $submission = Form::find('contact')->makeSubmission()->data(['email' => 'sam@readers.test', 'subscribe' => ['yes']]);
        $submission->save();
        Http::fake(['loreport.test/api/v1/imports' => Http::response(['error' => ['code' => 'missing_permission', 'message' => 'Missing imports:write']], 403)]);
        $this->fakeLorePort();
        $this->settings(['forms' => [['form' => ['contact'], 'list' => 'list_arc', 'consent_field' => 'subscribe']]]);

        $result = app(\LorePort\Statamic\Imports\FormImport::class)->run('contact');
        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('imports:write', $result['error']);
        $this->assertFalse(app(\LorePort\Statamic\Imports\FormImport::class)->run('nope')['ok']);
    }

    public function test_the_turnstile_tag_is_empty_when_turnstile_is_off(): void
    {
        $this->assertSame('', trim($this->antlers('{{ loreport:turnstile }}')));
    }

    public function test_without_the_tick_nobody_is_signed_up(): void
    {
        $this->fakeLorePort();

        $this->send([])->assertRedirect();
        $this->send(['subscribe' => []])->assertRedirect();

        Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/signups'));
    }

    public function test_statamics_own_honeypot_and_validation_come_first(): void
    {
        $this->fakeLorePort();
        Form::find('contact')->honeypot('winnie')->save();

        $this->send(['subscribe' => ['yes'], 'winnie' => 'bot']);
        $this->send(['subscribe' => ['yes'], 'email' => 'not an email']);

        Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/signups'));
    }

    public function test_a_form_without_a_consent_field_set_never_signs_up(): void
    {
        $this->fakeLorePort();
        $this->settings(['forms' => [['form' => ['contact'], 'list' => 'list_arc', 'consent_field' => '']]]);

        $this->send(['subscribe' => ['yes']]);

        Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/signups'));
    }

    public function test_the_list_fieldtype_offers_lorePorts_lists_and_saves_the_id(): void
    {
        $this->fakeLorePort();
        $fieldtype = (new LorePortList)->setField(new Field('newsletter_list', ['type' => 'loreport_list']));

        $this->assertSame([
            ['value' => 'list_fantasy', 'label' => 'Fantasy readers'],
            ['value' => 'list_arc', 'label' => 'ARC team'],
        ], $fieldtype->preload()['options']);
        $this->assertSame('list_arc', $fieldtype->process('list_arc'));
        $this->assertSame('list_arc', $fieldtype->augment('list_arc'));
        $this->assertNull($fieldtype->augment(''));
        $this->assertSame('ARC team', $fieldtype->preProcessIndex('list_arc'));
    }
}
