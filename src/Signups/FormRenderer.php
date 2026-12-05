<?php

namespace LorePort\Statamic\Signups;

use LorePort\Statamic\Client;

/**
 * Builds the signup form's HTML. Plain Laravel, no Statamic: LorePort's own
 * author sites reuse it.
 */
class FormRenderer
{
    private int $count = 0;

    public function __construct(private Client $client)
    {
    }

    /**
     * @param  array{list: string, title?: string, description?: string, button?: string, name?: bool, layout?: string, style?: string, class?: string, source?: string, tags?: list<string>, site?: string}  $options
     */
    public function render(array $options): string
    {
        $listId = (string) $options['list'];
        $id = $this->nextId();
        $list = $this->client->findList($listId);

        $status = self::statusFor($id);

        return view('loreport::form', [
            'id' => $id,
            'action' => self::actionUrl('signup'),
            'token' => FormToken::make($listId, null, Tags::clean($options['tags'] ?? [])),
            'source' => mb_substr((string) ($options['source'] ?? ''), 0, 80),
            'site' => preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($options['site'] ?? '')),
            'title' => trim((string) ($options['title'] ?? '')),
            'description' => trim((string) ($options['description'] ?? '')),
            'button' => trim((string) ($options['button'] ?? '')) ?: __('Subscribe'),
            'showName' => (bool) ($options['name'] ?? true),
            'layout' => ($options['layout'] ?? '') === 'inline' ? 'inline' : 'stacked',
            'style' => ($options['style'] ?? '') === 'plain' ? 'plain' : 'card',
            'class' => trim(preg_replace('/[^A-Za-z0-9_ -]/', '', (string) ($options['class'] ?? ''))),
            'consent' => Signups::consentText($list, \Statamic\Facades\Site::current()?->name()),
            'status' => $status,
            // The stylesheet and script once per page, with the first form.
            'assets' => $this->count === 1 && ($options['assets'] ?? true),
            'cssUrl' => self::actionUrl('form.css').'?v='.Client::assetVersion('form.css'),
            'jsUrl' => self::actionUrl('form.js').'?v='.Client::assetVersion('form.js'),
        ])->render();
    }

    /**
     * The form in a popup, opened by any [data-loreport-open] button or link
     * to #loreport-popup, and on its own after $options['delay'] seconds.
     */
    public function renderPopup(array $options): string
    {
        $id = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($options['id'] ?? '')) ?: 'loreport-popup';

        return view('loreport::popup', [
            'popupId' => $id,
            'delay' => max(0, (int) ($options['delay'] ?? 0)),
            'label' => trim((string) ($options['title'] ?? '')) ?: __('Newsletter signup'),
            'form' => $this->render(['style' => 'plain'] + $options),
        ])->render();
    }

    /** The next form's ID on this page (built-in forms and tag pairs share the count). */
    public function nextId(): string
    {
        $this->count++;

        return 'loreport-signup-'.$this->count;
    }

    /** The answer to show in one form after a plain (no JavaScript) post: only in the form that was sent. */
    public static function statusFor(string $id): string
    {
        $status = request()->query('loreport_form') === $id ? (string) request()->query('loreport_status', '') : '';

        return in_array($status, Signups::STATUSES, true) ? $status : '';
    }

    /** Addresses under Statamic's action prefix, such as /!/loreport/signup. */
    /**
     * A path, not a full URL: behind a proxy that Laravel doesn't trust, url()
     * gives the container's own address (http://127.0.0.1:port), which visitors
     * can't reach. A path always posts to the site the visitor is on.
     */
    public static function actionUrl(string $path): string
    {
        return rtrim(request()->getBaseUrl(), '/').'/'.trim((string) config('statamic.routes.action', '!'), '/').'/loreport/'.$path;
    }
}
