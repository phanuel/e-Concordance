<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddStudyNoteLifecycle extends Migration
{
    public function up()
    {
        $this->forge->addColumn('study_notes', [
            'deleted_at' => ['type' => 'DATETIME', 'null' => true],
            'revision' => ['type' => 'INT', 'unsigned' => true, 'default' => 1],
        ]);
    }

    public function down()
    {
        $this->forge->dropColumn('study_notes', ['deleted_at', 'revision']);
    }
}
