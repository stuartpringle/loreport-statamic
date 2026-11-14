<?php

namespace LorePort\Statamic;

/**
 * Subscribers through LorePort's API (needs "subscribers:read", and
 * "subscribers:write" to change anything). Plain Laravel, no Statamic.
 */
class Subscribers
{
    public const STATUSES = ['subscribed', 'pending', 'unsubscribed'];

    public function __construct(private Client $client)
    {
    }

    /**
     * One page of subscribers.
     *
     * @return array{ok: bool, error: string|null, status: int, data: list<array>, meta: array}
     */
    public function search(array $filters, int $page = 1, int $perPage = 25): array
    {
        $query = array_filter([
            'search' => trim((string) ($filters['search'] ?? '')),
            'list' => Settings::listId($filters['list'] ?? ''),
            'status' => in_array($filters['status'] ?? '', self::STATUSES, true) ? $filters['status'] : '',
            'sort' => 'joined',
            'dir' => 'desc',
            'page' => max(1, $page),
            'per_page' => min(100, max(1, $perPage)),
        ], fn ($value) => $value !== '' && $value !== null);

        $response = $this->client->request('GET', 'subscribers?'.http_build_query($query));

        return [
            'ok' => $response['status'] === 200,
            'error' => $response['error'],
            'status' => $response['status'],
            'data' => (array) ($response['body']['data'] ?? []),
            'meta' => (array) ($response['body']['meta'] ?? []),
        ];
    }

    public function find(string $id): ?array
    {
        $response = $this->client->request('GET', 'subscribers/'.rawurlencode($id));

        return $response['status'] === 200 ? (array) ($response['body']['data'] ?? []) : null;
    }

    /**
     * Adds someone the author has consent from (subscribed straight away), or
     * sends them LorePort's confirmation email like a signup form would.
     *
     * @return array{ok: bool, message: string}
     */
    public function add(string $email, ?string $name, string $listId, bool $alreadyAgreed, string $consentText = '', ?string $ip = null): array
    {
        $body = array_filter([
            'email' => trim($email),
            'name' => $name !== null && trim($name) !== '' ? trim($name) : null,
            'list_id' => $listId,
        ], fn ($value) => $value !== null);

        $response = $alreadyAgreed
            ? $this->client->request('POST', 'subscribers', $body + ['consent' => true] + (trim($consentText) !== '' ? ['consent_text' => trim($consentText)] : []))
            : $this->client->request('POST', 'signups', $body + ['source' => 'statamic:control-panel'] + ($ip ? ['ip' => $ip] : []));

        if (in_array($response['status'], [200, 201], true)) {
            return ['ok' => true, 'message' => match ($response['body']['outcome'] ?? '') {
                'pending_confirmation' => __(':email has been sent a confirmation email.', ['email' => $body['email']]),
                'subscribed' => __(':email is subscribed.', ['email' => $body['email']]),
                default => __(':email was already subscribed.', ['email' => $body['email']]),
            }];
        }

        return ['ok' => false, 'message' => self::error($response)];
    }

    /** @return array{ok: bool, message: string} */
    public function update(string $id, array $changes): array
    {
        $changes = array_intersect_key($changes, ['name' => 1, 'email' => 1]);
        $response = $this->client->request('PATCH', 'subscribers/'.rawurlencode($id), $changes);

        return $response['status'] === 200
            ? ['ok' => true, 'message' => __('Saved.')]
            : ['ok' => false, 'message' => self::error($response)];
    }

    /** From one list, or every list when $listId is null. @return array{ok: bool, message: string} */
    public function unsubscribe(string $id, ?string $listId = null): array
    {
        $response = $this->client->request('POST', 'subscribers/'.rawurlencode($id).'/unsubscribe', $listId ? ['list_id' => $listId] : []);

        return $response['status'] === 200
            ? ['ok' => true, 'message' => __('Unsubscribed.')]
            : ['ok' => false, 'message' => self::error($response)];
    }

    /** @return array{ok: bool, message: string} */
    public function tag(string $id, string $tag): array
    {
        $response = $this->client->request('POST', 'subscribers/'.rawurlencode($id).'/tags', ['tag' => mb_substr(trim($tag), 0, 100)]);

        return $response['status'] === 200
            ? ['ok' => true, 'message' => __('Tag added.')]
            : ['ok' => false, 'message' => self::error($response)];
    }

    /** @return array{ok: bool, message: string} */
    public function untag(string $id, string $tag): array
    {
        $response = $this->client->request('DELETE', 'subscribers/'.rawurlencode($id).'/tags/'.rawurlencode($tag));

        return $response['status'] === 200
            ? ['ok' => true, 'message' => __('Tag removed.')]
            : ['ok' => false, 'message' => self::error($response)];
    }

    /**
     * A subscriber as one row: their overall status and their lists by name.
     *
     * @param  array<string, string>  $listNames  list ID => name
     */
    public static function summary(array $subscriber, array $listNames = []): array
    {
        $lists = [];
        $statuses = [];
        foreach ((array) ($subscriber['lists'] ?? []) as $membership) {
            $status = (string) ($membership['status'] ?? '');
            $statuses[] = $status;
            $lists[] = [
                'id' => (string) ($membership['list_id'] ?? ''),
                'name' => $listNames[$membership['list_id'] ?? ''] ?? (string) ($membership['list_id'] ?? ''),
                'status' => $status,
            ];
        }

        return [
            'id' => (string) ($subscriber['id'] ?? ''),
            'email' => (string) ($subscriber['email'] ?? ''),
            'name' => isset($subscriber['name']) && $subscriber['name'] !== '' ? (string) $subscriber['name'] : null,
            'status' => in_array('subscribed', $statuses, true) ? 'subscribed' : (in_array('pending', $statuses, true) ? 'pending' : 'unsubscribed'),
            'lists' => $lists,
            'tags' => array_values(array_filter((array) ($subscriber['tags'] ?? []), 'is_string')),
            'opens' => $subscriber['newsletters_opened'] ?? null,
            'clicks' => $subscriber['link_clicks'] ?? null,
            'joined' => $subscriber['created_at'] ?? null,
        ];
    }

    /** LorePort's error, or a plain one when it couldn't be reached. */
    public static function error(array $response): string
    {
        if ($response['status'] === 0) {
            return __('LorePort couldn\'t be reached. Please try again in a moment.');
        }
        if ($response['status'] === 403) {
            return __('The API key doesn\'t allow this. In LorePort, give it the "subscribers:write" permission.');
        }
        $fields = (array) ($response['body']['error']['fields'] ?? []);
        $first = $fields ? (array) reset($fields) : [];

        return (string) ($first[0] ?? $response['error'] ?? __('Something went wrong.'));
    }
}
