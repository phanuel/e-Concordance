<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddSongEditions extends Migration
{
    public function up()
    {
        foreach (['hymn_books', 'songs', 'song_verses', 'persons', 'song_melodies', 'song_meters', 'song_themes'] as $table) {
            $this->db->query('ALTER TABLE ' . $table . ' ENGINE=InnoDB');
        }
        $this->forge->addColumn('hymn_books', [
            'collection_identifier' => ['type' => 'VARCHAR', 'constraint' => 100, 'null' => true],
            'edition_label' => ['type' => 'VARCHAR', 'constraint' => 255, 'null' => true],
            'source_url' => ['type' => 'TEXT', 'null' => true],
            'catalogue_note' => ['type' => 'TEXT', 'null' => true],
        ]);
        $this->forge->addColumn('songs', [
            'title' => ['type' => 'TEXT', 'null' => true],
            'source_url' => ['type' => 'TEXT', 'null' => true],
            'lyrics_status' => ['type' => 'VARCHAR', 'constraint' => 20, 'default' => 'legacy'],
            'lyrics_licence' => ['type' => 'TEXT', 'null' => true],
            'lyrics_credit' => ['type' => 'TEXT', 'null' => true],
            'rights_evidence_url' => ['type' => 'TEXT', 'null' => true],
            'metadata_text' => ['type' => 'TEXT', 'null' => true],
            'score_licence' => ['type' => 'TEXT', 'null' => true],
            'score_credit' => ['type' => 'TEXT', 'null' => true],
            'score_evidence_url' => ['type' => 'TEXT', 'null' => true],
        ]);
        $this->forge->addField([
            'song_resource_id' => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'song_id' => ['type' => 'SMALLINT', 'constraint' => 5, 'unsigned' => true],
            'label' => ['type' => 'VARCHAR', 'constraint' => 255],
            'url' => ['type' => 'TEXT'],
            'kind' => ['type' => 'VARCHAR', 'constraint' => 20],
        ]);
        $this->forge->addKey('song_resource_id', true);
        $this->forge->addForeignKey('song_id', 'songs', 'song_id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('song_resources', false, ['ENGINE' => 'InnoDB']);
    }

    public function down()
    {
        $this->forge->dropTable('song_resources');
        $this->forge->dropColumn('songs', [
            'title', 'source_url', 'lyrics_status', 'lyrics_licence',
            'lyrics_credit', 'rights_evidence_url', 'metadata_text',
            'score_licence', 'score_credit', 'score_evidence_url',
        ]);
        $this->forge->dropColumn('hymn_books', [
            'collection_identifier', 'edition_label', 'source_url', 'catalogue_note',
        ]);
    }
}
