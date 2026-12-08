<?php

namespace App\Models;

use App\Libraries\BibleReference;
use CodeIgniter\Database\BaseConnection;

final class StudyCitationRepository
{
    private ?array $readers = null;
    private array $chapterVerses = [];

    public function __construct(private BaseConnection $db)
    {
    }

    /** Called inside the note transaction, including during import and backfill. */
    public function replace(int $userId, string $uuid, string $body): void
    {
        $key = ['user_id' => $userId, 'note_uuid' => $uuid];
        $this->db->table('study_note_citations')->where($key)->delete();
        if (! preg_match('/\d/', $body)) {
            return;
        }
        if ($this->readers === null) {
            $this->readers = [];
            $books = $this->db->table('bible_edition_books')
                ->select('edition_id, bible_book_id, name, abbreviation, identifier, osis_id, chapters')->get()->getResultArray();
            $editions = [];
            foreach ($books as $book) {
                $editions[$book['edition_id']][] = $book;
            }
            foreach ($editions as $edition => $catalogue) {
                $this->readers[$edition] = new BibleReference($catalogue);
            }
        }
        $rows = [];
        foreach ($this->readers as $edition => $reader) {
            foreach ($reader->citations($body) as $citation) {
                $id = $citation['book']['bible_book_id'];
                $chapter = $citation['chapter'];
                $available = $this->chapterVerses[$edition][$id][$chapter] ??= array_column(
                    $this->db->table('bible_edition_verses')->select('verse')->where([
                        'edition_id' => $edition, 'bible_book_id' => $id, 'chapter' => $chapter,
                    ])->get()->getResultArray(), 'verse');
                if (array_diff($citation['verses'], $available) !== []) {
                    continue;
                }
                $rows[] = $key + ['edition_id' => $edition, 'book_identifier' => $citation['book']['identifier'],
                    'chapter' => $chapter, 'verse_spec' => BibleReference::verseSpec($citation['verses']),
                    'start_offset' => $citation['start_offset'], 'end_offset' => $citation['end_offset']];
            }
        }
        if ($rows !== []) {
            $this->db->table('study_note_citations')->insertBatch($rows);
        }
    }

    /** Outgoing links, grouped by note. A margin preview must never link a truncated citation. */
    public function outgoing(int $userId, array $uuids, ?string $previewEdition = null): array
    {
        if ($uuids === []) {
            return [];
        }
        $query = $this->db->table('study_note_citations')->select('note_uuid, edition_id, book_identifier, chapter, verse_spec, start_offset, end_offset')
            ->where('user_id', $userId)->whereIn('note_uuid', $uuids);
        if ($previewEdition !== null) {
            $query->where('edition_id', $previewEdition)->where('end_offset <=', 240);
        }
        $result = [];
        foreach ($query->orderBy('start_offset')->get()->getResultArray() as $row) {
            $verses = BibleReference::verseNumbers($row['verse_spec']);
            $path = 'bible/read/' . $row['book_identifier'] . '/' . $row['chapter'] . '/' . $verses[0];
            $result[$row['note_uuid']][] = [
                'edition' => $row['edition_id'], 'book' => $row['book_identifier'], 'chapter' => (int) $row['chapter'],
                'verses' => $verses, 'start' => (int) $row['start_offset'], 'end' => (int) $row['end_offset'],
                'url' => BibleRepository::url($path, $row['edition_id'], count($verses) > 1 ? ['verses' => $row['verse_spec']] : []),
            ];
        }
        return $result;
    }

    public function incoming(int $userId, string $edition, string $book, int $chapter): array
    {
        helper('study');
        $rows = $this->db->table('study_note_citations c')->distinct()->select('c.note_uuid, c.verse_spec, n.kind, n.title')
            ->select('LEFT(n.body, 241) AS preview', false)
            ->join('study_notes n', 'n.user_id = c.user_id AND n.note_uuid = c.note_uuid')
            ->where(['c.user_id' => $userId, 'c.edition_id' => $edition, 'c.book_identifier' => $book,
                'c.chapter' => $chapter, 'n.deleted_at' => null])->orderBy('c.note_uuid')->get()->getResultArray();
        return array_map(static fn (array $row): array => [
            'uuid' => $row['note_uuid'], 'title' => study_label($row), 'verses' => BibleReference::verseNumbers($row['verse_spec']),
        ], $rows);
    }
}
