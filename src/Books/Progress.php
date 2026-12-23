<?php

namespace LorePort\Statamic\Books;

/**
 * Writing progress: the books whose progress the author shares in LorePort
 * ("62% drafted"), and their writing events (50K November), from GET
 * /progress. Progress changes whenever the author logs words, which sends no
 * webhook, so the copy is refreshed every hour. Part of the Books module:
 * nothing shows while it's off.
 */
class Progress extends RemoteCopy
{
    public const MAX_AGE = 3600;

    protected static function file(): string
    {
        return 'progress.json';
    }

    public function maxAge(): int
    {
        return self::MAX_AGE;
    }

    protected function nothing(): array
    {
        return ['books' => [], 'events' => []];
    }

    /** @return list<array{book_id: string, title: string, line: string, percent: int|null, stage: string, stage_label: string, words: int, word_goal: int|null, url: string, event: string}> */
    public function items(): array
    {
        return $this->current()['books'];
    }

    /** @return list<array{heading: string, line: string, percent: int|null, won: bool, book_id: string}> */
    public function events(): array
    {
        return $this->current()['events'];
    }

    protected function fetch(): array
    {
        $penName = $this->books->penName();
        $response = $this->client->request('GET', 'progress'.($penName !== '' ? '?pen_name='.rawurlencode($penName) : ''), null, 8);
        if ($response['status'] !== 200 || ! is_array($response['body']['data'] ?? null)) {
            return [null, self::error($response)];
        }

        $books = [];
        foreach ($response['body']['data'] as $item) {
            if (! is_array($item) || ! preg_match(Clean::ID, (string) ($item['book_id'] ?? ''))) {
                continue;
            }
            $books[] = [
                'book_id' => (string) $item['book_id'],
                'title' => self::text($item['title'] ?? ''),
                'line' => self::text($item['line'] ?? ''),
                'percent' => self::percent($item['percent'] ?? null),
                'stage' => preg_replace('/[^a-z_]/', '', (string) ($item['stage'] ?? '')),
                'stage_label' => self::text($item['stage_label'] ?? ''),
                'words' => max(0, (int) ($item['words'] ?? 0)),
                'word_goal' => isset($item['word_goal']) ? max(0, (int) $item['word_goal']) : null,
                'url' => self::url($item['url'] ?? ''),
                'event' => self::text($item['event_line'] ?? ''),
            ];
        }
        $events = [];
        foreach ((array) ($response['body']['events'] ?? []) as $event) {
            if (! is_array($event) || self::text($event['line'] ?? '') === '') {
                continue;
            }
            $bookId = (string) ($event['book_id'] ?? '');
            $events[] = [
                'heading' => self::text($event['heading'] ?? $event['title'] ?? ''),
                'line' => self::text($event['line']),
                'percent' => self::percent($event['percent'] ?? null),
                'won' => ! empty($event['won']),
                'book_id' => preg_match(Clean::ID, $bookId) ? $bookId : '',
            ];
        }

        return [['books' => $books, 'events' => $events], ''];
    }
}
