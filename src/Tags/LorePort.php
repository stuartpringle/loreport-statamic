<?php

namespace LorePort\Statamic\Tags;

use LorePort\Statamic\Client;
use LorePort\Statamic\Settings;
use LorePort\Statamic\Signups\FormRenderer;
use LorePort\Statamic\Signups\PopupExtras;
use LorePort\Statamic\Signups\FormToken;
use Statamic\Facades\User;
use Statamic\Tags\Tags;

/**
 * {{ loreport:form }}: a signup form.
 *
 * Parameters (all optional):
 *   list         a list ID, or a "LorePort list" field (:list="newsletter_list"); defaults to the one in Settings
 *   title        a heading above the form
 *   description  a line under the heading
 *   button       the button text (default "Subscribe")
 *   name         false to ask for the email address only
 *   layout       stacked (default) or inline (email and button on one line)
 *   style        card (default) or plain
 *   tags         LorePort tags to add to readers who sign up here: "Book 2 page, Website",
 *                or a Taggable field (:tags="newsletter_tags")
 *   class        extra CSS classes
 *   assets       false to leave out the stylesheet and script (if you include them yourself)
 *
 * As a tag pair, {{ loreport:form }} ... {{ /loreport:form }} gives your own
 * markup the variables it needs: action, token, field names, consent, and
 * {{ fields }} for the hidden ones. See the README.
 */
class LorePort extends Tags
{
    use Concerns\BookTags;
    use Concerns\PressKitTags;
    use Concerns\ProgressTags;

    protected static $handle = 'loreport';

    /** {{ loreport }} is the same as {{ loreport:form }}. */
    public function index()
    {
        return $this->form();
    }

    public function form()
    {
        $listId = Settings::listId($this->params->get('list')) ?: Settings::defaultList();
        $client = app(Client::class);

        if (! $client->configured() || $listId === '') {
            return $this->setupNotice();
        }

        if ($this->isPair) {
            $list = $client->findList($listId);
            $token = FormToken::make($listId, null, $this->tags());
            $renderer = app(FormRenderer::class);
            $id = $renderer->nextId();
            $status = FormRenderer::statusFor($id);

            return $this->parse([
                'action' => FormRenderer::actionUrl('signup'),
                'token' => $token,
                'email_field' => 'loreport_email',
                'name_field' => 'loreport_name',
                'id' => $id,
                'consent' => \LorePort\Statamic\Signups\Signups::consentText($list, \Statamic\Facades\Site::current()?->name()),
                'consent_field' => 'loreport_consent',
                'list_name' => (string) ($list['name'] ?? ''),
                'status' => $status,
                'message' => $status !== '' ? \LorePort\Statamic\Signups\Signups::message($status) : '',
                'fields' => '<input type="hidden" name="loreport_form" value="'.e($id).'">'
                    .'<input type="hidden" name="loreport_token" value="'.e($token).'">'
                    .'<input type="hidden" name="loreport_source" value="'.e($this->source()).'">'
                    .'<input type="hidden" name="loreport_site" value="'.e(self::site()).'">'
                    .'<div style="position:absolute;left:-9999px" aria-hidden="true"><input type="text" name="loreport_website" tabindex="-1" autocomplete="off"></div>'
                    .\LorePort\Statamic\Signups\Turnstile::widget(),
            ]);
        }

        return app(FormRenderer::class)->render($this->formOptions($listId));
    }

    private function formOptions(string $listId): array
    {
        return [
            'list' => $listId,
            'title' => (string) $this->params->get('title', ''),
            'description' => (string) $this->params->get('description', ''),
            'button' => (string) $this->params->get('button', ''),
            'name' => $this->params->bool('name', true),
            'layout' => (string) $this->params->get('layout', 'stacked'),
            'style' => (string) $this->params->get('style', 'card'),
            'class' => (string) $this->params->get('class', ''),
            'form_class' => (string) $this->params->get('form_class', ''),
            'assets' => $this->params->bool('assets', true),
            'source' => $this->source(),
            'tags' => $this->tags(),
            'site' => self::site(),
        ];
    }

    /** The site the page belongs to, so the answer comes back in its language. */
    private static function site(): string
    {
        return \Statamic\Facades\Site::current()?->handle() ?? '';
    }

    /** @return list<string> */
    private function tags(): array
    {
        return \LorePort\Statamic\Signups\Tags::clean($this->params->get('tags'));
    }

    /**
     * {{ loreport:set }}: the form from a Bard or Replicator set that imports
     * the "LorePort signup form" fieldset (loreport::signup_form), so editors
     * can place forms in content. Use it inside the field's loop, for example
     * {{ content }}{{ if type == "signup" }}{{ loreport:set }}{{ /if }}{{ /content }}.
     * Tag parameters, if given, win over the set's fields.
     */
    public function set()
    {
        $value = function (string $field) {
            $value = $this->context->get('signup_'.$field);
            // A field never filled in (raw null) keeps the default: a toggle would say false.
            if (is_object($value) && method_exists($value, 'raw') && $value->raw() === null) {
                return null;
            }
            $value = is_object($value) && method_exists($value, 'value') ? $value->value() : $value;

            return $value === '' ? null : $value;
        };

        foreach (['list', 'tags', 'title', 'description', 'button', 'layout', 'style', 'name'] as $field) {
            if (! $this->params->has($field) && ($fromSet = $value($field)) !== null) {
                $this->params->put($field, $field === 'name' ? (bool) $fromSet : $fromSet);
            }
        }

        return $this->form();
    }

    /**
     * {{ loreport:turnstile }}: Cloudflare Turnstile's widget, for inside a
     * Statamic form that signs people up (Settings → Statamic forms). Nothing
     * when Turnstile is off. LorePort's own forms include it themselves.
     */
    public function turnstile(): string
    {
        return \LorePort\Statamic\Signups\Turnstile::widget();
    }

    /**
     * {{ loreport:popup }}: the form in a popup. Put it once in the layout;
     * buttons and links open it with data-loreport-open (or href="#loreport-popup").
     * Takes the form's parameters, plus:
     *   delay  seconds before it opens on its own (default 0: only when a button opens it);
     *          once closed or signed up, it doesn't open on its own again for 30 days
     *   id     to have more than one popup (data-loreport-open="that-id")
     *   hash   an address hash that opens it, on arrival and when a link changes it:
     *          hash="newsletter" opens it at /#newsletter (default: the popup's id)
     *   exit, touch_delay, touch_views, dismiss_days, signed_up_days (0: for good),
     *   image (an address or asset), image_alt, book (a LorePort book's slug: its cover),
     *   note (with {words} linked to privacy="/privacy"), skip (paths, one per line, * for any):
     *          as in Settings → Popup, which gives the defaults
     */
    public function popup()
    {
        $listId = Settings::listId($this->params->get('list')) ?: Settings::defaultList();
        if (! app(Client::class)->configured() || $listId === '') {
            return $this->setupNotice();
        }

        // Settings → Popup gives the defaults; the tag's own parameters win.
        $options = $this->formOptions($listId);
        $options['title'] = $options['title'] !== '' ? $options['title'] : (string) (Settings::get('popup_title') ?: __('Join the newsletter'));
        $options['description'] = $options['description'] !== '' ? $options['description'] : (string) Settings::get('popup_description', '');

        $int = fn (string $param, string $setting, int $default) => $this->params->has($param)
            ? $this->params->int($param, $default)
            : (is_numeric(Settings::get($setting)) ? (int) Settings::get($setting) : $default);
        $text = fn (string $param, string $setting) => $this->params->has($param)
            ? $this->params->get($param)
            : Settings::get($setting, '');
        $signedUpAlways = $this->params->has('signed_up_days') ? $this->params->int('signed_up_days', 365) === 0 : (bool) Settings::get('popup_signed_up_always', false);

        return app(FormRenderer::class)->renderPopup($options + [
            'id' => (string) $this->params->get('id', 'loreport-popup'),
            'delay' => $int('delay', 'popup_delay', 0),
            'hash' => (string) $this->params->get('hash', ''),
            'exit' => $this->params->has('exit') ? $this->params->bool('exit') : (bool) Settings::get('popup_exit_intent', false),
            'touch_delay' => $int('touch_delay', 'popup_touch_delay', 30),
            'touch_views' => $int('touch_views', 'popup_touch_views', 2),
            'dismiss_days' => $int('dismiss_days', 'popup_dismiss_days', 7),
            'signed_up_days' => $signedUpAlways ? 0 : max(1, $int('signed_up_days', 'popup_signed_up_days', 365)),
            'image' => PopupExtras::image($text('image', 'popup_image'), (string) $text('book', 'popup_book'), (string) $this->params->get('image_alt', '')),
            'note' => PopupExtras::note((string) $text('note', 'popup_note'), (string) $text('privacy', 'popup_privacy_url')),
            'skip' => PopupExtras::skipped(request()->path(), (string) $text('skip', 'popup_skip')),
        ]);
    }

    /**
     * {{ loreport:popup_button }}: a button that opens the popup.
     *   text   the button text (default "Get the newsletter"), or use it as a pair for your own content
     *   class  your own classes (replaces the built-in look)
     *   popup  which popup, if there's more than one
     */
    public function popupButton()
    {
        $text = $this->isPair ? (string) $this->parse() : e((string) $this->params->get('text', __('Get the newsletter')));
        $class = preg_replace('/[^A-Za-z0-9_ :\/\[\]().-]/', '', (string) $this->params->get('class', 'loreport-popup-button'));
        $popup = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $this->params->get('popup', ''));

        return '<button type="button" class="'.e($class).'" data-loreport-open="'.e($popup).'">'.$text.'</button>';
    }

    /** The page the form is on, recorded with the signup (for example "/books/starling"). */
    private function source(): string
    {
        $url = $this->context->get('url');
        $url = is_object($url) && method_exists($url, 'value') ? $url->value() : $url;

        return is_string($url) ? $url : '/'.ltrim(request()->path(), '/');
    }

    /** Only people who can change settings see why the form isn't showing. */
    private function setupNotice(): string
    {
        if (! User::current()?->can('edit '.Settings::PACKAGE.' settings')) {
            return '';
        }

        return '<p class="loreport-signup__setup" style="padding:.75em 1em;border:1px dashed currentColor;border-radius:8px;opacity:.8">'
            .e(__('LorePort signup form: connect LorePort (LorePort → Settings → Connect in the control panel, or LOREPORT_API_KEY in .env) and choose a default list, or give the tag a list. Only people who can change the settings see this.'))
            .'</p>';
    }
}
