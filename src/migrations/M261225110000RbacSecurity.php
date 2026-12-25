<?php

namespace yura1976\rbac\migrations;

use yii\db\Migration;
use yura1976\rbac\RbacManager;

/**
 * 1.1.0: page «Security» — settings of the package edited by the superadmin (`rbac_setting`, now: roles that must use 2FA)
 * and voluntary 2FA (`staff_two_factor.voluntary`: 1 — the staff member enabled it themselves, the code is asked even when
 * their roles do not require it; 0 — set up because a role required it, not asked when the requirement is switched off).
 * Needs the 2FA tables ({@see M241225000200StaffTwoFactor}).
 */
class M261225110000RbacSecurity extends Migration
{
    public $settingTable = '{{%rbac_setting}}';
    /** @var string|null 2FA table; null — from the `rbac` component */
    public $twoFactorTable;

    private function twoFactorTable(): string
    {
        if ($this->twoFactorTable === null) {
            $m = RbacManager::find();
            $this->twoFactorTable = $m !== null ? $m->getTwoFactorConfig()->table : '{{%staff_two_factor}}';
        }
        return $this->twoFactorTable;
    }

    public function safeUp()
    {
        $options = $this->db->driverName === 'mysql' ? 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB' : null;
        $this->createTable($this->settingTable, [
            'name' => $this->string(64)->notNull(),
            'value' => $this->text()->null(),
            'updated_at' => $this->integer()->notNull()->defaultValue(0),
            'updated_by' => $this->integer()->null(),
            'PRIMARY KEY ([[name]])',
        ], $options);
        $this->addColumn($this->twoFactorTable(), 'voluntary', $this->boolean()->notNull()->defaultValue(0));
    }

    public function safeDown()
    {
        $this->dropColumn($this->twoFactorTable(), 'voluntary');
        $this->dropTable($this->settingTable);
    }
}
