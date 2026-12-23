<?php

namespace LorePort\Statamic\Tags\Concerns;

use LorePort\Statamic\Books\PressKit;

/**
 * {{ loreport:press_kit }}: the pen name's press kit as the author keeps it
 * in LorePort, from the site's own copy (Books\PressKit). With the author's
 * own kit elsewhere, a link to it. Part of the Books module: nothing shows
 * while it's off.
 *
 *   books      false to leave out the books
 *   downloads  false for no zip and one-page sheet buttons (they show while the kit is public in LorePort)
 *   assets     false to leave out the stylesheet
 *
 * As a pair: the kit's fields (see the README), with bios as a list
 * (length, label, text) and contact's address as email_html too.
 */
trait PressKitTags
{
    public function pressKit()
    {
        $kit = app(PressKit::class)->kit();
        if ($kit === null || ($kit['source'] === 'own' && $kit['url'] === '')) {
            return $this->isPair ? $this->parseNoResults() : '';
        }

        if ($this->isPair) {
            $labels = ['line' => __('In one line'), 'short' => __('Short'), 'long' => __('Long')];
            $kit['own'] = $kit['source'] === 'own';
            $kit['bios'] = array_map(fn ($length, $text) => ['length' => $length, 'label' => $labels[$length] ?? '', 'text' => $text], array_keys($kit['bios']), $kit['bios']);
            if ($kit['contact']) {
                $kit['contact']['email_html'] = PressKit::obfuscate($kit['contact']['email']);
            }
            foreach (['topics', 'questions', 'appearances'] as $key) {
                $kit[$key.'_html'] = array_map(fn ($line) => PressKit::linkify($line), $kit[$key]);
            }

            return $kit;
        }

        // The Copy buttons' script, once per page.
        $script = $kit['source'] !== 'own' && ! request()->attributes->get('loreport.press_kit_js');
        request()->attributes->set('loreport.press_kit_js', request()->attributes->get('loreport.press_kit_js') || $script);

        return $this->bookView('press-kit', [
            'kit' => $kit,
            'books' => $this->params->bool('books', true),
            'downloads' => $this->params->bool('downloads', true),
            'script' => $script,
        ]);
    }
}
