<?php

namespace LorePort\Statamic\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

use LorePort\Statamic\Client;
use LorePort\Statamic\Settings;
use LorePort\Statamic\Signups\FormToken;
use LorePort\Statamic\Signups\Limits;
use LorePort\Statamic\Signups\Signups;
use LorePort\Statamic\Signups\Tags;
use LorePort\Statamic\Signups\Turnstile;
use Symfony\Component\HttpFoundation\Response;

/**
 * POST /!/loreport/signup: a signup form was sent. Works with and without
 * JavaScript (JSON for the script, a redirect back for a plain form post).
 */
class SignupController extends Controller
{
    public function store(Request $request, Signups $signups, Client $client): JsonResponse|RedirectResponse
    {
        // Answer in the language of the site the form was on: this address
        // isn't under any site's URL, so Statamic would use the default one.
        $site = \Statamic\Facades\Site::get(preg_replace('/[^A-Za-z0-9_-]/', '', (string) $request->input('loreport_site', '')))
            ?? \Statamic\Facades\Site::current();
        if ($site) {
            app()->setLocale($site->lang());
        }

        $token = FormToken::read((string) $request->input('loreport_token', ''));
        $email = trim((string) $request->input('loreport_email', ''));
        $name = trim((string) $request->input('loreport_name', ''));

        if ($token === null) {
            $status = 'expired';
        } elseif ((string) $request->input('loreport_website', '') !== '' || now()->getTimestamp() - $token['shown_at'] < FormToken::MIN_SECONDS) {
            $status = 'subscribed'; // A bot: pretend it worked, send nothing.
        } elseif (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $status = 'invalid';
        } elseif (! $request->boolean('loreport_consent')) {
            $status = 'consent';
        } elseif (Limits::tooMany($request->ip())) {
            $status = 'limited';
        } elseif (! Turnstile::passes($request->input(Turnstile::FIELD), $request->ip())) {
            $status = 'robot';
        } elseif (($before = Limits::sentRecently($email, $token['list_id'])) !== null) {
            // The same address again: LorePort has it already, so don't send (or email) twice; same answer as before.
            $status = $before;
        } else {
            $page = preg_replace('/[^A-Za-z0-9\/_.:-]/', '', (string) $request->input('loreport_source', ''));
            $status = $signups->submit([
                'email' => $email,
                'name' => $name,
                'list_id' => $token['list_id'],
                'ip' => $request->ip(),
                'user_agent' => (string) $request->userAgent(),
                'source' => 'statamic:form'.($page !== '' ? ':'.$page : ''),
                'consent_text' => Signups::consentText($client->findList($token['list_id']), $site?->name()),
                'tags' => Tags::clean($token['tags'], Settings::siteTags()),
            ]);
            if (in_array($status, Signups::GOOD, true)) {
                Limits::rememberSent($email, $token['list_id'], $status);
            }
        }

        if ($request->expectsJson()) {
            return response()->json(
                ['status' => $status, 'message' => Signups::message($status)],
                in_array($status, Signups::GOOD, true) ? 200 : 400,
            );
        }

        return redirect()->to($this->back($request, $status));
    }

    /** POST /!/loreport/token: a fresh token for a form on an old cached page (see FormToken::renew). */
    public function token(Request $request): JsonResponse
    {
        $token = FormToken::renew((string) $request->input('loreport_token', ''));

        return response()
            ->json($token === null ? ['token' => null] : ['token' => $token], $token === null ? 422 : 200)
            ->header('Cache-Control', 'no-store, private');
    }

    /** The CSS and script for the form, cached by browsers for a year (the URL carries the version). */
    public function asset(string $file): Response
    {
        $files = ['form.css' => 'text/css', 'form.js' => 'text/javascript', 'books.css' => 'text/css'];
        abort_unless(isset($files[$file]), 404);

        return response()->file(__DIR__.'/../../../resources/dist/'.$file, [
            'Content-Type' => $files[$file].'; charset=utf-8',
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }



    /** Back to the page the form was on (on this site only), showing the answer. */
    private function back(Request $request, string $status): string
    {
        // Back to the same page, as a path: only this site's pages (the
        // request's host or APP_URL's, which differ behind some proxies).
        $previous = (string) $request->headers->get('referer', '');
        $host = parse_url($previous, PHP_URL_HOST);
        $ours = array_filter([$request->getHost(), parse_url((string) config('app.url'), PHP_URL_HOST)]);
        $path = $previous !== '' && in_array($host, $ours, true) ? (string) parse_url($previous, PHP_URL_PATH) : '';
        $query = $path !== '' ? (string) parse_url($previous, PHP_URL_QUERY) : '';
        $path = '/'.ltrim($path, '/');

        $form = preg_replace('/[^a-z0-9-]/', '', (string) $request->input('loreport_form', ''));
        parse_str($query, $params);
        unset($params['loreport_status'], $params['loreport_form']);
        $params += ['loreport_status' => $status, 'loreport_form' => $form];

        return $path.'?'.http_build_query($params).($form !== '' ? '#'.$form : '');
    }
}
