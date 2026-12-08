<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

final class AddAccountTokens extends Migration
{
    public function up()
    {
        $this->forge->addColumn('study_users', [
            'email_verified_at' => ['type' => 'DATETIME', 'null' => true],
        ]);
        $this->forge->addField([
            'token_id' => ['type' => 'INT', 'unsigned' => true, 'auto_increment' => true],
            'user_id' => ['type' => 'BIGINT', 'unsigned' => true],
            'purpose' => ['type' => 'VARCHAR', 'constraint' => 20],
            'token_hash' => ['type' => 'CHAR', 'constraint' => 64],
            'expires_at' => ['type' => 'DATETIME'],
            'created_at' => ['type' => 'DATETIME'],
        ]);
        $this->forge->addKey('token_id', true);
        $this->forge->addUniqueKey(['user_id', 'purpose']);
        $this->forge->addUniqueKey('token_hash');
        $this->forge->addForeignKey('user_id', 'study_users', 'user_id', 'CASCADE', 'CASCADE');
        $this->forge->createTable('study_account_tokens', false, ['ENGINE' => 'InnoDB']);
    }

    public function down()
    {
        $this->forge->dropTable('study_account_tokens');
        $this->forge->dropColumn('study_users', 'email_verified_at');
    }
}
