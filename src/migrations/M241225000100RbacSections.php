<?php

namespace yura1976\rbac\migrations;

use Yii;
use yii\db\Migration;
use yura1976\rbac\RbacManager;

/**
 * Base permissions and roles. Needs the RBAC tables of Yii (`php yii migrate --migrationPath=@yii/rbac/migrations`).
 *  - permission `backend` (enter the admin panel) — child of every staff role;
 *  - permissions `sec:<section>:<level>` from the `rbac` component config;
 *  - role `admin` — all sections; role `superadmin` — no matrix, passes every check (assign it with `php yii staff/superadmin <e-mail>`).
 * New sections added later get their permissions automatically when «Roles and permissions» is opened.
 */
class M241225000100RbacSections extends Migration
{
    public function safeUp()
    {
        $m = RbacManager::current();
        $auth = Yii::$app->authManager;

        $backend = $auth->getPermission($m->staffPermission);
        if (!$backend) {
            $backend = $auth->createPermission($m->staffPermission);
            $backend->description = RbacManager::t('Enter the admin panel');
            $auth->add($backend);
        }
        foreach ($m->permissions() as $name => $description) {
            if (!$auth->getPermission($name)) {
                $p = $auth->createPermission($name);
                $p->description = $description;
                $auth->add($p);
            }
        }
        $admin = $auth->getRole($m->adminRole);
        if (!$admin) {
            $admin = $auth->createRole($m->adminRole);
            $admin->description = RbacManager::t('Administrator');
            $auth->add($admin);
        }
        $this->grant($admin, array_merge([$m->staffPermission], array_keys($m->permissions())));
        $super = $auth->getRole($m->superadminRole);
        if (!$super) {
            $super = $auth->createRole($m->superadminRole);
            $super->description = RbacManager::t('Superadministrator');
            $auth->add($super);
        }
        $this->grant($super, [$m->staffPermission]);
        $auth->invalidateCache();
    }

    private function grant($role, array $names)
    {
        $auth = Yii::$app->authManager;
        foreach ($names as $name) {
            $item = $auth->getPermission($name);
            if ($item && !$auth->hasChild($role, $item)) {
                $auth->addChild($role, $item);
            }
        }
    }

    public function safeDown()
    {
        $m = RbacManager::current();
        $auth = Yii::$app->authManager;
        foreach ([$m->superadminRole, $m->adminRole] as $name) {
            if ($role = $auth->getRole($name)) {
                $auth->remove($role);
            }
        }
        foreach ($auth->getPermissions() as $name => $p) {
            if ($name === $m->staffPermission || $m->isSectionPermission($name)) {
                $auth->remove($p);
            }
        }
        $auth->invalidateCache();
    }
}
