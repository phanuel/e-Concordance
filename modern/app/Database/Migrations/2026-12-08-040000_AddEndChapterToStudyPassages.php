<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddEndChapterToStudyPassages extends Migration
{
    public function up()
    {
        $this->forge->addColumn('study_note_passages', [
            'end_chapter' => ['type' => 'SMALLINT', 'unsigned' => true, 'default' => 1],
        ]);
        $this->db->query('UPDATE study_note_passages SET end_chapter = chapter');
    }

    public function down()
    {
        $this->forge->dropColumn('study_note_passages', 'end_chapter');
    }
}
