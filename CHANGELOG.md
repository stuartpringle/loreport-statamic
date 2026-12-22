# Changelog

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
