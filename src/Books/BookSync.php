<?php

namespace LorePort\Statamic\Books;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use LorePort\Statamic\Client;

/**
 * Fills the site's copy of the books (Books) from LorePort: everything every
 * three hours and on "Sync now", one book or series at a time from webhooks.
 * Covers uploaded to LorePort are copied next to the copy, fetched again only
 * when their hash changes.
 */
class BookSync
{
    /** Covers copied per run, so one sync never takes long; the rest come next time. */
    private const COVERS_PER_RUN = 12;

    private const COVER_BYTES = 15 * 1024 * 1024;

    private const MIMES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];

    public function __construct(private Client $client, private Books $books)
    {
    }

    /**
     * Fetches every book and series and replaces the copy. Nothing changes
     * when LorePort can't be asked or answers something that isn't its JSON:
     * an empty answer would otherwise remove every book from the site.
     *
     * @return array{ok: bool, books: int, series: int, error: string, changed: bool, covers_waiting: int}
     */
    public function sync(): array
    {
        $lock = Cache::lock('loreport.books.sync', 300);
        if (! $lock->get()) {
            return ['ok' => false, 'books' => 0, 'series' => 0, 'error' => __('A sync is already running. Try again in a moment.'), 'changed' => false, 'covers_waiting' => 0];
        }

        try {
            $data = $this->books->data();
            $books = $this->fetchAll('books', $error);
            $series = $books === null ? null : $this->fetchAll('series', $error);
            if ($books === null || $series === null) {
                $data['state'] = ['checked_at' => time(), 'error' => $error] + $data['state'];
                $this->books->save($data);

                return ['ok' => false, 'books' => count($data['books']), 'series' => count($data['series']), 'error' => $error, 'changed' => false, 'covers_waiting' => 0];
            }

            $newBooks = [];
            foreach ($books as $row) {
                if (($book = Clean::book($row)) && $this->wanted($book)) {
                    $newBooks[$book['id']] = $book;
                }
            }
            $newSeries = [];
            foreach ($series as $row) {
                if (($one = Clean::series($row)) && $this->wanted($one)) {
                    $newSeries[$one['id']] = $one;
                }
            }

            $changed = $newBooks !== $data['books'] || $newSeries !== $data['series'] || $data['shape'] !== Books::SHAPE;
            $data['books'] = $newBooks;
            $data['series'] = $newSeries;
            [$data['covers'], $waiting, $coversChanged] = $this->covers($newBooks, $data['covers']);
            $data['state'] = ['checked_at' => time(), 'synced_at' => time(), 'error' => '', 'pen_name' => $this->books->penName()];
            $this->books->save($data);
            $this->removeUnusedCovers($data['covers']);

            if ($changed || $coversChanged) {
                $this->changed();
            }

            return ['ok' => true, 'books' => count($newBooks), 'series' => count($newSeries), 'error' => '', 'changed' => $changed || $coversChanged, 'covers_waiting' => $waiting];
        } finally {
            $lock->release();
        }
    }

    /**
     * A webhook: the record as GET /books/{id} or /series/{id} shows it (or,
     * for a deletion, only its id), checked by BookWebhook first.
     */
    public function apply(string $event, array $payload): bool
    {
        $data = $this->books->data();
        [$kind, $action] = array_pad(explode('.', $event, 2), 2, '');
        $key = $kind === 'book' ? 'books' : ($kind === 'series' ? 'series' : null);
        $record = (array) ($payload[$kind] ?? []);
        $id = (string) ($record['id'] ?? '');
        if ($key === null || ! preg_match(Clean::ID, $id)) {
            return false;
        }

        if ($action === 'deleted') {
            if (! isset($data[$key][$id])) {
                return false;
            }
            unset($data[$key][$id], $data['covers'][$id]);
        } else {
            $clean = $kind === 'book' ? Clean::book($record) : Clean::series($record);
            if (! $clean) {
                return false;
            }
            $held = $data[$key][$id]['updated_at'] ?? '';
            if ($held !== '' && $clean['updated_at'] !== '' && strtotime($held) > strtotime($clean['updated_at'])) {
                return false; // A retried delivery older than what's kept.
            }
            if (! $this->wanted($clean)) {
                // Moved to another pen name: no longer this site's.
                unset($data[$key][$id], $data['covers'][$id]);
            } else {
                $data[$key][$id] = $clean;
                if ($kind === 'book') {
                    [$data['covers']] = $this->covers([$id => $clean], $data['covers'], keepOthers: true);
                }
            }
        }
        $this->books->save($data);
        $this->removeUnusedCovers($data['covers']);
        $this->changed();

        return true;
    }

    /** Only the chosen pen name's books, when one is chosen. */
    private function wanted(array $record): bool
    {
        $penName = $this->books->penName();

        return $penName === '' || $record['pen_name_id'] === $penName;
    }

    /** Every page of GET /books or GET /series, or null (with $error) when LorePort couldn't be asked. */
    private function fetchAll(string $what, ?string &$error): ?array
    {
        $all = [];
        for ($page = 1; $page <= 50; $page++) {
            $query = http_build_query(array_filter(['per_page' => 100, 'page' => $page, 'pen_name' => $this->books->penName()]));
            $response = $this->client->request('GET', $what.'?'.$query, null, 20);
            if ($response['status'] === 200 && ! is_array($response['body']['data'] ?? null)) {
                $error = __('LorePort\'s answer wasn\'t readable. Nothing was changed; the next check tries again.');

                return null;
            }
            if ($response['status'] !== 200) {
                $error = $response['status'] === 403 && ($response['body']['error']['code'] ?? '') === 'missing_permission'
                    ? __('The API key needs the "Read books" permission (books:read). Make a new key in LorePort with it.')
                    : (string) $response['error'];

                return null;
            }
            foreach ($response['body']['data'] as $row) {
                if (is_array($row)) {
                    $all[] = $row;
                }
            }
            if (empty($response['body']['meta']['has_more'])) {
                break;
            }
        }

        return $all;
    }

    /**
     * Copies covers that changed. A cover kept by LorePort (with a hash) is
     * copied; one at another address is shown from there.
     *
     * @return array{0: array<string, string>, 1: int, 2: bool} covers (book id => file), how many still wait, whether any changed
     */
    private function covers(array $books, array $covers, bool $keepOthers = false): array
    {
        $kept = $keepOthers ? $covers : [];
        $budget = self::COVERS_PER_RUN;
        $waiting = 0;
        $changed = false;
        foreach ($books as $id => $book) {
            $hash = $book['cover']['hash'];
            $current = $covers[$id] ?? null;
            if ($hash === '' || $book['cover']['url'] === '') {
                $changed = $changed || $current !== null;
                unset($kept[$id]);

                continue;
            }
            if ($current !== null && str_starts_with($current, $hash.'.') && is_file(Books::coverPath($current))) {
                $kept[$id] = $current;

                continue;
            }
            if ($budget-- <= 0) {
                $waiting++;
                if ($current !== null && is_file(Books::coverPath($current))) {
                    $kept[$id] = $current; // The old cover until the new one is copied.
                }

                continue;
            }
            $file = $this->download($book['cover']['url'], $hash);
            if ($file !== null) {
                $kept[$id] = $file;
                $changed = true;
            } elseif ($current !== null && is_file(Books::coverPath($current))) {
                $kept[$id] = $current;
            }
        }

        return [$kept, $waiting, $changed];
    }

    /** Downloads one cover and checks it's the image LorePort described. */
    private function download(string $url, string $hash): ?string
    {
        $existing = glob(Books::dir().'/covers/'.$hash.'.*') ?: [];
        if ($existing !== []) {
            return basename($existing[0]);
        }
        try {
            $response = Http::timeout(15)->withUserAgent('LorePort-Statamic/'.Client::VERSION)->get($url);
        } catch (\Throwable) {
            return null;
        }
        $body = $response->body();
        $mime = strtolower(trim(explode(';', (string) $response->header('Content-Type'))[0]));
        if (! $response->successful() || ! isset(self::MIMES[$mime]) || strlen($body) > self::COVER_BYTES || ! hash_equals($hash, hash('sha256', $body))) {
            return null;
        }
        if (! is_dir(Books::dir().'/covers')) {
            mkdir(Books::dir().'/covers', 0775, true);
        }
        $file = $hash.'.'.self::MIMES[$mime];
        file_put_contents(Books::coverPath($file), $body);
        @chmod(Books::coverPath($file), 0664);

        return $file;
    }

    private function removeUnusedCovers(array $covers): void
    {
        $used = array_flip($covers);
        foreach (glob(Books::dir().'/covers/*') ?: [] as $path) {
            if (! isset($used[basename($path)])) {
                @unlink($path);
            }
        }
    }

    /**
     * After the books change: clears Statamic's static cache, so readers see
     * the change straight away, and tells the site (BooksChanged) for anything else.
     */
    private function changed(): void
    {
        if (config('statamic.static_caching.strategy') && class_exists(\Statamic\StaticCaching\Cacher::class)) {
            try {
                app(\Statamic\StaticCaching\Cacher::class)->flush();
            } catch (\Throwable $e) {
                report($e);
            }
        }
        event(new BooksChanged);
    }
}
