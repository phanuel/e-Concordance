<?php

namespace App\Libraries;

use DOMDocument;
use DOMElement;
use DOMNode;
use RuntimeException;
use App\Models\BibleRepository;

final class OsisChapter
{
    private DOMElement $chapter;
    private ?string $active = null;
    private int $number = 0;
    private array $texts = [];
    private array $notes = [];
    private bool $inNote = false;
    private bool $inChapterTitle = false;
    private string $path = '';
    private array $targets = [];
    private string $edition = 'darby';

    public static function document(string $xml): DOMDocument
    {
        if (stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            throw new RuntimeException('OSIS DTDs and entities are not supported.');
        }
        $previous = libxml_use_internal_errors(true);
        try {
            $document = new DOMDocument();
            if (! $document->loadXML($xml, LIBXML_NONET)) {
                throw new RuntimeException('Invalid OSIS XML.');
            }
            return $document;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    public function __construct(string $xml)
    {
        $root = self::document($xml)->documentElement;
        if ($root === null || $root->localName !== 'chapter'
            || $root->namespaceURI !== 'http://www.bibletechnologies.net/2003/OSIS/namespace') {
            throw new RuntimeException('Expected an OSIS chapter.');
        }
        $this->chapter = $root;
    }

    /** @return array<int, string> */
    public function verses(): array
    {
        $this->render('');
        $texts = [];
        foreach ($this->texts as $number => $text) {
            $text = preg_replace('/\s+/u', ' ', trim($text));
            if ($text === null) {
                throw new RuntimeException('Invalid UTF-8 in OSIS text.');
            }
            if ($text !== '') {
                $texts[$number] = $text;
            }
        }
        return $texts;
    }

    public function render(string $chapterPath, array $targets = [], string $edition = 'darby'): string
    {
        $this->active = null;
        $this->number = 0;
        $this->texts = [];
        $this->notes = [];
        $this->inNote = false;
        $this->inChapterTitle = false;
        $this->path = $chapterPath;
        $this->targets = array_fill_keys($targets, true);
        $this->edition = $edition;
        $html = $this->children($this->chapter);
        if ($this->active !== null) {
            throw new RuntimeException('Unclosed OSIS verse.');
        }
        if ($this->notes !== []) {
            $html .= '<section class="bible-notes" aria-label="Notes"><h2>Notes</h2><ol>';
            foreach ($this->notes as $index => $note) {
                $id = $index + 1;
                $html .= '<li id="note' . $id . '">' . $note
                    . ' <a href="#note-ref' . $id . '" aria-label="Retour à l’appel de note ' . $id . '">↩</a></li>';
            }
            $html .= '</ol></section>';
        }
        return $html;
    }

    private function children(DOMNode $node): string
    {
        $html = '';
        foreach ($node->childNodes as $child) {
            $html .= $this->node($child);
        }
        return $html;
    }

    private function node(DOMNode $node): string
    {
        if ($node->nodeType === XML_TEXT_NODE || $node->nodeType === XML_CDATA_SECTION_NODE) {
            $text = $node->textContent;
            if (! $this->inNote && ! $this->inChapterTitle) {
                $this->texts[$this->number] = ($this->texts[$this->number] ?? '') . $text;
            }
            $html = esc($text);
            if (! $this->inNote && $this->active !== null) {
                $html = '<span data-verse="' . $this->number . '"'
                    . (isset($this->targets[$this->number]) ? ' class="selected"' : '') . '>' . $html . '</span>';
            }
            return $html;
        }
        if ($node->nodeType === XML_COMMENT_NODE) {
            return '';
        }
        if (! $node instanceof DOMElement) {
            throw new RuntimeException('Unsupported OSIS node.');
        }
        if ($node->namespaceURI !== $this->chapter->namespaceURI) {
            throw new RuntimeException('Unexpected OSIS namespace.');
        }
        $tag = $node->localName;
        if ($tag === 'verse') {
            if ($this->inNote) {
                throw new RuntimeException('OSIS verse inside a note.');
            }
            $start = $node->getAttribute('sID');
            if ($start !== '') {
                $number = $node->getAttribute('n');
                if ($this->active !== null || ! ctype_digit($number) || (int) $number < 1
                    || $start !== $this->chapter->getAttribute('osisID') . '.' . $number
                    || $node->getAttribute('osisID') !== $start || isset($this->texts[(int) $number])) {
                    throw new RuntimeException('Invalid or duplicate OSIS verse milestone: ' . $start);
                }
                $this->active = $start;
                $this->number = (int) $number;
                $this->texts[$this->number] = '';
                $class = 'verse' . (isset($this->targets[$this->number]) ? ' selected' : '');
                return '<a id="verse' . $this->number . '" class="' . $class . ' verse-number" href="'
                    . esc($this->path === '' ? '#verse' . $number : BibleRepository::url($this->path . '/' . $number, $this->edition), 'attr')
                    . '" aria-label="Verset ' . $number . '">' . esc($number) . '</a> ';
            }
            if ($this->active === null || $node->getAttribute('eID') !== $this->active) {
                throw new RuntimeException('Mismatched OSIS verse end.');
            }
            $this->active = null;
            $this->number = 0;
            return '';
        }
        if ($tag === 'note') {
            if ($this->inNote) {
                throw new RuntimeException('Nested OSIS notes are not supported.');
            }
            $id = count($this->notes) + 1;
            $this->inNote = true;
            $note = $this->children($node);
            $this->inNote = false;
            $label = $node->getAttribute('n') ?: (string) $id;
            $this->notes[] = '<span class="note-label">' . esc($label) . '</span> ' . $note;
            return '<sup id="note-ref' . $id . '"><a href="#note' . $id
                . '" aria-label="Note ' . $id . '">' . esc($label) . '</a></sup>';
        }
        if ($tag === 'hi') {
            $type = $node->getAttribute('type');
            [$open, $close] = match ($type) {
                'italic' => ['<em>', '</em>'],
                'small-caps' => ['<span class="small-caps">', '</span>'],
                'super' => ['<sup>', '</sup>'],
                default => throw new RuntimeException('Unsupported OSIS highlighting: ' . $type),
            };
            return $open . $this->children($node) . $close;
        }
        if ($tag === 'title') {
            $this->inChapterTitle = $node->getAttribute('type') === 'chapter';
            $html = '<p class="chapter-heading">' . $this->children($node) . '</p>';
            $this->inChapterTitle = false;
            return $html;
        }
        if ($tag === 'reference') {
            return '<span class="bible-reference">' . $this->children($node) . '</span>';
        }
        if ($tag === 'm') {
            if (! $this->inNote && ! $this->inChapterTitle) {
                $this->texts[$this->number] = ($this->texts[$this->number] ?? '') . "\n";
            }
            return '<br>' . $this->children($node);
        }
        [$open, $close] = match ($tag) {
            'p' => ['<p>', '</p>'],
            'lg' => ['<div class="poetry">', '</div>'],
            'l' => ['<div class="poetry-line">', '</div>'],
            default => throw new RuntimeException('Unsupported OSIS element: ' . $tag),
        };
        $html = $open . $this->children($node) . $close;
        if (! $this->inNote && ! $this->inChapterTitle) {
            $this->texts[$this->number] = ($this->texts[$this->number] ?? '') . "\n";
        }
        return $html;
    }
}
