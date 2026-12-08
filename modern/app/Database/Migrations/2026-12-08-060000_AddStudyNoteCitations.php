<?php

namespace App\Database\Migrations;

use App\Models\StudyCitationRepository;
use CodeIgniter\Database\Migration;

final class AddStudyNoteCitations extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'note_uuid' => ['type' => 'CHAR', 'constraint' => 36],
            'edition_id' => ['type' => 'VARCHAR', 'constraint' => 64],
            'book_identifier' => ['type' => 'VARCHAR', 'constraint' => 100],
            'chapter' => ['type' => 'SMALLINT', 'unsigned' => true],
            'verse_spec' => ['type' => 'VARCHAR', 'constraint' => 1024],
            'start_offset' => ['type' => 'INT', 'unsigned' => true],
            'end_offset' => ['type' => 'INT', 'unsigned' => true],
        ]);
        $this->forge->addKey(['user_id', 'note_uuid', 'edition_id', 'start_offset'], true);
        $this->forge->addKey(['user_id', 'edition_id', 'book_identifier', 'chapter']);
        $this->forge->addForeignKey(['user_id', 'note_uuid'], 'study_notes', ['user_id', 'note_uuid'], 'CASCADE', 'CASCADE');
        $this->forge->createTable('study_note_citations', true, ['ENGINE' => 'InnoDB']);

        $index = new StudyCitationRepository($this->db);
        for ($offset = 0; ; $offset += count($notes)) {
            $notes = $this->db->table('study_notes')->select('user_id, note_uuid, body')->where('kind !=', 'highlight')
                ->orderBy('user_id')->orderBy('note_uuid')->get(50, $offset)->getResultArray();
            if ($notes === []) {
                break;
            }
            $this->db->transStart();
            foreach ($notes as $note) {
                $index->replace((int) $note['user_id'], $note['note_uuid'], $note['body']);
            }
            if (! $this->db->transComplete()) {
                throw new \RuntimeException('Unable to index existing study citations.');
            }
        }
    }

    public function down()
    {
        $this->forge->dropTable('study_note_citations');
    }
}
