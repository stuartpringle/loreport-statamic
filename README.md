# LorePort for Statamic

[![Tests](https://github.com/stuartpringle/loreport-statamic/actions/workflows/tests.yml/badge.svg)](https://github.com/stuartpringle/loreport-statamic/actions/workflows/tests.yml)

Newsletter signup forms for authors, connected to [LorePort](https://loreport.ca).

![A signup form placed in a book page's content](docs/screenshots/signup-form-in-content.png)

- **A signup form tag:** `{{ loreport:form }}`, in a card or plain look, stacked or on one line, matching your site's fonts and colours.
- **Forms in your content:** a "LorePort signup form" set for Bard and Replicator fields, so editors can place a form in a page without touching templates.
- **A "LorePort list" field** for blueprints, so each book or series page can sign readers up to its own list.
- **Tags:** tag readers by where they signed up (a book page, the footer, the contact form), for segments in LorePort.
- **Statamic forms:** add a "subscribe" checkbox to any form (a contact form, say). People who tick it are signed up; people who don't, never are.
- **A popup:** `{{ loreport:popup }}` once in your layout, opened by any button (`{{ loreport:popup_button }}`, or your own with `data-loreport-open`), and optionally on its own after a delay.
- **LorePort in the control panel:** your **Subscribers**, **Lists** and **Newsletters** (writing, sections, layouts, scheduling and results) are LorePort's own pages, shown in Statamic's control panel, so they're always the same as in LorePort. Plus a **Settings** page explaining forms and the popup, and a **dashboard widget** with the newest subscribers.

- **Multi-site and languages:** a default list per site, and readers' text in their site's language (French included).

Signups go to LorePort the same way its own forms do: double opt-in where the list uses it, and a consent record with the reader's IP address, browser and the wording they agreed to. If LorePort can't be reached, signups wait on your site and are retried for up to a week.

Works on every LorePort plan, the free one included: what you can do follows your plan, so free authors get the free things (signup forms, the popup, LorePort's pages in the control panel) and paid authors get the paid ones too. On the free plan, LorePort takes up to 60 requests a minute and 5,000 a day from your site, far more than signups need; if a busy day goes over, signups wait in the retry queue and go out the next day.

Requires Statamic 6 (Laravel 12 or 13) and PHP 8.2 or newer (8.3 with Laravel 13). Works in Antlers and Blade templates. Free; MIT licence.

## Install

```sh
composer require loreport/statamic
```

In LorePort, go to **Settings → API and webhooks** and create a key with the **lists:read** and **signups:write** permissions. Add **"Show your Dashboard, Newsletters, Subscribers and Books inside your website"** (`dashboard:embed`, plus this site's address on the key) to manage everything from the control panel, and **subscribers:read** for the dashboard widget. Then add the key to your site's `.env`:

```ini
LOREPORT_API_KEY=lp_...
```

Or paste it into **LorePort → Settings → Connect** in the control panel: it's checked with LorePort and stored encrypted under `storage/` (a key in `.env` always wins). Either way the key stays on your server. It isn't stored in the addon settings, which Statamic saves to a file that is usually committed to git.

To connect the site to a different LorePort account or pen name, use **Disconnect** on the same page: it revokes the key in LorePort (unless you untick that), and forgets the key, the list choices in Settings and any signups still waiting to be sent. A key in `.env` is disconnected by removing it there.

Then, in the control panel, open **Addons → LorePort → Settings** and choose a **default list**.

## The signup form

```antlers
{{ loreport:form }}
```

| Parameter | |
|---|---|
| `list` | A list ID, or a LorePort list field: `:list="newsletter_list"`. Defaults to the list in Settings. |
| `title` | A heading above the form. |
| `description` | A line under the heading. |
| `button` | The button text. Default "Subscribe". |
| `name` | `false` to ask for the email address only. |
| `layout` | `stacked` (default) or `inline`: email and button on one line, stacking on phones. |
| `style` | `card` (default, a soft panel) or `plain` (just the fields, for footers and sidebars). |
| `tags` | LorePort tags for readers who sign up here: `tags="Starling Gambit page, Website"`, or a Taggable field: `:tags="newsletter_tags"`. See [Tags](#tags). |
| `class` | Extra CSS classes. |
| `assets` | `false` to leave out the addon's stylesheet and script, if you style the form yourself. |

```antlers
{{ loreport:form
    title="Get the next chapter first"
    description="New books, early chapters and the occasional giveaway."
    layout="inline"
    name="false"
}}
```

Readers tick an unticked consent checkbox showing the list's consent statement from LorePort (or a plain one if the list has none); the form isn't sent without it. The form works without JavaScript. With it, the form is sent in the background and the answer appears in place.

### Styling

The form takes its fonts and text colour from your site, and every rule has zero specificity (`:where()`), so your own CSS always wins. To adjust it, set these on `.loreport-signup` (or any parent):

```css
.loreport-signup {
    --loreport-accent: #7c3aed;       /* button and focus ring */
    --loreport-accent-text: #fff;     /* text on the button */
    --loreport-radius: 16px;          /* the card's corners */
    --loreport-field-radius: 999px;   /* fields and button: pill-shaped */
}
```

### Your own markup

As a tag pair, `loreport:form` gives your markup what it needs:

```antlers
{{ loreport:form list="LIST_ID" }}
    <form method="post" action="{{ action }}" id="{{ id }}">
        {{ fields }}
        <label>Email <input type="email" name="{{ email_field }}" required></label>
        <label>Name <input type="text" name="{{ name_field }}"></label>
        <button>Join</button>
        <label><input type="checkbox" name="{{ consent_field }}" value="1" required> {{ consent }}</label>
        {{ if message }}<p>{{ message }}</p>{{ /if }}
    </form>
{{ /loreport:form }}
```

`{{ fields }}` holds the hidden fields (the signed token and the spam trap): keep it inside the form. `{{ id }}` is the form's ID on the page: put it on the form, so a reader without JavaScript comes back to it, and `{{ message }}` only shows in the form that was sent. The consent checkbox is required: signups without it ticked are refused.

## Forms in your content (Bard and Replicator)

Editors can place a signup form anywhere in a page's content:

1. In the blueprint, edit your Bard or Replicator field and add a set (say, handle `signup`, "LorePort signup").
2. In the set's fields, **import** the fieldset **LorePort signup form** (`loreport::signup_form`). It gives the set a list, tags, heading, description, button text, look, layout and "Ask for a name".
3. In your template, show the set with `{{ loreport:set }}` inside the field's loop:

```antlers
{{ content }}
    {{ if type == "text" }}
        {{ text }}
    {{ elseif type == "signup" }}
        {{ loreport:set }}
    {{ /if }}
{{ /content }}
```

If your sets each have a partial (`{{ partial :src="'sets/'.type" }}`), put `{{ loreport:set }}` in `resources/views/sets/signup.antlers.html`. Fields left empty use the defaults (the default list from Settings, a stacked card asking for a name). Parameters given to `{{ loreport:set }}` win over the set's fields.

![The LorePort signup set in a Bard field](docs/screenshots/cp-bard-set.png)

## A popup

Put the popup in your layout once (it takes the same parameters as `loreport:form`):

```antlers
{{ loreport:popup title="Join the newsletter" description="New books first, and the occasional giveaway." }}
```

Then open it from anywhere:

```antlers
{{ loreport:popup_button text="Get the newsletter" }}

{{# Or your own button or link: #}}
<button data-loreport-open class="my-button">Join the Signal</button>
<a href="#loreport-popup">Newsletter</a>
```

| Popup parameter | |
|---|---|
| `delay` | Seconds before it opens on its own (default from Settings → Popup, else `0`: only from a button). Once someone closes it or signs up, it won't open on its own again for 30 days. |
| `id` | For more than one popup: `id="books"`, opened with `data-loreport-open="books"`. |

![The popup, taking its colours from the page](docs/screenshots/popup.png)

The popup closes with Escape, the close button or a click outside, keeps keyboard focus inside while open, and takes its background from your page (so it suits dark sites). To choose the background yourself: `dialog.loreport-popup { --loreport-popup-bg: #111827; }`.

`loreport:popup_button` takes `text`, `class` (your own classes replace the built-in look) and `popup` (which popup). As a pair, its content becomes the button's.

## A list per entry

Add a **LorePort list** field to a blueprint (for example `newsletter_list` on your books), then:

```antlers
{{ loreport:form :list="newsletter_list" }}
```

Entries without a list chosen use the default list.

## Tags

Tags in LorePort say where a reader came from, so you can send to "everyone who signed up on the *Starling Gambit* page". New tags are created in LorePort the first time they're used.

- **On a form or popup:** `{{ loreport:form tags="Starling Gambit page" }}`, or from a Taggable field on the entry: `{{ loreport:form :tags="newsletter_tags" }}`.
- **In a Bard or Replicator set:** the set's **Tags** field.
- **On a Statamic form:** the **Tags** column in **Addons → LorePort → Settings → Statamic forms**.
- **On every signup from the site:** **Tags for every signup** in Settings (for example "Website"), added on top of the form's own.

Up to 10 per signup, 64 characters each. They travel inside the form's signed token, so readers can't change or add to them. Tags are added even when the reader is already subscribed, so someone who signs up on two book pages gets both.

## Statamic forms

1. Add a **Checkboxes** or **Toggle** field to the form, for example handle `subscribe` with the option "Email me news about new books".
2. In **Addons → LorePort → Settings → Statamic forms**, add the form, choose its list, and enter the consent field's handle. If your fields aren't called `email` and `name`, enter their handles too (`first_name, last_name` works for the name). Add **Tags** to tag the people it signs up.

Only submissions with the box ticked are signed up, after Statamic's own validation and honeypot.

## Blade

The tags work in Blade templates with Statamic's `<s:...>` syntax. Parameters starting with `:` take PHP values:

```blade
<s:loreport:form title="Get the next chapter first" layout="inline" :tags="['Starling Gambit page']" />
<s:loreport:form :list="$newsletter_list" :name="false" />

{{-- In the layout, once: --}}
<s:loreport:popup title="Join the newsletter" />
<s:loreport:popup_button text="Get the newsletter" />
```

The tag pair works too: `<s:loreport:form list="LIST_ID"> ... </s:loreport:form>`, with the variables listed under [Your own markup](#your-own-markup).

## Multi-site and languages

- **A list per site:** in **Addons → LorePort → Settings → A default list per site**, choose a list for any site (a French site, say). Forms on that site use it unless the tag names a list.
- **Readers' language:** the form, the popup and the answers readers see follow the site's language (`lang` in `config/statamic/sites.php`). The addon includes French. For other languages, or to change any wording, add the English text as keys to your site's `lang/{language}.json`, which wins over the addon's own:

```json
{
    "Subscribe": "Abonneren",
    "You're subscribed. Thank you!": "Je bent aangemeld. Bedankt!"
}
```

The consent statement comes from the list in LorePort, so give each language's site its own list with its own wording. Headings and button text you set on a tag, a set or in Settings are used as written, so give each site's templates their own.

## Spam and limits

Signup forms use a hidden honeypot field, a signed token that also spots bots posting within two seconds, and a limit of five signups per IP address in ten minutes (`config/loreport.php`). They don't use Laravel's CSRF token, which goes stale on statically cached pages, so the form works with full static caching.

## When LorePort can't be reached

The reader is thanked and the signup is kept in `storage/app/loreport/signup-queue.json` (encrypted with the app key), then retried with growing waits for up to a week. Signups older than that are dropped whenever the file is read, even without the scheduler. If the queue is full (1,000), new signups are turned away rather than earlier ones dropped. A signup for a list that no longer exists isn't retried. They're sent:

- by the scheduler every five minutes (`php artisan schedule:run` in cron), or by hand with `php please loreport:retry`;
- and, on sites without the scheduler, whenever the next signup goes through.

The control panel page shows how many are waiting.

Pages with forms never wait on LorePort: the lists are kept in the cache and refreshed after the page has been sent, and a failed refresh isn't tried again for five minutes.

**Behind a proxy or CDN,** make sure Laravel trusts it (`trustProxies` in `bootstrap/app.php`): otherwise every reader seems to come from the proxy, the per-visitor limit applies to everyone together, and consent records hold the proxy's address. The Settings page warns when it sees this.

## Privacy

Signups send the reader's email address, name (if given), IP address and browser to LorePort to record their consent. Suggested privacy-policy wording:

> When you sign up for our newsletter, your email address, name, IP address and browser are sent to LorePort, our newsletter service, to send you the newsletter and keep a record of your consent. If LorePort can't be reached at that moment, these details are kept on this website for up to a week until they can be sent.

## Configuration

Publish the config file to change the defaults:

```sh
php artisan vendor:publish --tag=loreport-config
```

| | |
|---|---|
| `LOREPORT_API_KEY` | Your API key. |
| `LOREPORT_API_URL` | LorePort's address. Change it only to test against a development copy. |
| `timeout` | Seconds to wait for LorePort (8). |
| `signups_per_ip` | Signups per IP address in ten minutes (5). |
| `signups_per_hour` | Signups from the whole site in an hour, forms and Statamic forms together (100), so a bot with many addresses can't make LorePort email strangers in your name. The same address isn't sent twice in ten minutes, and a form shown more than 30 days ago asks the reader to reload the page. |
| `retry_days` | How long waiting signups are retried (7). |

## The control panel

The control panel's nav has a **LorePort** section:

- **Dashboard, Newsletters** (with Surveys & polls, Sections & layouts and Link clicks), **Subscribers** (with Lists and Signup links) and **Books:** LorePort's own pages, shown in a frame. The section comes from LorePort itself (`GET /embed-menu`, cached for a day), so new LorePort pages appear without an addon update; until the site is connected, or if LorePort can't be reached, the addon shows these pages. LorePort's own settings (pen names, sending, plan and billing, API keys) stay in LorePort: use **Open LorePort** on the addon's Settings page. For these pages, the API key needs the **"Show your Dashboard, Newsletters, Subscribers and Books inside your website"** permission, and in LorePort (Settings → API and webhooks) the key's **website** must be this site's address: only that site can show the pages. Each time a page opens, the addon asks LorePort for a one-use sign-in link; in the frame you act as the person who created the key. If the frame's session ends (after a long idle spell), it signs in again by itself and reopens the same page.
- **Settings:** whether the connection works, how to add forms and the popup, and your list IDs.

![LorePort's Subscribers page inside the control panel](docs/screenshots/cp-subscribers.png)

For the **dashboard widget**, add it in `config/statamic/cp.php`:

```php
'widgets' => [
    ['type' => 'loreport', 'width' => 50],   // 'count' => 5, 8 or 10 newest subscribers
],
```

## Permissions

Super users see everything. For other roles, **Use LorePort** shows the LorePort pages and widget (in the frame they act in LorePort as the person who created the API key, so give it only to people who should manage your newsletter), and **Edit LorePort settings** allows changing the settings.

## Developing

```sh
composer install
vendor/bin/phpunit
```

GitHub Actions runs the tests on PHP 8.2 to 8.5 with Laravel 12 and 13 on every push, and weekly to catch new Statamic and Laravel releases.
