<?php

namespace App\Models;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

final class SongRepository
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /** @return array<string, mixed>|null */
    public function book(string $identifier): ?array
    {
        return $this->db->table('hymn_books')->where('identifier', $identifier)->get()->getRowArray();
    }

    /** @return list<int> */
    public function numbers(int $bookId): array
    {
        return array_map(
            static fn (array $row): int => (int) $row['song_number'],
            $this->db->table('songs')->select('song_number')->distinct()
                ->where('hymn_book_id', $bookId)->orderBy('song_number')->get()->getResultArray(),
        );
    }

    /** @return array<string, mixed>|null */
    public function song(int $bookId, int $number): ?array
    {
        return $this->db->table('songs_v')->where('hymn_book_id', $bookId)
            ->where('song_number', $number)->get()->getRowArray();
    }

    /** @return list<array<string, mixed>> */
    public function verses(string $bookName, ?int $number = null): array
    {
        $builder = $this->db->table('song_verses_v')
            ->where('hymn_book_name', $bookName)->where('language_abbreviation', 'FR');

        if ($number !== null) {
            $builder->where('song_number', $number);
        }

        return $builder->orderBy('song_number')
            ->orderBy('CASE WHEN verse = 0 THEN 1.5 ELSE verse END', 'ASC', false)
            ->get()->getResultArray();
    }
}
