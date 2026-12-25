<?php

namespace yura1976\rbac\tests;

use Yii;
use yii\web\ForbiddenHttpException;
use yura1976\audit\models\AuditEvent;
use yura1976\rbac\RbacManager;

class RbacManagerTest extends TestCase
{
    public function testResolve()
    {
        $m = RbacManager::current();
        $this->assertSame(['orders', 'view'], $m->resolve('orders', 'index'));
        $this->assertSame(['orders', 'edit'], $m->resolve('orders', 'update'));
        $this->assertSame(['pages', 'edit'], $m->resolve('orders', 'secret'), 'action of another section');
        $this->assertSame(['orders', 'export'], $m->resolve('orders', 'index', ['exportFull_w0' => 1]), 'grid export');
        $this->assertNull($m->resolve('orders', 'unknown'));
        $this->assertNull($m->resolve('nope', 'index'));
        $this->assertSame('sec:orders:edit', $m->permission('orders', 'edit'));
        $this->assertSame(['orders', 'edit'], $m->parsePermission('sec:orders:edit'));
        $this->assertArrayHasKey('sec:pages:edit', $m->permissions());
    }

    public function testMigrationCreatedPermissionsAndRoles()
    {
        $auth = Yii::$app->authManager;
        $this->assertNotNull($auth->getPermission('backend'));
        $this->assertNotNull($auth->getPermission('sec:orders:export'));
        $this->assertTrue($auth->hasChild($auth->getRole('admin'), $auth->getPermission('sec:orders:delete')));
        $this->assertNotNull($auth->getRole('superadmin'));
    }

    public function testSuperadminPassesEverything()
    {
        $u = $this->createUser('boss@example.com', ['superadmin']);
        $m = RbacManager::current();
        $this->assertTrue($m->isSuperadmin($u->id));
        $this->assertTrue(Yii::$app->authManager->checkAccess($u->id, 'anything-at-all'));
        $this->assertTrue($m->allowed(null, $u->id), 'unmapped action — superadmin only');
    }

    public function testAccessFilter()
    {
        $this->createRole('reader', ['orders' => ['view']]);
        $u = $this->createUser('reader@example.com', ['reader']);
        $this->login($u);
        $this->assertSame('list', $this->runRoute('orders/index'));
        $this->assertSame(1, (int)AuditEvent::find()->where(['kind' => 'view', 'section' => 'orders'])->count(), 'personal data view is logged');
        try {
            $this->runRoute('orders/update');
            $this->fail('no edit permission');
        } catch (ForbiddenHttpException $e) {
            $this->assertSame('No permission: «Orders» — edit.', $e->getMessage());
        }
        $this->assertSame(1, (int)AuditEvent::find()->where(['kind' => 'denied'])->count());
        try {
            $this->runRoute('role/index');
            $this->fail('superadmin only');
        } catch (ForbiddenHttpException $e) {
        }
    }

    public function testGuestAndNonStaff()
    {
        $u = $this->createUser('site-user@example.com');
        $this->login($u);
        $this->expectException(ForbiddenHttpException::class);
        $this->runRoute('orders/index');
    }

    public function testSessionGuardEndsOtherSessionsAfterPasswordChange()
    {
        $this->createRole('reader', ['orders' => ['view']]);
        $u = $this->createUser('reader@example.com', ['reader']);
        $this->login($u);
        $this->assertSame('list', $this->runRoute('orders/index'));
        Yii::$app->db->createCommand()->update('user', ['auth_key' => 'changed-elsewhere'], ['id' => $u->id])->execute();
        $this->runRoute('orders/index');
        $this->assertTrue(Yii::$app->user->isGuest, 'logged out');
        $this->assertSame(1, (int)AuditEvent::find()->where(['kind' => 'logout'])->count());
    }

    public function testRussianTranslation()
    {
        Yii::$app->language = 'ru-RU';
        $this->assertSame('Чтение', RbacManager::current()->levelLabels()['view']);
        $this->assertSame('Сотрудники и роли', RbacManager::current()->sectionTitle('staff'));
    }
}
