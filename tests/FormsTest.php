<?php

namespace yura1976\rbac\tests;

use Yii;
use yura1976\audit\models\AuditChange;
use yura1976\rbac\models\PasswordForm;
use yura1976\rbac\models\RoleForm;
use yura1976\rbac\models\StaffForm;
use yura1976\rbac\RbacManager;
use yura1976\rbac\tests\app\User;

class FormsTest extends TestCase
{
    public function testRoleFormMatrixAddsView()
    {
        $boss = $this->createUser('boss@example.com', ['superadmin']);
        $this->login($boss);
        $f = new RoleForm(['title' => 'Editors', 'matrix' => ['orders' => ['edit' => 1], 'pages' => ['view' => 1]]]);
        $this->assertTrue($f->save());
        $this->assertSame(['sec:orders:edit', 'sec:orders:view', 'sec:pages:view'], $f->wantedPermissions());
        $loaded = RoleForm::findRole($f->name);
        $this->assertSame(['edit' => 1, 'view' => 1], $loaded->matrix['orders']);
        $this->assertArrayHasKey($f->name, StaffForm::roleList());
        $this->assertNotNull(AuditChange::findOne(['table_name' => 'auth_item_child', 'row_id' => $f->name]));

        $dup = new RoleForm(['title' => 'editors']);
        $this->assertFalse($dup->validate());
        $this->assertSame('A system role cannot be deleted.', RoleForm::delete('admin'));
        $this->assertNull(RoleForm::delete($f->name));
    }

    public function testStaffFormCreatesAccountAndRoles()
    {
        $boss = $this->createUser('boss@example.com', ['superadmin']);
        $this->login($boss);
        $f = new StaffForm(['email' => 'new@example.com', 'password' => 'long-password-1', 'roles' => ['admin']]);
        $this->assertTrue($f->save(), json_encode($f->errors));
        $u = User::findOne(['email' => 'new@example.com']);
        $this->assertTrue(Yii::$app->security->validatePassword('long-password-1', $u->password_hash));
        $this->assertContains((int)$u->id, StaffForm::staffIds());
        $this->assertContains((int)$boss->id, StaffForm::staffIds());
        $this->assertTrue(RbacManager::current()->isStaff($u->id));

        $short = new StaffForm(['email' => 'x@example.com', 'password' => 'short', 'roles' => ['admin']]);
        $this->assertFalse($short->validate());
        $none = new StaffForm(['email' => 'y@example.com', 'password' => 'long-password-1']);
        $this->assertFalse($none->validate(), 'at least one role');

        $this->assertSame('You cannot disable your own access.', StaffForm::disable((int)$boss->id));
        $this->assertNull(StaffForm::disable((int)$u->id));
        Yii::$app->authManager->invalidateCache();
        $this->assertSame([], Yii::$app->authManager->getAssignments($u->id));
    }

    public function testCannotRemoveOwnSuperadmin()
    {
        $boss = $this->createUser('boss@example.com', ['superadmin']);
        $this->login($boss);
        $f = StaffForm::fromUser($boss);
        $f->superadmin = false;
        $f->roles = ['admin'];
        $this->assertFalse($f->save());
        $this->assertArrayHasKey('superadmin', $f->errors);
    }

    public function testPasswordFormChangesAuthKey()
    {
        $u = $this->createUser('me@example.com', ['admin'], 'old-password-1');
        $this->login($u);
        $key = $u->auth_key;
        $f = new PasswordForm(['user' => $u, 'current' => 'old-password-1', 'password' => 'new-password-1', 'repeat' => 'new-password-1']);
        $this->assertTrue($f->save(), json_encode($f->errors));
        $u->refresh();
        $this->assertNotSame($key, $u->auth_key);
        $this->assertTrue(\yura1976\rbac\components\SessionGuard::valid($u), 'own session stays');
        $this->assertCount(1, Yii::$app->mailer->sent, 'password changed notification');
    }
}
