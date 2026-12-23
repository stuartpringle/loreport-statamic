<?php

return [

    /*
    | Your LorePort API key (Settings → API and webhooks in LorePort). It needs
    | the "lists:read" and "signups:write" permissions, plus "subscribers:read"
    | for the dashboard widget and "Show Subscribers, Lists and Newsletters
    | inside your website" for those pages in the control panel. Keep it in
    | .env (or use Connect in the control panel), never in
    | the addon settings, which Statamic saves to a file that is usually in git.
    */
    'api_key' => env('LOREPORT_API_KEY'),

    /*
    | Where LorePort is. Change it only to test against a development copy.
    */
    'api_url' => env('LOREPORT_API_URL', 'https://loreport.ca'),

    /*
    | Seconds to wait for LorePort before giving up and retrying the signup later.
    */
    'timeout' => 8,

    /*
    | Signups from one IP address in ten minutes, before the form asks the
    | reader to wait.
    */
    'signups_per_ip' => 5,

    /*
    | Signups from the whole site in an hour (signup forms and Statamic forms
    | together), so a bot with many addresses can't make LorePort email
    | strangers in your name.
    */
    'signups_per_hour' => 100,

    /*
    | How long a signup that couldn't reach LorePort is kept and retried.
    */
    'retry_days' => 7,

    /*
    | Cloudflare Turnstile on the signup forms (optional, free): make a widget
    | for this site's address in Cloudflare (Turnstile), then set both keys.
    | Most readers see nothing; it stops bots that post strangers' addresses,
    | which would otherwise get confirmation emails in your name. Readers need
    | JavaScript for it.
    */
    'turnstile' => [
        'site_key' => env('LOREPORT_TURNSTILE_SITE_KEY'),
        'secret' => env('LOREPORT_TURNSTILE_SECRET'),
    ],

];
