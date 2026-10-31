<?php

namespace App\Models;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

final class BibleRepository
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /** @return list<array<string, mixed>> */
    public function books(): array
    {
        return $this->db->table('bible_books_v')
            ->orderBy('global_book_id')
            ->orderBy('bible_book_id')
            ->get()->getResultArray();
    }

    /** @return array<string, mixed>|null */
    public function book(string $identifier): ?array
    {
        return $this->db->table('bible_books_v')
            ->where('identifier', $identifier)
            ->get()->getRowArray();
    }

    /** @return list<array<string, mixed>> */
    public function chapter(int $bookId, int $chapter): array
    {
        return $this->db->table('bible_verses_v')
            ->where('bible_book_id', $bookId)
            ->where('chapter', $chapter)
            ->orderBy('verse')
            ->orderBy('bible_verse_id')
            ->get()->getResultArray();
    }
}
