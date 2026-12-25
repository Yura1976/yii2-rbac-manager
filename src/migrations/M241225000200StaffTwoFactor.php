<?php

namespace yura1976\rbac\migrations;

use yii\db\Migration;
use yura1976\rbac\RbacManager;

/** 2FA of staff: TOTP secrets (encrypted), backup codes (hashes), trusted devices. */
class M241225000200StaffTwoFactor extends Migration
{
    public function safeUp()
    {
        $m = RbacManager::current();
        $c = $m->getTwoFactorConfig();
        $fk = $this->db->driverName !== 'sqlite';
        $this->createTable($c->table, [
            'user_id' => $this->integer()->notNull(),
            'secret' => $this->c($this->text()->notNull(), 'TOTP secret, encrypted'),
            'enabled_at' => $this->integer()->notNull(),
            'last_step' => $this->c($this->bigInteger()->null(), 'last accepted 30-second step: no code twice'),
            'fails' => $this->c($this->integer()->notNull()->defaultValue(0), 'wrong codes in a row'),
            'locked_until' => $this->integer()->null(),
            'PRIMARY KEY ([[user_id]])',
        ]);
        $fk && $this->addForeignKey('fk_staff_two_factor_user', $c->table, 'user_id', $m->userTable, 'id', 'CASCADE', 'CASCADE');

        $this->createTable($c->backupTable, [
            'id' => $this->primaryKey(),
            'user_id' => $this->integer()->notNull(),
            'code_hash' => $this->string(64)->notNull(),
            'created_at' => $this->integer()->notNull(),
            'used_at' => $this->integer()->null(),
        ]);
        $this->createIndex('idx_staff_backup_code_user', $c->backupTable, 'user_id');
        $fk && $this->addForeignKey('fk_staff_backup_code_user', $c->backupTable, 'user_id', $m->userTable, 'id', 'CASCADE', 'CASCADE');

        $this->createTable($c->deviceTable, [
            'id' => $this->primaryKey(),
            'user_id' => $this->integer()->notNull(),
            'token_hash' => $this->string(64)->notNull(),
            'key_fp' => $this->c($this->string(32)->notNull(), 'auth key fingerprint: password changed — device no longer trusted'),
            'user_agent' => $this->string(255)->null(),
            'ip' => $this->string(45)->null(),
            'created_at' => $this->integer()->notNull(),
            'expires_at' => $this->integer()->notNull(),
            'last_used_at' => $this->integer()->null(),
        ]);
        $this->createIndex('idx_staff_trusted_device_token', $c->deviceTable, 'token_hash', true);
        $this->createIndex('idx_staff_trusted_device_user', $c->deviceTable, 'user_id');
        $fk && $this->addForeignKey('fk_staff_trusted_device_user', $c->deviceTable, 'user_id', $m->userTable, 'id', 'CASCADE', 'CASCADE');
    }

    public function safeDown()
    {
        $c = RbacManager::current()->getTwoFactorConfig();
        $this->dropTable($c->deviceTable);
        $this->dropTable($c->backupTable);
        $this->dropTable($c->table);
    }

    /** column comments are not supported by SQLite */
    private function c($column, string $comment)
    {
        return $this->db->driverName === 'sqlite' ? $column : $column->comment($comment);
    }
}
