<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddStudyNotes extends Migration
{
    public function up()
    {
        $this->forge->addField([
            'user_id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'email' => ['type' => 'VARCHAR', 'constraint' => 254],
            'password_hash' => ['type' => 'VARCHAR', 'constraint' => 255],
            'created_at' => ['type' => 'DATETIME'],
            'updated_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('user_id', true);
        $this->forge->addUniqueKey('email');
        $this->forge->createTable('study_users', false, ['ENGINE' => 'InnoDB']);

        $this->forge->addField([
            'user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'note_uuid' => ['type' => 'CHAR', 'constraint' => 36],
            'kind' => ['type' => 'VARCHAR', 'constraint' => 12],
            'title' => ['type' => 'VARCHAR', 'constraint' => 200],
            'body' => ['type' => 'MEDIUMTEXT'],
            'created_at' => ['type' => 'DATETIME'],
            'updated_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey(['user_id', 'note_uuid'], true);
        $this->forge->addKey(['user_id', 'kind', 'updated_at']);
        $this->forge->addForeignKey('user_id', 'study_users', 'user_id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('study_notes', false, ['ENGINE' => 'InnoDB']);

        $this->forge->addField([
            'passage_id' => ['type' => 'BIGINT', 'unsigned' => true, 'auto_increment' => true],
            'user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'note_uuid' => ['type' => 'CHAR', 'constraint' => 36],
            'edition_id' => ['type' => 'VARCHAR', 'constraint' => 64],
            'book_identifier' => ['type' => 'VARCHAR', 'constraint' => 100],
            'chapter' => ['type' => 'SMALLINT', 'unsigned' => true],
            'start_verse' => ['type' => 'SMALLINT', 'unsigned' => true],
            'end_verse' => ['type' => 'SMALLINT', 'unsigned' => true],
            'start_offset' => ['type' => 'INT', 'unsigned' => true],
            'end_offset' => ['type' => 'INT', 'unsigned' => true],
            'excerpt' => ['type' => 'TEXT'],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('passage_id', true);
        $this->forge->addKey(['edition_id', 'book_identifier', 'chapter']);
        $this->forge->addKey(['user_id', 'note_uuid']);
        $this->forge->addForeignKey(['user_id', 'note_uuid'], 'study_notes', ['user_id', 'note_uuid'], 'CASCADE', 'CASCADE');
        $this->forge->createTable('study_note_passages', false, ['ENGINE' => 'InnoDB']);
    }

    public function down()
    {
        $this->forge->dropTable('study_note_passages');
        $this->forge->dropTable('study_notes');
        $this->forge->dropTable('study_users');
    }
}
