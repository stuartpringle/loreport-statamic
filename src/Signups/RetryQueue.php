<?php

namespace LorePort\Statamic\Signups;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;

/**
 * Signups that couldn't reach LorePort, kept in a small file under storage/
 * (not the cache, which deploys often clear), encrypted with the app key,
 * and retried with growing waits for up to a week. The reader's email and IP
 * address are kept only that long: older signups are dropped whenever the
 * file is read or written, whether or not the scheduler runs.
 */
class RetryQueue
{
    /** Signups kept waiting at most; when full, new ones are turned away (so a flood can't push out earlier readers). */
    public const LIMIT = 1000;

    /** Marks an encrypted file (files written before 0.3.0 are plain JSON). */
    private const ENCRYPTED = 'enc:';

    public function __construct(private ?string $path = null)
    {
    }

    public function path(): string
    {
        return $this->path ?? storage_path('app/loreport/signup-queue.json');
    }

    /** @return list<array{signup: array, attempts: int, first_at: int, next_at: int}> */
    public function all(): array
    {
        if (! is_file($this->path())) {
            return [];
        }

        return $this->current(self::decode((string) file_get_contents($this->path())));
    }

    public function count(): int
    {
        return count($this->all());
    }

    /** Adds a signup; false when the queue is full. */
    public function push(array $signup): bool
    {
        $added = false;
        $this->locked(function (array $items) use ($signup, &$added) {
            $items = $this->current($items);
            if (count($items) >= self::LIMIT) {
                Log::warning('[LorePort] The signup retry queue is full: a signup was turned away.');

                return $items;
            }
            $items[] = ['signup' => $signup, 'attempts' => 1, 'first_at' => now()->getTimestamp(), 'next_at' => now()->getTimestamp() + 300];
            $added = true;

            return $items;
        });

        return $added;
    }

    /**
     * Tries each signup whose time has come.
     *
     * @param  callable(array): bool  $send  true when the signup is done with (sent, or refused for good)
     * @param  int  $limit  at most this many sends in one go
     * @return array{sent: int, waiting: int, dropped: int}
     */
    public function retry(callable $send, int $limit = PHP_INT_MAX): array
    {
        if (! is_file($this->path())) {
            return ['sent' => 0, 'waiting' => 0, 'dropped' => 0];
        }

        $result = ['sent' => 0, 'waiting' => 0, 'dropped' => 0];
        $maxAge = (int) config('loreport.retry_days', 7) * 86400;

        $this->locked(function (array $items) use ($send, $maxAge, $limit, &$result) {
            $keep = [];
            $failed = false;
            foreach ($items as $item) {
                if (now()->getTimestamp() - (int) ($item['first_at'] ?? 0) > $maxAge) {
                    $result['dropped']++;
                    Log::warning('[LorePort] Gave up on a signup after '.config('loreport.retry_days', 7).' days.');

                    continue;
                }
                // After one failure LorePort is probably still down: leave the rest for next time.
                if ($failed || $limit <= 0 || (int) ($item['next_at'] ?? 0) > now()->getTimestamp()) {
                    $keep[] = $item;

                    continue;
                }
                $limit--;
                if ($send((array) ($item['signup'] ?? []))) {
                    $result['sent']++;

                    continue;
                }
                $failed = true;
                $item['attempts'] = (int) ($item['attempts'] ?? 1) + 1;
                $item['next_at'] = now()->getTimestamp() + min(86400, 300 * (2 ** min(10, $item['attempts'] - 1)));
                $keep[] = $item;
            }
            $result['waiting'] = count($keep);

            return $keep;
        });

        return $result;
    }

    /** Reads, changes and writes the file under an exclusive lock. */
    private function locked(callable $change): void
    {
        $dir = dirname($this->path());
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $handle = fopen($this->path(), 'c+');
        if ($handle === false) {
            Log::error('[LorePort] Couldn\'t open the signup retry queue at '.$this->path().'.');

            return;
        }

        try {
            flock($handle, LOCK_EX);
            $before = self::decode((string) stream_get_contents($handle));
            $items = $change(array_values(array_filter($before, 'is_array')));
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, self::ENCRYPTED.Crypt::encryptString(json_encode(array_values($items), JSON_UNESCAPED_SLASHES)));
            fflush($handle);
            @chmod($this->path(), 0660);
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }

    /** The signups still within their week. */
    private function current(array $items): array
    {
        $maxAge = (int) config('loreport.retry_days', 7) * 86400;

        return array_values(array_filter($items, fn ($item) => is_array($item) && now()->getTimestamp() - (int) ($item['first_at'] ?? 0) <= $maxAge));
    }

    private static function decode(string $contents): array
    {
        if (str_starts_with($contents, self::ENCRYPTED)) {
            try {
                $contents = Crypt::decryptString(substr($contents, strlen(self::ENCRYPTED)));
            } catch (DecryptException) {
                Log::warning('[LorePort] The signup retry queue couldn\'t be read (the app key changed), so it was emptied.');

                return [];
            }
        }
        $items = json_decode($contents, true);

        return is_array($items) ? array_values($items) : [];
    }
}
