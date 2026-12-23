# Changelog

## 0.4.2

- **Opening the popup no longer jumps the page to the top.** Scrolling stopped through `overflow: hidden` on `<html>`, which turns a full-height `<body>` with an overflow of its own (Tailwind's `h-full overflow-x-hidden`) into a separate scroller, so the window went to 0 and stayed there. It's now on `<body>`, and the script puts the position back if a layout still moves it. Found on whisperspace.com.

## 0.4.1

- **Settings work on Statamic 6 before 6.34.** Those versions looked for the addon's settings under its package name (`resources/addons/statamic.yaml`) but saved them under its slug (`loreport.yaml`), so every setting read as empty and forms showed only the setup notice. The addon now reads the saved file itself when Statamic finds nothing.
- **The popup waits while someone is typing** in another form (a contact form, a search box) instead of opening over it and taking the focus; it tries again a few seconds after they move on. It also checks again that it wasn't closed (in another tab, say) just before opening.
- **A site's own popup text colour wins:** the built-in `color` rule has zero specificity, and `--loreport-popup-color` sets it.

## 0.4.0

- **Books:** your books and series from LorePort on your site (D-052 in LorePort's repository), as the WordPress plugin has had since 0.7.0. Turn on "Show my books" in Settings and choose the pen name. The site keeps its own copy and the covers under `storage/app/loreport`, kept up to date by a webhook the addon registers itself, checked every three hours by the scheduler (`loreport:books`), and by Sync now under LorePort → Settings. Tags: `loreport:books`, `loreport:book`, `loreport:featured_book`, `loreport:series`, `loreport:all_series`, `loreport:book_page` (the book's page with praise, a signup form, the sample, the series and mood boards, as set up in LorePort) and `loreport:mood_boards`; each works as a pair for your own markup. Buy buttons count clicks with your site as the source, Statamic's static cache is cleared when the books change, and a `BooksChanged` event lets sites clear anything else. Drafts never show.
- **Mood boards:** your public Pinterest mood boards on book pages and series.
- **Writing progress:** `loreport:progress`, progress bars for the books whose progress you share in LorePort, with LorePort's own words ("62% drafted", "In editing"), and the writing events you share (50K November), as the WordPress plugin has had since 0.9.0. `book="..."` for one book, `words="true"` for "55,800 of 90,000 words", `link` for the titles, `title="false"`, `events="false"`; a pair gives `books` and `events` for your own markup. Part of Books.
- **Press kit:** `loreport:press_kit`, the press kit you keep in LorePort, as in the WordPress plugin's 0.11.0: bios with Copy buttons, photos, books, talking points, questions, appearances, numbers and your press address (hidden from address-collecting bots), with the zip and one-page sheet while the kit is public, or a link to the kit you keep elsewhere. `books="false"`, `downloads="false"`; a pair for your own markup. Part of Books.
- Both change in LorePort without a webhook, so the site keeps copies beside the books, refreshed hourly by the scheduler (`loreport:progress`: progress every hour, the press kit every three) and by Sync now. Statamic's static cache is cleared when they change; pages never wait on LorePort and keep the last copy while it can't be reached. Turning Books off or Disconnect removes them.
- A LorePort pen name field (`loreport_pen_name`) for the Books settings.
- Disconnect also removes the Books webhook and the copy.
- **The popup opens from the address:** `hash="newsletter"` opens it at `/#newsletter`, on arrival (links from other sites) and when a link changes the hash; the default is the popup's id, so `/#loreport-popup` works too. Closing it takes the hash off the address. Scripts can open it with a `loreport:open` event (Alpine's `$dispatch('loreport:open')` works).
- **The popup catches up with WordPress's:** an image beside the form (an address, an asset or a LorePort book's cover), a note under it with a privacy policy link, opening when the visitor moves to leave (computers), phones and tablets with their own delay and only from a later page of the visit, away for a week after a close and a year after a signup (any form on the site, or arriving from a LorePort newsletter; both adjustable, or for good), never on its own on pages you list or pages that already have a form, and `?loreport_popup=preview` to see it. All in Settings → Popup, and as tag parameters. Was: 30 days away after a close or a signup.
- **Turnstile:** with `LOREPORT_TURNSTILE_SITE_KEY` and `LOREPORT_TURNSTILE_SECRET` in `.env`, every form carries Cloudflare's widget and a signup reaches LorePort only once the reader passes. Found on a live site: a bot posting strangers' addresses slowly from many servers, past the honeypot and the limits, so LorePort would email confirmation requests to people who never asked. Statamic forms that sign people up get the widget with `{{ loreport:turnstile }}`, and with Turnstile on they sign nobody up without a passing answer.
- **Import people who sent a form before it was connected:** for each form in Settings → Statamic forms, LorePort → Settings counts the submissions that ticked its box and **Import** sends them to its list (`php artisan loreport:import-form`), once per address, with their first signup date, tags and a consent record, as waiting to confirm (no email) or as subscribed. Needs `imports:write`.
- `form_class` puts classes on the `<form>` itself (say `nocaptcha`, for captcha addons that attach to every form).
- **Forms on old cached pages keep working:** Statamic's half and full caches keep a page until its content changes, and a form's token ran out after 30 days, so readers were told to reload a page that reloaded the same. The form's script now swaps a token over a week old for a fresh one (`POST /!/loreport/token`, same list and tags, only for tokens this site signed) before sending.

## 0.3.1

- The README now says the addon works on every LorePort plan, the free one included (LorePort changed this on 2026-12-22), with the free plan's request allowance. No code changes.

## 0.3.0

- **Spam protection:** a limit for the whole site (`signups_per_hour`, 100), counted together with the per-visitor limit, for signup forms and Statamic forms alike (Statamic forms had none). The same address isn't sent twice in ten minutes. Forms shown more than 30 days ago ask the reader to reload the page.
- **Pages never wait on LorePort:** the lists are refreshed after the page has been sent, and a failed refresh isn't tried again for five minutes (before, every page with a form asked again while LorePort was down, waiting up to 8 seconds).
- **The retry queue** is encrypted with the app key, drops signups older than a week whenever it's read (not only when the scheduler runs), turns new signups away when full rather than dropping earlier ones, and no longer retries signups for a deleted list.
- **Statamic forms record the wording the reader ticked** (the consent field's label and options) as their consent, rather than the list's statement.
- **Disconnect** also forgets each site's list choice, so forms can't post to the old account's lists.
- The Settings page warns when a proxy hides readers' addresses, and gets every list's totals in one request (LorePort sends them with the lists).
- Smaller fixes: the form's CSS and script addresses change whenever the files do; custom-markup forms (the tag pair) get `{{ id }}`, and the answer shows only in the form that was sent; the dashboard widget remembers when the key can't read subscribers instead of asking on every view; the nav's menu waits at most 3 seconds for LorePort; the stored key is decrypted once per request; the plain consent wording names the current site on multi-site installs.


## 0.2.0

- **All of LorePort's everyday pages in the control panel**, in their own **LorePort** section of the nav: Dashboard, Newsletters (with Surveys & polls, Sections & layouts and Link clicks), Subscribers (with Lists and Signup links), Books, and the addon's Settings. The section comes from LorePort (`GET /embed-menu`, cached for a day, refreshed when you connect or disconnect), so new LorePort pages appear without an addon update. Until the site is connected, or if LorePort can't be reached, the addon shows its own copy of the menu.
- The LorePort section replaces the LorePort item under Tools, and opens on the Dashboard. Old Subscribers, Lists and Newsletters addresses still work.
- The "Use LorePort" permission now covers the dashboard and books too.

## 0.1.0

First release.

- **Signup form tag:** `{{ loreport:form }}`, card or plain, stacked or inline, or your own markup as a tag pair. A required consent checkbox shows the list's consent statement. Works without JavaScript.
- **Popup:** `{{ loreport:popup }}`, opened by `{{ loreport:popup_button }}` or any `data-loreport-open` button, optionally on its own after a delay (defaults in Settings).
- **Forms in content:** a "LorePort signup form" fieldset for Bard and Replicator sets, shown with `{{ loreport:set }}`.
- **"LorePort list" fieldtype**, so each entry can sign readers up to its own list.
- **Tags:** `tags="..."` on forms and popups, a Tags field on sets and Statamic forms, and tags for every signup on the site. They travel in the signed form token, so readers can't change them.
- **Multi-site and languages:** a default list per site; readers' text follows the site's language, with French included.
- **Blade:** every tag works as `<s:loreport:... />`.
- **Statamic Forms opt-ins:** a ticked consent field signs the submitter up to the form's list.
- **Control panel:** LorePort's own Subscribers, Lists and Newsletters pages, shown inside Statamic (embedded mode), plus a Settings page with the connection, setup help and list IDs, and a dashboard widget with the newest subscribers.
- **Connect and Disconnect** in the control panel: the pasted key is checked with LorePort and stored encrypted; Disconnect revokes it in LorePort. A key in `.env` still works and always wins.
- **Spam checks:** honeypot, signed time check and a per-IP limit, with no CSRF token, so forms work with full static caching.
- **Retry queue:** signups that can't reach LorePort wait on the site and are retried for up to a week (scheduler, `php please loreport:retry`, or the next signup).
