<?php

namespace LorePort\Statamic\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use LorePort\Statamic\Books\Books;
use LorePort\Statamic\Books\BookSync;
use LorePort\Statamic\Books\BookWebhook;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The Books module's public addresses, under Statamic's action prefix:
 * LorePort's webhook (/!/loreport/webhook) and the copied covers
 * (/!/loreport/covers/<hash>.<ext>).
 */
class BooksController extends Controller
{
    /** A book or series changed in LorePort: checked, then applied to the copy. */
    public function webhook(Request $request, BookWebhook $webhook, BookSync $sync, Books $books): Response
    {
        $body = $request->getContent();
        if (! $books->enabled() || ! $webhook->verify($body, (string) $request->header('LorePort-Signature', ''))) {
            return response('bad signature', 401);
        }
        $event = json_decode($body, true);
        $type = is_array($event) ? (string) ($event['type'] ?? '') : '';
        if (in_array($type, BookWebhook::EVENTS, true)) {
            $sync->apply($type, (array) ($event['data'] ?? []));
        }

        // Anything else (webhook.test, events added later) is accepted and ignored.
        return response('ok', 200);
    }

    /** A cover, named by its content hash, so it can be cached for good. */
    public function cover(string $file): BinaryFileResponse
    {
        $path = Books::coverPath($file);
        abort_unless(preg_match('/^[0-9a-f]{64}\.(jpg|png|webp|gif)$/', $file) && is_file($path), 404);

        return response()->file($path, [
            'Content-Type' => ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif'][pathinfo($file, PATHINFO_EXTENSION)],
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
