<?php

namespace LorePort\Statamic\Tests\Feature;

use LorePort\Statamic\Signups\FormToken;
use LorePort\Statamic\Tests\TestCase;

/** The tags in Blade templates, as the README shows them. */
class BladeTest extends TestCase
{
    private function bladeView(string $template, array $data = []): string
    {
        $dir = sys_get_temp_dir().'/loreport-statamic-views';
        @mkdir($dir, 0775, true);
        $name = 'b'.md5($template);
        file_put_contents("{$dir}/{$name}.blade.php", $template);
        \Illuminate\Support\Facades\View::addLocation($dir);

        return view($name, $data)->render();
    }

    public function test_the_tags_work_in_blade(): void
    {
        $this->fakeLorePort();
        $this->settings(['default_list' => 'list_fantasy']);

        $html = $this->bladeView('<s:loreport:form title="Get the next chapter first" layout="inline" :tags="$tags" />', ['tags' => ['Starling']]);
        $this->assertStringContainsString('Get the next chapter first', $html);
        $this->assertStringContainsString('loreport-signup--inline', $html);
        preg_match('/name="loreport_token" value="([^"]+)"/', $html, $m);
        $this->assertSame(['Starling'], FormToken::read(html_entity_decode($m[1]))['tags']);

        $list = $this->bladeView('<s:loreport:form :list="$book[\'newsletter_list\']" :name="false" />', ['book' => ['newsletter_list' => 'list_arc']]);
        preg_match('/name="loreport_token" value="([^"]+)"/', $list, $m);
        $this->assertSame('list_arc', FormToken::read(html_entity_decode($m[1]))['list_id']);
        $this->assertStringNotContainsString('loreport_name', $list);

        // As the README shows them: an array literal, and an entry field as a variable.
        $readme = $this->bladeView('<s:loreport:form :tags="[\'Starling Gambit page\']" /><s:loreport:form :list="$newsletter_list" :name="false" />', ['newsletter_list' => 'list_arc']);
        preg_match_all('/name="loreport_token" value="([^"]+)"/', $readme, $m);
        $this->assertSame(['Starling Gambit page'], FormToken::read(html_entity_decode($m[1][0]))['tags']);
        $this->assertSame('list_arc', FormToken::read(html_entity_decode($m[1][1]))['list_id']);

        $popup = $this->bladeView('<s:loreport:popup title="Join the newsletter" /><s:loreport:popup_button text="Get the newsletter" />');
        $this->assertStringContainsString('<dialog', $popup);
        $this->assertStringContainsString('data-loreport-open', $popup);

        // A set's fields, passed through by hand in Blade.
        $set = $this->bladeView('<s:loreport:set :signup_title="$set[\'signup_title\']" />', ['set' => ['signup_title' => 'From a set']]);
        $this->assertStringContainsString('loreport-signup', $set);
    }
}
