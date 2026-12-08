<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddHighlightColor extends Migration
{
    public function up()
    {
        $this->forge->addColumn('study_notes', [
            'highlight_color' => ['type' => 'VARCHAR', 'constraint' => 12, 'null' => true],
        ]);
        $this->db->table('study_notes')->where('kind', 'highlight')->update(['highlight_color' => 'yellow']);
    }

    public function down()
    {
        $this->forge->dropColumn('study_notes', 'highlight_color');
    }
}
