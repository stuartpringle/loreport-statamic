<?php

namespace LorePort\Statamic\Books;

/**
 * The site's copy of the books changed (a sync or a webhook). Statamic's static
 * cache is already cleared; listen for this to clear anything else, such as a CDN.
 */
class BooksChanged
{
}
