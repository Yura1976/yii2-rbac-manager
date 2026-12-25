<?php

namespace yura1976\rbac\migrations;

use yii\db\Migration;

/**
 * Password reset codes of {@see \yura1976\rbac\reset\DbResetCodeProvider} (not needed when you use your own provider).
 */
class M241225000300StaffResetCode extends Migration
{
    public $table = '{{%staff_reset_code}}';

    public function safeUp()
    {
        $this->createTable($this->table, [
            'user_id' => $this->integer()->notNull(),
            'code_hash' => $this->string(255)->null(),
            'expires_at' => $this->integer()->notNull()->defaultValue(0),
            'attempts' => $this->integer()->notNull()->defaultValue(0),
            'sent_at' => $this->integer()->notNull()->defaultValue(0),
            'day' => $this->integer()->notNull()->defaultValue(0),
            'sent_today' => $this->integer()->notNull()->defaultValue(0),
            'PRIMARY KEY ([[user_id]])',
        ]);
    }

    public function safeDown()
    {
        $this->dropTable($this->table);
    }
}
