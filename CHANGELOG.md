# Changelog

## 0.1.0

- Connect with a key pasted in the control panel (stored encrypted), and Disconnect (revokes the key in LorePort).
- Subscribers, Lists and Newsletters are LorePort's own pages in the control panel (embedded mode), replacing the addon's own Overview and Subscribers pages; a Website page with setup and how-to; popup defaults in Settings.
- A popup (`{{ loreport:popup }}`, `{{ loreport:popup_button }}`, or any `data-loreport-open` button), a Subscribers page in the control panel, a dashboard widget, bounces and spam complaints in newsletter results, and a required consent checkbox on signup forms.
- First release: the `{{ loreport:form }}` tag (card or plain, stacked or inline, or your own markup as a tag pair), a "LorePort list" fieldtype, Statamic Forms opt-ins with a consent field, a control panel page with list counts, recent newsletter results and usage, addon settings, spam checks (honeypot, signed time check, per-IP limit) and a retry queue for when LorePort can't be reached.
