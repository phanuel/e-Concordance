<?php

namespace App\Models;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use RuntimeException;

final class StudyNoteRepository
{
    public const DEFAULT_COLOR = 'yellow';
    public const HIGHLIGHT_COLORS = ['yellow' => 'Jaune', 'green' => 'Vert', 'blue' => 'Bleu', 'pink' => 'Rose', 'orange' => 'Orange'];

    private BaseConnection $db;
    private StudyCitationRepository $citations;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
        $this->citations = new StudyCitationRepository($this->db);
    }

    /** @return list<array<string, mixed>> */
    public function all(int $userId): array
    {
        $notes = $this->db->table('study_notes')->where('user_id', $userId)
            ->where('deleted_at', null)
            ->orderBy('kind')->orderBy('title')->get()->getResultArray();
        if ($notes === []) {
            return [];
        }
        $uuids = array_column($notes, 'note_uuid');
        $passages = $this->db->table('study_note_passages')->where('user_id', $userId)
            ->whereIn('note_uuid', $uuids)->orderBy('passage_id')->get()->getResultArray();
        $byNote = [];
        foreach ($passages as $passage) {
            $byNote[$passage['note_uuid']][] = $passage;
        }
        foreach ($notes as &$note) {
            $note['passages'] = $byNote[$note['note_uuid']] ?? [];
        }
        unset($note);
        return $notes;
    }

    /** @return list<array<string, mixed>> */
    public function forChapter(int $userId, string $edition, string $book, int $chapter): array
    {
        $rows = $this->db->table('study_note_passages p')
            ->select('p.note_uuid, p.edition_id, p.book_identifier, p.chapter, p.end_chapter,
                p.start_verse, p.end_verse, p.start_offset, p.end_offset, n.kind, n.title, n.highlight_color AS color')
            ->select("CASE WHEN n.kind = 'highlight' THEN LEFT(p.excerpt, 61) ELSE LEFT(n.body, 241) END AS preview", false)
            ->join('study_notes n', 'n.user_id = p.user_id AND n.note_uuid = p.note_uuid')
            ->where('p.user_id', $userId)->where('p.edition_id', $edition)
            ->where('n.deleted_at', null)
            ->where('p.book_identifier', $book)->where('p.chapter <=', $chapter)
            ->where('p.end_chapter >=', $chapter)
            ->orderBy('p.start_verse')->orderBy('p.start_offset')->orderBy('p.passage_id')
            ->get()->getResultArray();
        $links = $this->citations->outgoing($userId, array_unique(array_column($rows, 'note_uuid')), $edition);
        foreach ($rows as &$row) {
            $row['citations'] = $links[$row['note_uuid']] ?? [];
        }
        return $rows;
    }

    public function citedInChapter(int $userId, string $edition, string $book, int $chapter): array
    {
        return $this->citations->incoming($userId, $edition, $book, $chapter);
    }

    /** @return list<array<string, string>> */
    public function topics(int $userId): array
    {
        return $this->db->table('study_notes')->select('note_uuid, kind, title')->select('LEFT(body, 241) AS preview', false)
            ->where('user_id', $userId)->where('kind', 'topic')->where('deleted_at', null)
            ->orderBy('updated_at', 'DESC')
            ->limit(100)
            ->get()->getResultArray();
    }

    /** @return array<string, mixed>|null */
    public function find(int $userId, string $uuid): ?array
    {
        $note = $this->db->table('study_notes')->where('user_id', $userId)
            ->where('note_uuid', $uuid)->where('deleted_at', null)->get()->getRowArray();
        if ($note !== null) {
            $note['citations'] = $this->citations->outgoing($userId, [$uuid])[$uuid] ?? [];
            $note['passages'] = $this->db->table('study_note_passages')->where('user_id', $userId)
                ->where('note_uuid', $uuid)->orderBy('passage_id')->get()->getResultArray();
        }
        return $note;
    }

    /** @param list<string> $uuids @return array<string, array<string, mixed>> */
    public function findByUuids(int $userId, array $uuids): array
    {
        if ($uuids === []) {
            return [];
        }
        $notes = $this->db->table('study_notes')->where('user_id', $userId)
            ->whereIn('note_uuid', $uuids)->get()->getResultArray();
        $passages = $this->db->table('study_note_passages')->where('user_id', $userId)
            ->whereIn('note_uuid', $uuids)->orderBy('passage_id')->get()->getResultArray();
        $byNote = [];
        foreach ($passages as $passage) {
            $byNote[$passage['note_uuid']][] = $passage;
        }
        $result = [];
        foreach ($notes as $note) {
            $note['passages'] = $byNote[$note['note_uuid']] ?? [];
            $result[$note['note_uuid']] = $note;
        }
        return $result;
    }

    /** @param list<array<string, mixed>> $passages */
    public function save(int $userId, string $uuid, string $kind, string $title, string $body, array $passages, ?string $color = null): void
    {
        $now = date('Y-m-d H:i:s');
        $this->db->transBegin();
        try {
            $existing = $this->db->table('study_notes')->where('user_id', $userId)
                ->where('note_uuid', $uuid)->get()->getRowArray();
            $record = [
                'user_id' => $userId, 'note_uuid' => $uuid, 'kind' => $kind,
                'title' => $title, 'body' => $body, 'updated_at' => $now,
                'highlight_color' => $kind === 'highlight' ? ($color ?? self::DEFAULT_COLOR) : null,
            ];
            if ($existing === null) {
                $record['created_at'] = $now;
                $record['revision'] = 1;
                $this->db->table('study_notes')->insert($record);
            } else {
                $record['revision'] = (int) $existing['revision'] + 1;
                $record['deleted_at'] = null;
                $this->db->table('study_notes')->where('user_id', $userId)
                    ->where('note_uuid', $uuid)->update($record);
                $this->db->table('study_note_passages')->where('user_id', $userId)
                    ->where('note_uuid', $uuid)->delete();
            }
            foreach ($passages as $passage) {
                $this->db->table('study_note_passages')->insert([
                    'user_id' => $userId, 'note_uuid' => $uuid,
                    'edition_id' => $passage['edition_id'], 'book_identifier' => $passage['book_identifier'],
                    'chapter' => $passage['chapter'], 'end_chapter' => $passage['end_chapter'] ?? $passage['chapter'],
                    'start_verse' => $passage['start_verse'],
                    'end_verse' => $passage['end_verse'], 'start_offset' => $passage['start_offset'],
                    'end_offset' => $passage['end_offset'], 'excerpt' => $passage['excerpt'],
                    'created_at' => $now,
                ]);
            }
            if ($kind !== 'highlight' || ($existing !== null && $existing['kind'] !== 'highlight')) {
                $this->citations->replace($userId, $uuid, $body);
            }
            if ($this->db->transStatus() === false) {
                throw new RuntimeException('Unable to persist study note.');
            }
            $this->db->transCommit();
        } catch (\Throwable $exception) {
            $this->db->transRollback();
            throw $exception;
        }
    }

    public function delete(int $userId, string $uuid): bool
    {
        $builder = $this->db->table('study_notes')->where('user_id', $userId)
            ->where('note_uuid', $uuid)->where('deleted_at', null);
        $builder->set('revision', 'revision + 1', false);
        return $builder->update(['deleted_at' => date('Y-m-d H:i:s')]) && $this->db->affectedRows() === 1;
    }

    public function restore(int $userId, string $uuid): bool
    {
        $builder = $this->db->table('study_notes')->where('user_id', $userId)
            ->where('note_uuid', $uuid)->where('deleted_at IS NOT NULL', null, false);
        $builder->set('revision', 'revision + 1', false);
        return $builder->update(['deleted_at' => null]);
    }

    /** @return array{notes: list<array<string, mixed>>, total: int, pages: int, page: int} */
    public function listing(int $userId, string $query, int $page, int $perPage = 50): array
    {
        $builder = $this->db->table('study_notes')->where('user_id', $userId)->where('deleted_at', null)
            ->whereIn('kind', ['passage', 'topic']);
        if ($query !== '') {
            $passageMatches = $this->db->table('study_note_passages')->select('note_uuid')
                ->where('user_id', $userId)->like('excerpt', $query);
            $builder->groupStart()->like('title', $query)->orLike('body', $query)
                ->orWhereIn('note_uuid', $passageMatches)->groupEnd();
        }
        $total = $builder->countAllResults(false);
        $pages = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $pages);
        $rows = $builder->orderBy('kind')->orderBy('title')
            ->limit($perPage, ($page - 1) * $perPage)->get()->getResultArray();
        if ($rows === []) {
            return ['notes' => [], 'total' => $total, 'pages' => $pages, 'page' => $page];
        }
        $uuids = array_column($rows, 'note_uuid');
        $passages = $this->db->table('study_note_passages')->where('user_id', $userId)
            ->whereIn('note_uuid', $uuids)->orderBy('passage_id')->get()->getResultArray();
        $byNote = [];
        foreach ($passages as $passage) {
            $byNote[$passage['note_uuid']][] = $passage;
        }
        foreach ($rows as &$row) {
            $row['passages'] = $byNote[$row['note_uuid']] ?? [];
        }
        unset($row);
        return [
            'notes' => $rows, 'total' => $total,
            'pages' => $pages, 'page' => $page,
        ];
    }

    /** @return list<array<string, mixed>> */
    public function trashed(int $userId): array
    {
        $notes = $this->db->table('study_notes')->where('user_id', $userId)
            ->where('deleted_at IS NOT NULL', null, false)->orderBy('deleted_at', 'DESC')
            ->limit(100)->get()->getResultArray();
        if ($notes === []) {
            return [];
        }
        $uuids = array_column($notes, 'note_uuid');
        $passages = $this->db->table('study_note_passages')->where('user_id', $userId)
            ->whereIn('note_uuid', $uuids)->orderBy('passage_id')->get()->getResultArray();
        $byNote = [];
        foreach ($passages as $passage) {
            $byNote[$passage['note_uuid']][] = $passage;
        }
        foreach ($notes as &$note) {
            $note['passages'] = $byNote[$note['note_uuid']] ?? [];
        }
        unset($note);
        return $notes;
    }

}
