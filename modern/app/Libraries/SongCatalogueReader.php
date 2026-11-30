<?php

namespace App\Libraries;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;

final class SongCatalogueReader
{
    /** @return array<string, mixed> */
    public function read(string $html, string $identifier, array $source): array
    {
        $previous = libxml_use_internal_errors(true);
        try {
            $document = new DOMDocument();
            if (! $document->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET)) {
                throw new RuntimeException('Unable to parse song catalogue.');
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $xpath = new DOMXPath($document);
        $songs = [];
        foreach ($xpath->query('//tr') as $row) {
            $cells = $xpath->query('./td', $row);
            if ($cells->length < 3 || ! ctype_digit(trim($cells->item(0)->textContent))) {
                continue;
            }
            $number = (int) trim($cells->item(0)->textContent);
            $title = preg_replace('/\s+/u', ' ', trim($cells->item(1)->textContent));
            if ($number < 1 || $title === null || $title === '') {
                throw new RuntimeException('Invalid catalogue title or number.');
            }
            if (! isset($songs[$number])) {
                $songs[$number] = [
                    'number' => $number, 'title' => $title, 'lyrics_status' => 'reference',
                    'source_url' => $source['source_url'], 'verses' => [], 'resources' => [],
                ];
            }
            foreach ($xpath->query('.//a[@href]', $row) as $link) {
                if (! $link instanceof DOMElement) {
                    continue;
                }
                $href = $link->getAttribute('href');
                $path = parse_url($href, PHP_URL_PATH);
                $kind = match (strtolower(pathinfo($path ?? '', PATHINFO_EXTENSION))) {
                    'pdf' => 'score', 'mid', 'mp3' => 'audio',
                    default => null,
                };
                if ($kind === null) {
                    continue;
                }
                $url = $this->absoluteUrl($href, $source['source_url']);
                $songs[$number]['resources'][$url] = [
                    'label' => trim($link->textContent) . (str_contains($title, 'mélodie bis') ? ' — mélodie bis' : ''),
                    'url' => $url, 'kind' => $kind,
                ];
            }
        }
        ksort($songs, SORT_NUMERIC);
        if (count($songs) !== $source['expected_count']) {
            throw new RuntimeException('Catalogue ' . $identifier . ': expected ' . $source['expected_count']
                . ' distinct numbers, found ' . count($songs) . '.');
        }
        foreach ($songs as &$song) {
            $song['resources'] = array_values($song['resources']);
            if ($song['resources'] === []) {
                throw new RuntimeException('Catalogue song has no external resources: ' . $song['number']);
            }
        }
        unset($song);
        return [
            'identifier' => $identifier, 'name' => $source['name'],
            'collection_identifier' => $source['collection_identifier'],
            'edition_label' => $source['edition_label'], 'source_url' => $source['source_url'],
            'catalogue_note' => $source['catalogue_note'],
            'expected_count' => $source['expected_count'], 'songs' => array_values($songs),
        ];
    }

    private function absoluteUrl(string $href, string $base): string
    {
        if (str_starts_with($href, 'https://')) {
            return $href;
        }
        if (preg_match('~^[a-z][a-z0-9+.-]*:|^//~i', $href)) {
            throw new RuntimeException('Unsupported catalogue resource URL.');
        }
        $host = parse_url($base, PHP_URL_HOST);
        $directory = dirname(parse_url($base, PHP_URL_PATH));
        return 'https://' . $host . (str_starts_with($href, '/') ? $href : rtrim($directory, '/') . '/' . $href);
    }
}
