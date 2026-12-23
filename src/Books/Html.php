<?php

namespace LorePort\Statamic\Books;

/**
 * Filters the formatted text LorePort sends (blurbs, series descriptions,
 * samples) to plain formatting tags before it's kept. LorePort already builds
 * it from an allow-list; this is the site's own check, so a copy never holds
 * scripts, event handlers or javascript: links whatever arrives.
 */
class Html
{
    private const TAGS = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'del', 'sup', 'sub', 'ul', 'ol', 'li', 'a', 'blockquote', 'h2', 'h3', 'h4', 'hr', 'span'];

    /** Inline styles kept: the colours and alignment the author chose. */
    private const STYLES = ['color', 'background-color', 'text-align', 'font-weight', 'font-style', 'text-decoration'];

    public static function clean(mixed $html): string
    {
        $html = is_string($html) ? trim($html) : '';
        if ($html === '') {
            return '';
        }

        $doc = new \DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><div id="loreport-root">'.$html.'</div>', LIBXML_NONET | LIBXML_HTML_NODEFDTD | LIBXML_HTML_NOIMPLIED);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $doc->getElementById('loreport-root') ?? $doc->documentElement;
        if (! $root) {
            return '';
        }
        self::walk($root);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return trim($out);
    }

    private static function walk(\DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof \DOMComment || $child instanceof \DOMProcessingInstruction) {
                $node->removeChild($child);

                continue;
            }
            if (! $child instanceof \DOMElement) {
                continue;
            }
            $tag = strtolower($child->tagName);
            if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'template', 'noscript', 'svg', 'math', 'form'], true)) {
                $node->removeChild($child); // Dropped with what's inside.

                continue;
            }
            self::walk($child);
            if (! in_array($tag, self::TAGS, true)) {
                // Keep the words, lose the tag.
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);

                continue;
            }
            self::attributes($child, $tag);
        }
    }

    private static function attributes(\DOMElement $el, string $tag): void
    {
        $keep = [];
        if ($tag === 'a') {
            $href = trim((string) $el->getAttribute('href'));
            if (preg_match('#^(https?://|mailto:)#i', $href)) {
                $keep['href'] = $href;
                $keep['rel'] = 'noopener';
                if ($el->getAttribute('target') === '_blank') {
                    $keep['target'] = '_blank';
                }
            }
        }
        $style = self::style((string) $el->getAttribute('style'));
        if ($style !== '') {
            $keep['style'] = $style;
        }
        foreach (iterator_to_array($el->attributes) as $attribute) {
            $el->removeAttribute($attribute->name);
        }
        foreach ($keep as $name => $value) {
            $el->setAttribute($name, $value);
        }
    }

    private static function style(string $style): string
    {
        $kept = [];
        foreach (explode(';', $style) as $rule) {
            [$property, $value] = array_map('trim', explode(':', $rule, 2) + [1 => '']);
            $property = strtolower($property);
            if (in_array($property, self::STYLES, true) && preg_match('/^[#a-zA-Z0-9 ,.%()-]{1,60}$/', $value) && ! preg_match('/url|expression/i', $value)) {
                $kept[] = $property.': '.$value;
            }
        }

        return implode('; ', $kept);
    }
}
