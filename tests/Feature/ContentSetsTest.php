<?php

namespace LorePort\Statamic\Tests\Feature;

use LorePort\Statamic\Signups\FormToken;
use LorePort\Statamic\Tests\TestCase;
use Statamic\Facades\Blueprint;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\Fieldset;

/** Editors placing signup forms in content: Bard and Replicator sets from the addon's fieldset. */
class ContentSetsTest extends TestCase
{
    private function entry(array $blocks, array $story): \Statamic\Entries\Entry
    {
        Collection::make('books')->save();
        $set = ['signup' => ['display' => 'LorePort signup', 'fields' => [['import' => 'loreport::signup_form']]]];
        Blueprint::make('book')->setNamespace('collections.books')->setContents(['fields' => [
            ['handle' => 'title', 'field' => ['type' => 'text']],
            ['handle' => 'blocks', 'field' => ['type' => 'replicator', 'sets' => ['main' => ['sets' => $set]]]],
            ['handle' => 'story', 'field' => ['type' => 'bard', 'sets' => ['main' => ['sets' => $set]]]],
        ]])->save();

        $entry = Entry::make()->collection('books')->blueprint('book')->slug('starling')
            ->data(['title' => 'Starling', 'blocks' => $blocks, 'story' => $story]);
        $entry->save();

        return $entry;
    }

    private function token(string $html): array
    {
        preg_match('/name="loreport_token" value="([^"]+)"/', $html, $m);

        return FormToken::read(html_entity_decode($m[1]));
    }

    public function test_the_fieldset_is_available_to_import(): void
    {
        $fieldset = Fieldset::find('loreport::signup_form');

        $this->assertNotNull($fieldset);
        $this->assertSame('loreport_list', $fieldset->field('signup_list')->type());
        $this->assertSame('taggable', $fieldset->field('signup_tags')->type());
    }

    public function test_a_replicator_set_renders_its_form(): void
    {
        $this->fakeLorePort();
        $this->settings(['default_list' => 'list_fantasy']);
        $entry = $this->entry([
            ['id' => 'a', 'type' => 'signup', 'signup_list' => 'list_arc', 'signup_title' => 'Join the ARC team', 'signup_tags' => ['Starling'], 'signup_layout' => 'inline', 'signup_name' => false],
            ['id' => 'b', 'type' => 'signup'],
        ], []);

        $html = $this->antlers('{{ blocks }}{{ if type == "signup" }}<div class="block">{{ loreport:set }}</div>{{ /if }}{{ /blocks }}', $entry->toAugmentedArray());

        [$first, $second] = array_slice(explode('<div class="block">', $html), 1);
        $this->assertStringContainsString('Join the ARC team', $first);
        $this->assertStringContainsString('loreport-signup--inline', $first);
        $this->assertStringNotContainsString('loreport_name', $first);
        $this->assertSame(['list_id' => 'list_arc', 'tags' => ['Starling']], array_intersect_key($this->token($first), ['list_id' => 1, 'tags' => 1]));

        // An empty set uses the defaults, and never the entry's own title.
        $this->assertSame('list_fantasy', $this->token($second)['list_id']);
        $this->assertStringNotContainsString('Starling', strip_tags($second));
        $this->assertStringContainsString('loreport_name', $second);
    }

    public function test_a_bard_set_renders_its_form(): void
    {
        $this->fakeLorePort();
        $entry = $this->entry([], [
            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Chapter one.']]],
            ['type' => 'set', 'attrs' => ['id' => 'c', 'values' => ['type' => 'signup', 'signup_list' => 'list_fantasy', 'signup_button' => 'Send me chapter two']]],
        ]);

        $html = $this->antlers('{{ story }}{{ if type == "text" }}{{ text }}{{ elseif type == "signup" }}{{ loreport:set }}{{ /if }}{{ /story }}', $entry->toAugmentedArray());

        $this->assertStringContainsString('Chapter one.', $html);
        $this->assertStringContainsString('Send me chapter two', $html);
        $this->assertSame('list_fantasy', $this->token($html)['list_id']);
    }
}
