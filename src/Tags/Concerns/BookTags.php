<?php

namespace LorePort\Statamic\Tags\Concerns;

use LorePort\Statamic\Books\Books;
use LorePort\Statamic\Client;
use LorePort\Statamic\Signups\FormRenderer;

/**
 * The Books module's tags, from the site's own copy (never a call to LorePort).
 * Each works as a single tag (LorePort's design, in your theme's fonts and
 * colours) or as a pair for your own markup.
 *
 *   {{ loreport:books }}           every book: series="..." (ID or slug), limit, exclude="slug|slug"
 *   {{ loreport:book slug="..." }} one book (or id="..."); a pair gets its fields
 *   {{ loreport:book_page slug="..." }} the whole book page: praise, signup form, sample, series, mood boards
 *   {{ loreport:featured_book }}   the featured book (chosen in LorePort)
 *   {{ loreport:series slug="..." }} a series with its books; {{ loreport:all_series }} loops every series
 *   {{ loreport:mood_boards book="..." }} (or series="...") the public Pinterest mood boards
 */
trait BookTags
{
    public function books()
    {
        $store = app(Books::class);
        $books = array_map(fn ($b) => $this->withLink($store->present($b)), $store->books(
            (string) $this->params->get('series', ''),
            $this->params->int('limit', 0),
            array_filter(explode('|', (string) $this->params->get('exclude', ''))),
        ));
        if ($this->isPair) {
            return $books === [] ? $this->parseNoResults() : $books;
        }

        return $books === [] ? '' : $this->bookView('grid', ['books' => $books]);
    }

    public function book()
    {
        $store = app(Books::class);
        $book = $store->book($this->bookParam());
        if (! $book) {
            return $this->isPair ? $this->parseNoResults() : '';
        }
        $book = $this->withLink($store->present($book));

        return $this->isPair ? $book : $this->bookView('book', ['book' => $book, 'featured' => false]);
    }

    public function featuredBook()
    {
        $store = app(Books::class);
        $book = $store->featured();
        if (! $book) {
            return $this->isPair ? $this->parseNoResults() : '';
        }
        $book = $this->withLink($store->present($book));

        return $this->isPair ? $book : $this->bookView('book', ['book' => $book, 'featured' => true]);
    }

    /**
     * The book's whole page, as on LorePort but in this site's design: the
     * book, then the author's sections in their order. sections="praise,sample"
     * shows only those; name="false" leaves the signup form's name box out.
     */
    public function bookPage()
    {
        $store = app(Books::class);
        $book = $store->book($this->bookParam());
        if (! $book) {
            return '';
        }
        $book = $store->present($book);
        $sections = $book['page']['sections'];
        if ($book['mood_boards'] !== []) {
            $sections[] = 'boards'; // last, as on LorePort's own book page
        }
        if ($book['series_id'] === '' || ! $store->series($book['series_id'])) {
            $sections = array_values(array_diff($sections, ['series']));
        }
        if ($this->params->has('sections')) {
            $only = array_map('trim', explode(',', strtolower((string) $this->params->get('sections'))));
            $sections = array_values(array_intersect($only, $sections));
        }
        $series = $book['series_id'] !== '' ? $store->series($book['series_id']) : null;
        $form = '';
        if (in_array('join', $sections, true) && $book['signup_list_id'] !== '' && app(Client::class)->configured()) {
            $form = app(FormRenderer::class)->render([
                'list' => $book['signup_list_id'],
                'name' => $this->params->bool('name', true),
                'layout' => 'inline',
                'style' => 'plain',
                'source' => '/'.ltrim(request()->path(), '/'),
            ]);
        }

        return $this->bookView('page', [
            'book' => $book,
            'sections' => $sections,
            'form' => $form,
            'series' => $series ? (function () use ($store, $series) {
                $series = $store->presentSeries($series);
                $series['books'] = array_map(fn ($b) => $this->withLink($b), $series['books']);

                return $series;
            })() : null,
        ]);
    }

    public function series()
    {
        $store = app(Books::class);
        $series = $store->series((string) ($this->params->get('slug') ?? $this->params->get('id') ?? ''));
        if (! $series) {
            return $this->isPair ? $this->parseNoResults() : '';
        }
        $series = $store->presentSeries($series);
        $series['books'] = array_map(fn ($b) => $this->withLink($b), $series['books']);

        return $this->isPair ? $series : $this->bookView('series', ['series' => $series]);
    }

    /** {{ loreport:all_series }}...{{ /loreport:all_series }}: every series, in the author's order, each with its books. */
    public function allSeries()
    {
        $store = app(Books::class);
        $all = array_values(array_filter(array_map(function ($s) use ($store) {
            $s = $store->presentSeries($s);
            $s['books'] = array_map(fn ($b) => $this->withLink($b), $s['books']);

            return $s;
        }, $store->seriesList()), fn ($s) => $s['books'] !== []));
        if ($this->isPair) {
            return $all === [] ? $this->parseNoResults() : $all;
        }

        return implode('', array_map(fn ($s) => $this->bookView('series', ['series' => $s]), $all));
    }

    /** Mood boards of a book (book="...") or a series (series="..."), or :boards="mood_boards" inside a pair. */
    public function moodBoards()
    {
        $store = app(Books::class);
        $boards = $this->params->get('boards');
        if (! is_array($boards)) {
            $from = $this->params->has('series') ? $store->series((string) $this->params->get('series')) : $store->book((string) $this->params->get('book', ''));
            $boards = $from['mood_boards'] ?? [];
        }
        $boards = array_values(array_filter($boards, fn ($b) => is_array($b) && isset($b['url'], $b['name'])));
        if ($this->isPair) {
            return $boards === [] ? $this->parseNoResults() : $boards;
        }

        return $boards === [] ? '' : $this->bookView('boards', ['boards' => $boards, 'heading' => $this->params->get('heading') === 'h3' ? 'h3' : 'h2']);
    }

    /**
     * Where a book's title and cover link: link="/books/[slug]" for pages on this
     * site, link="loreport" for its LorePort page, link="false" for none. By
     * default, its LorePort page while that's published.
     */
    private function withLink(array $book): array
    {
        $link = (string) $this->params->get('link', '');
        $book['link'] = match (true) {
            $link === 'false' || $link === 'none' => '',
            $link === '' || $link === 'loreport' => $book['page_published'] ? $book['url'] : '',
            default => str_replace(['[slug]', '[id]'], [rawurlencode($book['slug']), $book['id']], $link),
        };

        return $book;
    }

    private function bookParam(): string
    {
        return (string) ($this->params->get('slug') ?? $this->params->get('id') ?? $this->params->get('book') ?? '');
    }

    private function bookView(string $view, array $data): string
    {
        // The stylesheet once per page, with the first book tag.
        $assets = ! request()->attributes->get('loreport.books_css') && $this->params->bool('assets', true);
        request()->attributes->set('loreport.books_css', true);

        return view('loreport::books.'.$view, $data + [
            'cssUrl' => $assets ? FormRenderer::actionUrl('books.css').'?v='.Client::assetVersion('books.css') : null,
        ])->render();
    }
}
