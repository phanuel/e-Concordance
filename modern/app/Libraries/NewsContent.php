<?php

namespace App\Libraries;

use DOMDocument;
use DOMElement;
use DOMNode;
use RuntimeException;

final class NewsContent
{
    public static function render(string $html): string
    {
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        try {
            $loaded = $document->loadHTML(
                '<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>',
                LIBXML_NONET,
            );
            if (! $loaded) {
                throw new RuntimeException('Unable to parse news content.');
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $body = $document->getElementsByTagName('body')->item(0);
        if ($body === null) {
            throw new RuntimeException('News content has no parsed body.');
        }

        return self::children($body);
    }

    private static function children(DOMNode $node): string
    {
        $html = '';
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $tag = strtolower($child->tagName);
                if (in_array($tag, ['script', 'style', 'iframe', 'object'], true)) {
                    continue;
                }
                $content = self::children($child);
                if (! in_array($tag, ['ul', 'ol', 'li', 'a', 'p', 'br', 'strong', 'em', 'b', 'i'], true)) {
                    $html .= $content;
                    continue;
                }
                $attributes = '';
                if ($tag === 'a') {
                    $href = trim($child->getAttribute('href'));
                    $safe = $href !== '' && preg_match('/[\x00-\x20\\\\]/', $href) !== 1
                        && ! str_starts_with($href, '//')
                        && (! preg_match('/^[a-z][a-z0-9+.-]*:/i', $href)
                            || preg_match('~^https?://~i', $href) === 1);
                    if (! $safe) {
                        $html .= $content;
                        continue;
                    }
                    $attributes = ' href="' . esc($href, 'attr') . '"';
                }
                $html .= '<' . $tag . $attributes . '>'
                    . ($tag === 'br' ? '' : $content . '</' . $tag . '>');
            } elseif ($child->nodeType === XML_TEXT_NODE) {
                $html .= esc($child->textContent);
            }
        }

        return $html;
    }
}
