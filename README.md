# LorePort for Statamic

[![Tests](https://github.com/stuartpringle/loreport-statamic/actions/workflows/tests.yml/badge.svg)](https://github.com/stuartpringle/loreport-statamic/actions/workflows/tests.yml)

Newsletter signup forms for authors, connected to [LorePort](https://loreport.ca).

![A signup form placed in a book page's content](docs/screenshots/signup-form-in-content.png)

- **A signup form tag:** `{{ loreport:form }}`, in a card or plain look, stacked or on one line, matching your site's fonts and colours.
- **Forms in your content:** a "LorePort signup form" set for Bard and Replicator fields, so editors can place a form in a page without touching templates.
- **A "LorePort list" field** for blueprints, so each book or series page can sign readers up to its own list.
- **Tags:** tag readers by where they signed up (a book page, the footer, the contact form), for segments in LorePort.
- **Statamic forms:** add a "subscribe" checkbox to any form (a contact form, say). People who tick it are signed up; people who don't, never are.
- **A popup:** `{{ loreport:popup }}` once in your layout, opened by any button (`{{ loreport:popup_button }}`, or your own with `data-loreport-open`), a link to its address hash, and optionally on its own: after a delay or when the visitor moves to leave, with phones treated gently, an image such as a book cover, and a privacy note.
- **Spam protection** without captchas, plus optional Cloudflare Turnstile for sites bots have found.
- **LorePort in the control panel:** your **Subscribers**, **Lists** and **Newsletters** (writing, sections, layouts, scheduling and results) are LorePort's own pages, shown in Statamic's control panel, so they're always the same as in LorePort. Plus a **Settings** page explaining forms and the popup, and a **dashboard widget** with the newest subscribers.

- **Your books, from LorePort:** your books and series copied to your site and kept up to date as you edit them in LorePort: a grid of covers with buy buttons, one book, a series, a whole book page with praise, a signup form, a sample and mood boards. Plus progress bars for the books you're writing ("62% drafted") and your press kit. Tags for Antlers and Blade, or pairs for your own markup.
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
| `form_class` | Classes on the `<form>` element itself, for example `form_class="nocaptcha"` so a captcha addon that attaches to every form leaves this one alone. |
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
| `delay` | Seconds before it opens on its own on computers (default from Settings → Popup, else `0`: only from a button). |
| `exit` | `true`: on computers, also open when the pointer leaves through the top of the window (after a few seconds on the page). |
| `touch_delay`, `touch_views` | Phones and tablets: seconds before it opens (30) and from which page of the visit (2). Google ranks a page lower when a popup covers it as soon as someone arrives from a search. `touch_delay="0"`: never on its own. |
| `dismiss_days` | After someone closes it, how long it stays away (7; `0`: it can open again on the next page). |
| `signed_up_days` | After someone signs up through any LorePort form on the site, or arrives from one of your LorePort newsletters, how long it stays away (365; `0`: for good). |
| `image` | An image beside the form (above it on phones): an address, an asset field (`:image="cover"`) or `container::path`. `image_alt` for its text. |
| `book` | A LorePort book's slug: its cover is the image (with Books on). |
| `note` | A line under the form; words in `{braces}` link to `privacy="/privacy"`. `<em>`, `<strong>` and `<br>` are kept. |
| `skip` | Paths where it never opens on its own (buttons still open it), one per line or comma-separated, `*` for anything: `skip="/contact, /shop/*"`. |
| `id` | For more than one popup: `id="books"`, opened with `data-loreport-open="books"`. |
| `hash` | An address hash that opens it: `hash="newsletter"` opens it at `/#newsletter`, when a visitor arrives (say from a link on another site) or when a link on the page changes the hash. Default: the popup's `id`. Closing it takes the hash off the address. |

![The popup, taking its colours from the page](docs/screenshots/popup.png)

Every one of these can be set once in **Settings → Popup**; the tag's parameters win. The popup never opens on its own on a page that already has a signup form, and whether it opens is decided in the browser, so it works on statically cached pages. To see it, add `?loreport_popup=preview` to any page's address: it opens straight away and remembers nothing.

The popup closes with Escape, the close button or a click outside, keeps keyboard focus inside while open, and takes its background from your page (so it suits dark sites). To choose the background and text colour yourself: `dialog.loreport-popup { --loreport-popup-bg: #111827; color: #fff; }` (or `--loreport-popup-color`). It waits while someone is typing in another form on the page, so it never takes their focus away. The form's own colours are set on `.loreport-signup`, so set them there for the popup: `dialog.loreport-popup .loreport-signup { --loreport-accent: #2563eb; --loreport-good: #4ade80; --loreport-bad: #f87171; }` (lighter success and error colours read better on a dark panel).

Scripts can open it too: `window.dispatchEvent(new CustomEvent('loreport:open'))`, or `$dispatch('loreport:open')` in Alpine (give `{detail: {id: 'books'}}` for another popup).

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

Only submissions with the box ticked are signed up, after Statamic's own validation and honeypot. With [Turnstile](#turnstile) on, add `{{ loreport:turnstile }}` inside the form too.

### People who sent a form before it was connected

Statamic keeps every submission, so people who ticked the box before the form was set up here can be moved over. In **LorePort → Settings**, under **Statamic forms**, each form shows how many ticked it; **Import** sends them to the form's list in LorePort (or `php artisan loreport:import-form contact`, with `--dry-run` to count only). Each address goes once, with the date of the first time they agreed, the form's and the site's tags, and a consent record naming the box's wording and the form.

They're added as **waiting to confirm**, and nobody is emailed: LorePort can send them a reminder to confirm when you choose. If ticking the box was enough for you, choose **subscribed** (`--subscribed`) instead. Running it again changes nothing for people already there. The key needs LorePort's **Import** permission (`imports:write`).

Other newsletter tools (Mailchimp, MailerLite, Kit, Substack and more, or a CSV file) are imported in LorePort itself: open **Subscribers → Lists**, choose the list and **Import**, right here in the control panel.

## Books

Show your books and series from LorePort on your site, in your own design. Turn on **Show my books** in the addon's Settings (Books), and choose the pen name if you have more than one. The key needs **Read books** (`books:read`), on every plan.

Your site keeps its own copy of the books (in `storage/app/loreport`, with the covers), so pages never wait on LorePort and keep working if it's down. The copy stays current on its own: the addon registers a webhook with LorePort, so a change you make in LorePort reaches the site within moments, and the scheduler checks everything every three hours as a backup (`php artisan loreport:books` does the same by hand, and so does **Sync now** under LorePort → Settings). For the webhook, the key's website in LorePort must be your site's address (`APP_URL`), and LorePort must be able to reach `/!/loreport/webhook` on it. Statamic's static cache is cleared whenever the books change; listen for `LorePort\Statamic\Books\BooksChanged` to clear anything else, such as a CDN. Drafts never show.

```antlers
{{ loreport:books }}                                    {{# every book: a grid of covers, titles and buy buttons #}}
{{ loreport:books series="the-drowned-coast" limit="3" link="/books/[slug]" }}
{{ loreport:book slug="the-starling-gambit" }}          {{# one book, with its blurb and buy buttons #}}
{{ loreport:featured_book }}                            {{# the book you feature in LorePort #}}
{{ loreport:series slug="the-drowned-coast" }}          {{# a series, its books in reading order, "Start here" #}}
{{ loreport:all_series }}
{{ loreport:book_page :slug="segment_2" }}              {{# a book's whole page, as set up in LorePort #}}
{{ loreport:mood_boards book="the-starling-gambit" }}   {{# the book's public Pinterest mood boards #}}
```

- `link` says where a book's cover and title go: `link="/books/[slug]"` for pages on your site (`[id]` works too), `link="loreport"` for its LorePort page, `link="false"` for none. By default, its LorePort page while that's published.
- **A book's page** (`loreport:book_page`) shows the book, then the sections you switched on for it in LorePort, in your order: praise, a signup form for the book's list, the sample, the rest of the series, and its mood boards last. `sections="praise,sample"` shows only those; `name="false"` leaves the name box out of the form. To give every book a page, add a route such as `Route::statamic('books/{slug}', 'book')` and use `{{ loreport:book_page :slug="slug" }}` in that template.
- **Mood boards** show as cards with the board's cover (kept by LorePort, so nothing loads from Pinterest), linking to Pinterest, and with **Show the board** when you chose to show the board itself in LorePort. Changes to boards reach the site at the next three-hourly check or Sync now.
- Buy buttons go through LorePort's click counter with your site as the source, so LorePort shows where clicks came from. Amazon links send readers to their own country's store.
- Formatted text (blurbs, series descriptions, samples) is filtered to plain formatting when it's copied.
- The default look (`/!/loreport/books.css`, loaded once per page) takes your fonts and colours. Restyle the `.loreport-*` classes, or leave the stylesheet out with `assets="false"`.

### Your own markup

Every books tag works as a pair. Inside, you get the book's fields: `id`, `slug`, `title`, `subtitle`, `series_name`, `series_number`, `series_line` ("Book 2 of The Drowned Coast"), `tagline`, `pitch`, `blurb`, `about_html` (the blurb with your formatting), `card_html` (your card words, else the blurb), `cover_url`, `cover_width`, `cover_height`, `release_date`, `upcoming`, `featured`, `url` (its LorePort page), `link`, `buttons` (`label`, `url`, `retailer`), `formats`, `mood_boards` (`name`, `url`, `cover_url`, `embed_url`) and `page` (`sections`, `praise`, `sample`).

```antlers
{{ loreport:books }}
    <a href="/books/{{ slug }}"><img src="{{ cover_url }}" alt=""> {{ title }}</a>
    {{ buttons }}<a href="{{ url }}">{{ label }}</a>{{ /buttons }}
{{ /loreport:books }}

{{ loreport:all_series }}
    <h2>{{ name }}</h2> {{ description_html }}
    {{ books }}{{ title }}{{ if start_here }} (start here){{ /if }}{{ /books }}
{{ /loreport:all_series }}
```

In Blade: `<s:loreport:books link="/books/[slug]" />`, or `app(\LorePort\Statamic\Books\Books::class)->books()` for the copy itself.

## Writing progress

Progress bars for the books whose progress you share in LorePort (Writing → a book → "Show readers how it's going"), with the same words LorePort's own pages use ("62% drafted", "In editing"), and the writing events you share, such as 50K November: a bar of its own from a month before it starts until a month after it ends, and a line under the book you're writing for it. Needs Books turned on; no other setting or permission.

```antlers
{{ loreport:progress }}                                          {{# every book you share, then your writing events #}}
{{ loreport:progress book="the-ember-crown" words="true" }}      {{# one book (slug or ID), with "55,800 of 90,000 words" #}}
{{ loreport:progress link="/books/[slug]" events="false" }}
```

- `book`: one book, by its slug or LorePort ID; writing events then only for that book.
- `words="true"` adds the word count ("55,800 of 90,000 words") for books with a word goal.
- `link`: where titles lead. None by default; `link="loreport"` for the book's LorePort page once it's published, or `link="/books/[slug]"` for pages on your site (only for books readers can already see there, so drafts aren't linked).
- `title="false"` leaves out the titles (one book on its own page, say); `events="false"` leaves out writing events; `assets="false"` the stylesheet.
- **As a pair:** `{{ books }}` (`book_id`, `slug`, `title`, `line`, `percent`, which is empty without a word goal, `stage`, `stage_label`, `words`, `word_goal`, `url`, `link`, `event`) and `{{ events }}` (`heading`, `line`, `percent`, `won`, `book_id`):

```antlers
{{ loreport:progress }}
    {{ books }}<p>{{ title }}: {{ line }}{{ if percent }} <progress max="100" value="{{ percent }}"></progress>{{ /if }}</p>{{ /books }}
    {{ events }}<p>{{ heading }}: {{ line }}</p>{{ /events }}
{{ /loreport:progress }}
```

Progress changes whenever you log words, which sends no webhook, so the site keeps a copy (`storage/app/loreport/progress.json`) and the scheduler refreshes it every hour (`php please loreport:progress`); **Sync now** under LorePort → Settings does it straight away. When the numbers change, Statamic's static cache is cleared (and `BooksChanged` sent), so cached pages catch up within the hour. Without the scheduler, a copy over an hour old is refreshed after a page using it has been sent. Pages never wait on LorePort: while it can't be reached, the last numbers stay.

## Press kit

The press kit you keep in LorePort (Settings → Pen names → Press kit), on your own site for podcast hosts, festivals and the press: bios with Copy buttons, photos, your chosen books with comps, content notes, ISBNs and praise, talking points, questions to ask, where you've been heard, your newsletter's numbers if you show them, and your press address (as character references, so address-collecting bots don't find it). While the kit is public in LorePort it also offers the zip of photos and covers and the one-page sheet. If you keep your press kit elsewhere, the tag links there. It's the Books pen name's kit (the first, with every pen name). Needs Books turned on.

```antlers
{{ loreport:press_kit }}
{{ loreport:press_kit books="false" downloads="false" }}
```

- `books="false"` leaves out the books; `downloads="false"` the zip and sheet buttons; `assets="false"` the stylesheet. The Copy buttons' small script is included once per page.
- **As a pair:** `own` (true when you keep your kit elsewhere, at `url`), `bios` (`length`, `label`, `text`), `facts`, `photos` (`url`, `credit`), `books` (`title`, `series`, `release_date`, `pitch`, `blurb_html`, `comps`, `content_notes`, `cover_url`, `isbns`, `praise` with `quote` and `by`, `url`), `topics`, `questions` and `appearances` (each also as `..._html`, escaped with web addresses as links), `contact` (`label`, `email`, and `email_html` as character references), `numbers` (`readers`, `open_rate`), `download_url`, `sheet_url`.

The copy (`storage/app/loreport/press-kit.json`) is refreshed every three hours by the same scheduled command, and by **Sync now**; static caching is handled as for progress. Text is kept as plain text and the books' blurbs are filtered like the other books' when copied.

In Blade: `<s:loreport:progress words="true" />` and `<s:loreport:press_kit :books="false" />`.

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

Signup forms use a hidden honeypot field, a signed token that also spots bots posting within two seconds, and a limit of five signups per IP address in ten minutes (`config/loreport.php`). They don't use Laravel's CSRF token, which goes stale on statically cached pages, so the form works with half and full static caching and needs no `{{ nocache }}`. A token runs out 30 days after the page was made; since a cached page can be older than that, the form's script swaps a token over a week old for a fresh one (`/!/loreport/token`) before sending. Custom markup forms (the tag pair) and readers without JavaScript keep the 30 days.

### Turnstile

Bots that load the page, wait, and post strangers' addresses from many IP addresses get past all of that, and each one makes LorePort send a confirmation email in your name. To stop them, add Cloudflare Turnstile (free, and most readers see nothing): in Cloudflare, add a Turnstile widget for your site's domain, then put its keys in `.env`:

```ini
LOREPORT_TURNSTILE_SITE_KEY=0x...
LOREPORT_TURNSTILE_SECRET=0x...
```

Every LorePort form then carries the widget (custom markup gets it in `{{ fields }}`), and a signup is sent to LorePort only once Cloudflare says the reader passed. With Turnstile on, readers need JavaScript to sign up. If Cloudflare can't be reached, signups go ahead, with the limits above. For a Statamic form that signs people up (see [Statamic forms](#statamic-forms)), put `{{ loreport:turnstile }}` inside the form's markup: with Turnstile on, nobody is signed up from a form without a passing answer (the message itself is still saved, and the site's log says why).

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

Books doesn't send anything about readers: it only copies your books from LorePort. With [Turnstile](#turnstile) on, Cloudflare's widget runs in the reader's browser and the addon sends its answer and the reader's IP address to Cloudflare to check it: name Cloudflare in your privacy policy too.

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
| `signups_per_hour` | Signups from the whole site in an hour, forms and Statamic forms together (100), so a bot with many addresses can't make LorePort email strangers in your name. The same address isn't sent twice in ten minutes, and a form shown more than 30 days ago asks the reader to reload the page (the built-in forms renew their token first, so cached pages are fine). |
| `retry_days` | How long waiting signups are retried (7). |
| `turnstile` | Cloudflare Turnstile's `site_key` and `secret` (`LOREPORT_TURNSTILE_SITE_KEY`, `LOREPORT_TURNSTILE_SECRET`). See [Turnstile](#turnstile). |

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

Super users see everything. For other roles, **Use LorePort** shows the LorePort pages and widget (in the frame they act in LorePort as the person who created the API key, so give it only to people who should manage your newsletter), and **Edit LorePort settings** allows changing the settings and importing past form submissions.

## Developing

```sh
composer install
vendor/bin/phpunit
```

GitHub Actions runs the tests on PHP 8.2 to 8.5 with Laravel 12 and 13 on every push, and weekly to catch new Statamic and Laravel releases.
