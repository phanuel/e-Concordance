<?php

namespace App\Libraries;

use CodeIgniter\Database\BaseConnection;
use Closure;
use Config\Database;
use App\Models\BibleRepository;
use InvalidArgumentException;
use JsonException;

final class SemanticSearch
{
    private BaseConnection $db;

    /** @param (Closure(string, string, string, int): string)|null $transport */
    public function __construct(?BaseConnection $db = null, private ?Closure $transport = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /** @return array{results: list<array<string, mixed>>, count: int, hasMore: bool, start: int} */
    public function search(SearchQuery $query, string $edition, string $source): array
    {
        $bookId = null;
        if ($query->bibleBook !== '') {
            $book = (new BibleRepository($this->db, $edition))->book($query->bibleBook);
            if ($book === null) {
                throw new InvalidArgumentException('Livre biblique inconnu pour cette recherche.');
            }
            $bookId = (int) $book['bible_book_id'];
        }
        $body = $this->transport === null
            ? $this->request($query->text, $edition, $source, $query->page, $bookId)
            : ($this->transport)($query->text, $edition, $source, $query->page);
        if (strlen($body) > 16384) {
            throw new SemanticSearchException('Semantic service response is too large.');
        }
        try {
            $data = json_decode($body, true, 16, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new SemanticSearchException('Invalid semantic service response.', 0, $exception);
        }
        $references = is_array($data) ? ($data['references'] ?? null) : null;
        $scores = is_array($data) ? ($data['scores'] ?? null) : null;
        if (! is_array($references) || ! array_is_list($references) || count($references) > ($query->page === 1 ? 10 : 5)) {
            throw new SemanticSearchException('Invalid semantic result list.');
        }
        if (! is_array($scores) || ! array_is_list($scores) || count($scores) !== count($references)) {
            throw new SemanticSearchException('Invalid semantic scores.');
        }
        $hasMore = $data['has_more'] ?? null;
        $start = $data['start'] ?? null;
        if (! is_bool($hasMore) || ! is_int($start) || $start < 0
            || ($query->page === 1 && $start !== 0)
            || ($query->page > 1 && ($references === []
                || ($hasMore && count($references) !== 5)
                || $start < ($query->page - 2) * 5 || $start > 10 + ($query->page - 2) * 5))) {
            throw new SemanticSearchException('Invalid semantic continuation.');
        }
        $previous = 1.0;
        foreach ($scores as $score) {
            if ((! is_int($score) && ! is_float($score)) || ! is_finite((float) $score)
                || $score < -1 || $score > $previous) {
                throw new SemanticSearchException('Invalid or unordered semantic score.');
            }
            $previous = $score;
        }
        $unique = [];
        foreach ($references as $reference) {
            if (! is_array($reference) || ! array_is_list($reference) || count($reference) !== 3
                || count(array_filter($reference, static fn ($value): bool => is_int($value) && $value > 0)) !== 3) {
                throw new SemanticSearchException('Invalid semantic result reference.');
            }
            $key = implode(':', $reference);
            if ($bookId !== null && $reference[0] !== $bookId) {
                throw new SemanticSearchException('Semantic result is outside the selected book.');
            }
            if (isset($unique[$key])) {
                throw new SemanticSearchException('Duplicate semantic result reference.');
            }
            $unique[$key] = true;
        }
        $count = count($references);
        $page = $references;
        if ($page === []) {
            return ['results' => [], 'count' => $count, 'hasMore' => $hasMore, 'start' => $start];
        }
        $conditions = [];
        $params = [$edition];
        foreach ($page as [$book, $chapter, $verse]) {
            $conditions[] = '(v.bible_book_id = ? AND v.chapter = ? AND v.verse = ?)';
            array_push($params, $book, $chapter, $verse);
        }
        $rows = $this->db->query(
            'SELECT v.*, b.identifier AS book_identifier, b.abbreviation AS book_abbreviation
             FROM bible_edition_verses v JOIN bible_edition_books b
               ON b.edition_id = v.edition_id AND b.bible_book_id = v.bible_book_id
             WHERE v.edition_id = ? AND (' . implode(' OR ', $conditions) . ')',
            $params,
        )->getResultArray();
        $byReference = [];
        foreach ($rows as $row) {
            $byReference[$row['bible_book_id'] . ':' . $row['chapter'] . ':' . $row['verse']] = $row;
        }
        $results = [];
        foreach ($page as $reference) {
            $key = implode(':', $reference);
            if (! isset($byReference[$key])) {
                throw new SemanticSearchException('Semantic index does not match the Bible edition.');
            }
            $results[] = $byReference[$key];
        }

        return ['results' => $results, 'count' => $count, 'hasMore' => $hasMore, 'start' => $start];
    }

    private function request(string $text, string $edition, string $source, int $page, ?int $bookId): string
    {
        $url = env('semantic.url', 'http://127.0.0.1:8765/search');
        if (! is_string($url) || ! preg_match('~^http://127\.0\.0\.1:[0-9]{1,5}/search$~D', $url)) {
            throw new SemanticSearchException('Invalid semantic service URL.');
        }
        $payload = json_encode(['query' => $text, 'edition' => $edition, 'source' => $source, 'page' => $page, 'book' => $bookId], JSON_THROW_ON_ERROR);
        $handle = curl_init($url);
        if ($handle === false) {
            throw new SemanticSearchException('Unable to initialize semantic service request.');
        }
        curl_setopt_array($handle, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $payload, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 20, CURLOPT_PROXY => '', CURLOPT_FOLLOWLOCATION => false,
        ]);
        $body = curl_exec($handle);
        $status = curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $error = curl_error($handle);
        curl_close($handle);
        if ($body === false || $status !== 200) {
            throw new SemanticSearchException('Semantic service unavailable: HTTP ' . $status . ' ' . $error);
        }
        return $body;
    }
}
