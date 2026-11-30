<?php

namespace App\Models;

use CodeIgniter\Database\BaseConnection;
use Config\Database;

final class SongIndexRepository
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /** @return list<array<string, mixed>> */
    public function incipits(string $bookName, ?string $letter = null): array
    {
        $sql = "SELECT text, song_number, verse, metadata_only FROM (
                SELECT v.text, v.song_number, v.verse, v.hymn_book_name, v.language_abbreviation, 0 AS metadata_only
                FROM song_verses_v v JOIN hymn_books h ON h.name = v.hymn_book_name
                JOIN songs s ON s.hymn_book_id = h.hymn_book_id AND s.song_number = v.song_number
                WHERE s.lyrics_status != 'reference'
                UNION ALL
                SELECT s.title AS text, s.song_number, 1 AS verse, h.name AS hymn_book_name,
                    'FR' AS language_abbreviation, 1 AS metadata_only
                FROM songs s JOIN hymn_books h ON h.hymn_book_id = s.hymn_book_id
                WHERE s.lyrics_status = 'reference'
                ) AS catalogue
                WHERE hymn_book_name = ? AND language_abbreviation = 'FR' AND verse != 0";
        $params = [$bookName];
        if ($letter !== null) {
            $sql .= " AND (CONVERT(LOWER(text) USING utf8mb4) COLLATE utf8mb4_general_ci LIKE ?
                      OR CONVERT(LOWER(text) USING utf8mb4) COLLATE utf8mb4_general_ci LIKE ?)";
            $params[] = $letter . '%';
            $params[] = '"' . $letter . '%';
        }
        $sql .= " ORDER BY CONVERT(REPLACE(REPLACE(REPLACE(REPLACE(text, ' ', ''), '''', ''), '’', ''), '\"', '')
                  USING utf8mb4) COLLATE utf8mb4_general_ci, song_number, verse";
        $rows = $this->db->query($sql, $params)->getResultArray();
        foreach ($rows as &$row) {
            $row['text'] = preg_split('/\r\n|\r|\n/', $row['text'])[0];
        }
        unset($row);

        return $rows;
    }

    /** @return list<array<string, mixed>> */
    public function authors(int $bookId, bool $music): array
    {
        if ($music) {
            $sql = 'SELECT p.person_id AS id, p.last_name AS label, p.first_name AS secondary, s.song_number
                    FROM songs s JOIN song_melodies m ON m.song_melody_id = s.song_melody_id
                    JOIN persons p ON p.person_id = m.author_person_id WHERE s.hymn_book_id = ?';
            $params = [$bookId];
        } else {
            $sql = 'SELECT p.person_id AS id, p.last_name AS label, p.first_name AS secondary, s.song_number
                    FROM songs s JOIN persons p ON p.person_id = s.author_person_id WHERE s.hymn_book_id = ?
                    UNION
                    SELECT p.person_id AS id, p.last_name AS label, p.first_name AS secondary, s.song_number
                    FROM songs s JOIN persons p ON p.person_id = s.author_person2_id WHERE s.hymn_book_id = ?';
            $params = [$bookId, $bookId];
        }
        $sql .= ' ORDER BY CONVERT(label USING utf8mb4) COLLATE utf8mb4_general_ci,
                  CONVERT(secondary USING utf8mb4) COLLATE utf8mb4_general_ci, id, song_number';

        return $this->group($this->db->query($sql, $params)->getResultArray());
    }

    /** @return list<array<string, mixed>> */
    public function melodies(int $bookId, string $letter): array
    {
        return $this->group($this->db->query(
            "SELECT m.song_melody_id AS id, m.name1 AS label, m.name2 AS secondary, s.song_number
             FROM songs s JOIN song_melodies m ON m.song_melody_id = s.song_melody_id
             WHERE s.hymn_book_id = ?
               AND CONVERT(LOWER(m.name1) USING utf8mb4) COLLATE utf8mb4_general_ci LIKE ?
             ORDER BY CONVERT(REPLACE(m.name1, ' ', '') USING utf8mb4) COLLATE utf8mb4_general_ci,
                      id, s.song_number",
            [$bookId, $letter . '%'],
        )->getResultArray());
    }

    /** @return list<array<string, mixed>> */
    public function meters(int $bookId, int $digits): array
    {
        return $this->group($this->db->query(
            'SELECT m.song_meter_id AS id, m.meter AS label, m.digits AS secondary, s.song_number
             FROM songs s JOIN song_meters m ON m.song_meter_id = s.song_meter_id
             WHERE s.hymn_book_id = ? AND m.digits = ?
             ORDER BY CONVERT(m.meter USING utf8mb4) COLLATE utf8mb4_general_ci, id, s.song_number',
            [$bookId, $digits],
        )->getResultArray());
    }

    /** @return list<int> */
    public function meterDigits(int $bookId): array
    {
        return array_map(
            static fn (array $row): int => (int) $row['digits'],
            $this->db->query(
                'SELECT DISTINCT m.digits FROM songs s JOIN song_meters m ON m.song_meter_id = s.song_meter_id
                 WHERE s.hymn_book_id = ? ORDER BY m.digits',
                [$bookId],
            )->getResultArray(),
        );
    }

    /** @param list<array<string, mixed>> $rows
     *  @return list<array<string, mixed>>
     */
    private function group(array $rows): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            if (! isset($groups[$id])) {
                $groups[$id] = [
                    'id' => $id, 'label' => $row['label'] ?? '',
                    'secondary' => $row['secondary'] ?? '', 'songs' => [],
                ];
            }
            $groups[$id]['songs'][(int) $row['song_number']] = (int) $row['song_number'];
        }
        foreach ($groups as &$group) {
            $group['songs'] = array_values($group['songs']);
            sort($group['songs'], SORT_NUMERIC);
        }
        unset($group);

        return array_values($groups);
    }
}
