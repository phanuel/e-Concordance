<?php

namespace App\Models;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use Config\BibleEditions;
use CodeIgniter\Exceptions\PageNotFoundException;

final class BibleRepository
{
    private BaseConnection $db;
    public readonly string $edition;

    public function __construct(?BaseConnection $db = null, ?string $edition = null)
    {
        $this->db = $db ?? Database::connect();
        $this->edition = $edition ?? config(BibleEditions::class)->defaultEdition;
    }

    /** @return list<array<string, mixed>> */
    public function books(): array
    {
        return $this->db->table('bible_edition_books')->where('edition_id', $this->edition)
            ->orderBy('global_book_id')
            ->orderBy('bible_book_id')
            ->get()->getResultArray();
    }

    /** @return array<string, mixed>|null */
    public function book(string $identifier): ?array
    {
        return $this->db->table('bible_edition_books')->where('edition_id', $this->edition)
            ->where('identifier', $identifier)
            ->get()->getRowArray();
    }

    /** @return list<array<string, mixed>> */
    public function chapter(int $bookId, int $chapter): array
    {
        return $this->db->table('bible_edition_verses')->where('edition_id', $this->edition)
            ->where('bible_book_id', $bookId)
            ->where('chapter', $chapter)
            ->orderBy('verse')
            ->orderBy('bible_verse_id')
            ->get()->getResultArray();
    }

    public function chapterXml(int $bookId, int $chapter): ?string
    {
        return $this->db->table('bible_edition_chapters')->where('edition_id', $this->edition)
            ->where('bible_book_id', $bookId)->where('chapter', $chapter)
            ->get()->getRowArray()['osis_xml'] ?? null;
    }

    /** @return list<array<string, mixed>> */
    public function context(int $bookId, int $chapter, int $verse): array
    {
        return $this->db->table('bible_edition_verses')->select('verse, text')
            ->where('edition_id', $this->edition)->where('bible_book_id', $bookId)->where('chapter', $chapter)
            ->where('verse >=', max(1, $verse - 2))->where('verse <=', $verse + 2)
            ->orderBy('verse')->get()->getResultArray();
    }

    /** @return list<array<string, mixed>> */
    public function editions(): array
    {
        return $this->db->table('bible_editions')->orderBy('edition_id')->get()->getResultArray();
    }

    public static function selected(mixed $value): string
    {
        $edition = $value ?? config(BibleEditions::class)->defaultEdition;
        if (! is_string($edition) || ! isset(config(BibleEditions::class)->sources[$edition])) {
            throw PageNotFoundException::forPageNotFound();
        }
        return $edition;
    }

    public static function url(string $path, string $edition, array $query = []): string
    {
        if ($edition !== config(BibleEditions::class)->defaultEdition) {
            $query = ['version' => $edition] + $query;
        }
        return site_url($path) . ($query === [] ? '' : '?' . http_build_query($query));
    }
}
