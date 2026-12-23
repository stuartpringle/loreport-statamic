<?php

namespace LorePort\Statamic\Tags\Concerns;

use LorePort\Statamic\Books\Books;
use LorePort\Statamic\Books\Progress;

/**
 * {{ loreport:progress }}: progress bars for the books whose progress the
 * author shares in LorePort ("62% drafted"), then their writing events
 * (50K November), from the site's own copy (Books\Progress). Part of the
 * Books module: nothing shows while it's off.
 *
 *   book    one book (its LorePort ID or slug); events then only for that book
 *   words   true for "55,800 of 90,000 words"
 *   link    where titles lead: "loreport" (its LorePort page, once published),
 *           "/books/[slug]" for pages on this site (books readers can see on it), or none (the default)
 *   title   false to leave out the titles (one book on its own page, say)
 *   events  false to leave out writing events
 *   assets  false to leave out the stylesheet
 *
 * As a pair: {{ books }} (book_id, slug, title, line, percent, stage, stage_label,
 * words, word_goal, url, link, event) and {{ events }} (heading, line, percent, won, book_id).
 */
trait ProgressTags
{
    public function progress()
    {
        $progress = app(Progress::class);
        $store = app(Books::class);
        $showEvents = $this->params->bool('events', true);
        $items = $progress->items();
        $events = $showEvents ? $progress->events() : [];

        $book = (string) ($this->params->get('book') ?? $this->params->get('slug') ?? $this->params->get('id') ?? '');
        if ($book !== '') {
            $id = $book;
            foreach ($store->data()['books'] as $copy) {
                if ($copy['slug'] === $book) {
                    $id = $copy['id'];
                }
            }
            $items = array_values(array_filter($items, fn ($i) => $i['book_id'] === $id));
            $events = array_values(array_filter($events, fn ($e) => $e['book_id'] === $id));
        }

        $link = (string) $this->params->get('link', 'none');
        $items = array_map(function (array $item) use ($store, $link, $showEvents) {
            // The book's address on this site, from the copy (drafts aren't linked).
            $copy = $store->book($item['book_id']);
            $item['slug'] = $store->data()['books'][$item['book_id']]['slug'] ?? '';
            $item['link'] = match (true) {
                $link === '' || $link === 'none' || $link === 'false' => '',
                $link === 'loreport' => $item['url'],
                default => $copy ? str_replace(['[slug]', '[id]'], [rawurlencode($copy['slug']), $copy['id']], $link) : '',
            };
            if (! $showEvents) {
                $item['event'] = '';
            }

            return $item;
        }, $items);

        if ($this->isPair) {
            return $items === [] && $events === [] ? $this->parseNoResults() : ['books' => $items, 'events' => $events];
        }
        if ($items === [] && $events === []) {
            return '';
        }

        return $this->bookView('progress', [
            'items' => $items,
            'events' => $events,
            'words' => $this->params->bool('words', false),
            'showTitle' => $this->params->bool('title', true),
        ]);
    }
}
