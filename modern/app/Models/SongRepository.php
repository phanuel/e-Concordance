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

    /** @return list<array<string, mixed>> */
    public function books(): array
    {
        return $this->db->table('hymn_books')->orderBy('collection_identifier')->orderBy('hymn_book_id')
            ->get()->getResultArray();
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
        return $this->details($bookId, $number)[$number] ?? null;
    }

    /** @return array<int, array<string, mixed>> */
    public function details(int $bookId, ?int $number = null): array
    {
        $builder = $this->db->table('songs_v v')
            ->select('v.*, s.song_id, s.title, s.source_url, s.lyrics_status, s.lyrics_licence, s.lyrics_credit,
                s.rights_evidence_url, s.score_licence, s.score_credit, s.score_evidence_url')
            ->join('songs s', 's.hymn_book_id = v.hymn_book_id AND s.song_number = v.song_number')
            ->where('s.hymn_book_id', $bookId);
        if ($number !== null) {
            $builder->where('s.song_number', $number);
        }
        $songs = [];
        foreach ($builder->orderBy('s.song_number')->get()->getResultArray() as $row) {
            $row['resources'] = [];
            $songs[(int) $row['song_number']] = $row;
        }
        if ($songs !== []) {
            foreach ($this->db->table('song_resources r')->select('r.*, s.song_number')
                ->join('songs s', 's.song_id = r.song_id')->where('s.hymn_book_id', $bookId)
                ->orderBy('r.song_resource_id')->get()->getResultArray() as $resource) {
                if (isset($songs[(int) $resource['song_number']])) {
                    $songs[(int) $resource['song_number']]['resources'][] = $resource;
                }
            }
        }
        return $songs;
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
