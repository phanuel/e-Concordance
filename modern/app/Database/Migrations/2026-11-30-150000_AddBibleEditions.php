<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddBibleEditions extends Migration
{
    public function up()
    {
        $edition = ['type' => 'VARCHAR', 'constraint' => 64];
        $integer = ['type' => 'INT', 'unsigned' => true];
        $text = ['type' => 'TEXT'];
        $this->forge->addField([
            'edition_id' => $edition,
            'name' => ['type' => 'VARCHAR', 'constraint' => 255],
            'revision' => $text, 'source_url' => $text,
            'licence' => $text, 'licence_url' => $text, 'credit' => $text,
            'source_sha256' => ['type' => 'CHAR', 'constraint' => 64],
        ]);
        $this->forge->addKey('edition_id', true);
        $this->forge->createTable('bible_editions', false, ['ENGINE' => 'InnoDB']);

        $this->forge->addField([
            'edition_id' => $edition, 'bible_book_id' => $integer, 'global_book_id' => $integer,
            'identifier' => ['type' => 'VARCHAR', 'constraint' => 100],
            'osis_id' => ['type' => 'VARCHAR', 'constraint' => 20],
            'name' => $text, 'abbreviation' => $text, 'complete_name' => $text,
            'chapters' => $integer, 'is_new_testament' => $integer,
        ]);
        $this->forge->addKey(['edition_id', 'bible_book_id'], true);
        $this->forge->addUniqueKey(['edition_id', 'identifier']);
        $this->forge->addForeignKey('edition_id', 'bible_editions', 'edition_id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('bible_edition_books', false, ['ENGINE' => 'InnoDB']);

        $this->forge->addField([
            'edition_id' => $edition, 'bible_book_id' => $integer, 'chapter' => $integer,
            'osis_xml' => ['type' => 'MEDIUMTEXT'],
        ]);
        $this->forge->addKey(['edition_id', 'bible_book_id', 'chapter'], true);
        $this->forge->addForeignKey(['edition_id', 'bible_book_id'], 'bible_edition_books',
            ['edition_id', 'bible_book_id'], 'CASCADE', 'CASCADE');
        $this->forge->createTable('bible_edition_chapters', false, ['ENGINE' => 'InnoDB']);

        $this->forge->addField([
            'bible_verse_id' => $integer + ['auto_increment' => true],
            'edition_id' => $edition, 'bible_book_id' => $integer,
            'chapter' => $integer, 'verse' => $integer, 'text' => $text,
        ]);
        $this->forge->addKey('bible_verse_id', true);
        $this->forge->addUniqueKey(['edition_id', 'bible_book_id', 'chapter', 'verse']);
        $this->forge->addForeignKey(['edition_id', 'bible_book_id', 'chapter'], 'bible_edition_chapters',
            ['edition_id', 'bible_book_id', 'chapter'], 'CASCADE', 'CASCADE');
        $this->forge->createTable('bible_edition_verses', false, ['ENGINE' => 'InnoDB']);
    }

    public function down()
    {
        foreach (['bible_edition_verses', 'bible_edition_chapters', 'bible_edition_books', 'bible_editions'] as $table) {
            $this->forge->dropTable($table);
        }
    }
}
