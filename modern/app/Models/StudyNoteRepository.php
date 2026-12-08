<?php

namespace App\Models;

use CodeIgniter\Database\BaseConnection;
use Config\Database;
use RuntimeException;

final class StudyNoteRepository
{
    private BaseConnection $db;

    public function __construct(?BaseConnection $db = null)
    {
        $this->db = $db ?? Database::connect();
    }

    /** @return list<array<string, mixed>> */
    public function all(int $userId): array
    {
        $notes = $this->db->table('study_notes')->where('user_id', $userId)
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
        return $this->db->table('study_note_passages p')
            ->select('p.*, n.kind, n.title')
            ->join('study_notes n', 'n.user_id = p.user_id AND n.note_uuid = p.note_uuid')
            ->where('p.user_id', $userId)->where('p.edition_id', $edition)
            ->where('p.book_identifier', $book)->where('p.chapter', $chapter)
            ->orderBy('p.start_verse')->orderBy('p.start_offset')
            ->get()->getResultArray();
    }

    /** @return list<array<string, string>> */
    public function topics(int $userId): array
    {
        return $this->db->table('study_notes')->select('note_uuid, title')
            ->where('user_id', $userId)->where('kind', 'topic')->orderBy('updated_at', 'DESC')
            ->limit(100)
            ->get()->getResultArray();
    }

    /** @return array<string, mixed>|null */
    public function find(int $userId, string $uuid): ?array
    {
        $note = $this->db->table('study_notes')->where('user_id', $userId)
            ->where('note_uuid', $uuid)->get()->getRowArray();
        if ($note !== null) {
            $note['passages'] = $this->passages($userId, $uuid);
        }
        return $note;
    }

    /** @param list<array<string, mixed>> $passages */
    public function save(int $userId, string $uuid, string $kind, string $title, string $body, array $passages): void
    {
        $now = date('Y-m-d H:i:s');
        $this->db->transBegin();
        try {
            $existing = $this->db->table('study_notes')->where('user_id', $userId)
                ->where('note_uuid', $uuid)->get()->getRowArray();
            $record = [
                'user_id' => $userId, 'note_uuid' => $uuid, 'kind' => $kind,
                'title' => $title, 'body' => $body, 'updated_at' => $now,
            ];
            if ($existing === null) {
                $record['created_at'] = $now;
                $this->db->table('study_notes')->insert($record);
            } else {
                $this->db->table('study_notes')->where('user_id', $userId)
                    ->where('note_uuid', $uuid)->update($record);
                $this->db->table('study_note_passages')->where('user_id', $userId)
                    ->where('note_uuid', $uuid)->delete();
            }
            foreach ($passages as $passage) {
                $this->db->table('study_note_passages')->insert([
                    'user_id' => $userId, 'note_uuid' => $uuid,
                    'edition_id' => $passage['edition_id'], 'book_identifier' => $passage['book_identifier'],
                    'chapter' => $passage['chapter'], 'start_verse' => $passage['start_verse'],
                    'end_verse' => $passage['end_verse'], 'start_offset' => $passage['start_offset'],
                    'end_offset' => $passage['end_offset'], 'excerpt' => $passage['excerpt'],
                    'created_at' => $now,
                ]);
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
        return $this->db->table('study_notes')->where('user_id', $userId)->where('note_uuid', $uuid)->delete();
    }

}
