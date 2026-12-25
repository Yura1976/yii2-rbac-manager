<?php

namespace yura1976\rbac\migrations;

use yii\db\Migration;

/**
 * 1.1.0: sections and route bindings edited by the superadmin on top of the config.
 *  - `rbac_section` — a section created in the admin panel (source `db`) or changes of a config section (source `config`:
 *    title, levels, personal data flag, order; NULL — as in the config). No row — the section is exactly as in the config.
 *  - `rbac_route` — route `controller/action` (or `controller/*` — the whole controller, standard actions by levels)
 *    → section and level; section `!` — superadmin only.
 * Without the tables (migration not applied) the package works from the config only.
 */
class M261225100000RbacSectionOverrides extends Migration
{
    public $sectionTable = '{{%rbac_section}}';
    public $routeTable = '{{%rbac_route}}';

    public function safeUp()
    {
        $options = $this->db->driverName === 'mysql' ? 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci ENGINE=InnoDB' : null;
        $this->createTable($this->sectionTable, [
            'id' => $this->primaryKey(),
            'section' => $this->string(32)->notNull(),
            'source' => $this->string(8)->notNull()->defaultValue('db'),
            'title' => $this->string(255)->null(),
            'levels' => $this->string(64)->null(),
            'pd' => $this->boolean()->null(),
            'sort' => $this->integer()->null(),
            'created_at' => $this->integer()->notNull()->defaultValue(0),
            'updated_at' => $this->integer()->notNull()->defaultValue(0),
            'updated_by' => $this->integer()->null(),
        ], $options);
        $this->createIndex('ux_rbac_section_section', $this->sectionTable, 'section', true);

        $this->createTable($this->routeTable, [
            'id' => $this->primaryKey(),
            'route' => $this->string(191)->notNull(),
            'section' => $this->string(32)->notNull(),
            'level' => $this->string(16)->null(),
            'created_at' => $this->integer()->notNull()->defaultValue(0),
            'updated_at' => $this->integer()->notNull()->defaultValue(0),
            'updated_by' => $this->integer()->null(),
        ], $options);
        $this->createIndex('ux_rbac_route_route', $this->routeTable, 'route', true);
    }

    public function safeDown()
    {
        $this->dropTable($this->routeTable);
        $this->dropTable($this->sectionTable);
    }
}
