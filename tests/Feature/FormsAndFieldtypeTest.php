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
