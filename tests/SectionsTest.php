<?php

namespace yura1976\rbac\tests;

use Yii;
use yii\web\ForbiddenHttpException;
use yura1976\audit\models\AuditChange;
use yura1976\audit\models\AuditEvent;
use yura1976\rbac\models\RbacRoute;
use yura1976\rbac\models\RbacSection;
use yura1976\rbac\models\RoleForm;
use yura1976\rbac\models\RouteForm;
use yura1976\rbac\models\SectionForm;
use yura1976\rbac\RbacManager;
use yura1976\rbac\widgets\UnassignedReminder;

/** 1.1.0: sections and route bindings from the database on top of the config */
class SectionsTest extends TestCase
{
    private function newSection(string $key, array $levels = ['view', 'edit'], string $title = 'Reports'): SectionForm
    {
        $f = new SectionForm(['key' => $key, 'title' => $title, 'levels' => $levels, 'pd' => false]);
        $this->assertTrue($f->save(), json_encode($f->errors));
        return $f;
    }

    private function bind(string $route, string $section, ?string $level = null): RouteForm
    {
        $f = new RouteForm(['route' => $route, 'section' => $section, 'level' => $level]);
        $this->assertTrue($f->save(), json_encode($f->errors));
        return $f;
    }

    private function denied(string $route, string $method = 'GET'): bool
    {
        try {
            $this->runRoute($route, $method);
            return false;
        } catch (ForbiddenHttpException $e) {
            return true;
        }
    }

    public function testEmptyTablesKeepTheConfig()
    {
        $m = RbacManager::current();
        $this->assertSame(['orders', 'pages'], array_keys($m->sections()));
        $this->assertSame('config', $m->sections()['orders']['source']);
        $this->assertFalse($m->sections()['orders']['overridden']);
        $this->assertSame(['orders', 'view'], $m->resolve('orders', 'index'));
        $this->assertSame(['source' => 'crud'], array_intersect_key($m->explain('orders', 'index'), ['source' => 1]));
        $this->assertNull($m->resolve('catalog', 'index'), 'not in the config — superadmin only');
    }

    public function testWithoutTablesTheConfigWorks()
    {
        Yii::$app->db->createCommand()->dropTable('rbac_route')->execute();
        Yii::$app->db->createCommand()->dropTable('rbac_section')->execute();
        Yii::$app->db->getSchema()->refresh();
        $m = RbacManager::current();
        $m->invalidate();
        $this->assertSame(['orders', 'pages'], array_keys($m->sections()));
        $this->assertSame(['pages', 'edit'], $m->resolve('orders', 'secret'));
    }

    public function testRenameConfigSectionAndReturn()
    {
        $m = RbacManager::current();
        $f = SectionForm::findSection('orders');
        $f->title = 'Customer orders';
        $this->assertTrue($f->save());
        $this->assertSame('Customer orders', $m->sections()['orders']['title']);
        $this->assertTrue($m->sections()['orders']['overridden']);
        $row = RbacSection::findOne(['section' => 'orders']);
        $this->assertSame('config', $row->source);
        $this->assertNull($row->levels, 'only the difference is stored');
        $this->assertSame('Customer orders — view', Yii::$app->authManager->getPermission('sec:orders:view')->description);
        $this->assertSame('Customer orders', $m->sectionTitle('orders'));

        $this->assertNull(SectionForm::resetSection('orders'));
        $this->assertNull(RbacSection::findOne(['section' => 'orders']));
        $this->assertSame('Orders', $m->sections()['orders']['title']);
        $this->assertSame('Orders — view', Yii::$app->authManager->getPermission('sec:orders:view')->description);
    }

    public function testSavingTheConfigValuesStoresNothing()
    {
        $f = SectionForm::findSection('pages');
        $this->assertTrue($f->save());
        $this->assertSame(0, (int)RbacSection::find()->count());
    }

    public function testNewSectionPermissionsAndRoleMatrix()
    {
        $m = RbacManager::current();
        $this->newSection('reports', ['view', 'export']);
        $this->assertSame('db', $m->sections()['reports']['source']);
        $auth = Yii::$app->authManager;
        $this->assertNotNull($auth->getPermission('sec:reports:view'));
        $this->assertNotNull($auth->getPermission('sec:reports:export'));
        $this->assertNull($auth->getPermission('sec:reports:edit'));

        $role = new RoleForm(['title' => 'Analyst', 'matrix' => ['reports' => ['export' => 1]]]);
        $this->assertTrue($role->save());
        $this->assertSame(['sec:reports:export', 'sec:reports:view'], $role->wantedPermissions());

        $boss = $this->createUser('boss@example.com', ['superadmin']);
        $this->login($boss);
        Yii::$app->layout = false;
        $html = $this->runRoute('role/index');
        $this->assertStringContainsString('Reports', $html, 'the new section is a row of the matrix');
    }

    public function testKeyRulesForNewSections()
    {
        foreach (['orders', '!', '*', 'staff', 'Bad Key', 'x'] as $key) {
            $f = new SectionForm(['key' => $key, 'title' => 'T', 'levels' => ['view']]);
            $this->assertFalse($f->validate(), $key);
            $this->assertArrayHasKey('key', $f->errors, $key);
        }
        $f = new SectionForm(['key' => 'ok', 'title' => 'T', 'levels' => ['edit']]);
        $this->assertFalse($f->validate(), 'view is required');
        $this->assertArrayHasKey('levels', $f->errors);
    }

    public function testBindingGrantsAccessByPermission()
    {
        $this->newSection('reports', ['view', 'edit']);
        $this->bind('catalog/publish', 'reports', 'edit');
        $this->createRole('publisher', ['reports' => ['view', 'edit']]);
        $this->createRole('reader', ['reports' => ['view']]);
        $pub = $this->createUser('pub@example.com', ['publisher']);
        $reader = $this->createUser('reader@example.com', ['reader']);

        $this->login($pub);
        $this->assertSame('catalog-publish', $this->runRoute('catalog/publish'));
        $this->assertTrue($this->denied('catalog/index'), 'not mapped — superadmin only');
        Yii::$app->user->logout();

        $this->login($reader);
        $this->assertTrue($this->denied('catalog/publish'), 'no edit permission');
        $this->assertSame(1, (int)AuditEvent::find()->where(['kind' => 'denied', 'section' => 'reports'])->count());
        Yii::$app->user->logout();

        $boss = $this->createUser('boss@example.com', ['superadmin']);
        $this->login($boss);
        $this->assertSame('catalog-index', $this->runRoute('catalog/index'), 'superadmin passes not mapped actions');
    }

    public function testRouteBindingOverridesConfigAndReturns()
    {
        $m = RbacManager::current();
        $this->bind('orders/secret', 'orders', 'delete');
        $this->assertSame(['orders', 'delete'], $m->resolve('orders', 'secret'));
        $this->assertSame('db', $m->explain('orders', 'secret')['source']);
        $this->assertTrue(RouteForm::unbind('orders/secret'));
        $this->assertSame(['pages', 'edit'], $m->resolve('orders', 'secret'));
        $this->assertFalse(RouteForm::unbind('orders/secret'));

        $this->bind('orders/update', '!');
        $this->assertSame('!', $m->resolve('orders', 'update')[0], 'superadmin only');
    }

    public function testWholeControllerCrudAuto()
    {
        $m = RbacManager::current();
        $this->newSection('reports', ['view', 'edit', 'delete']);
        $this->bind('catalog/*', 'reports');
        $this->assertSame(['reports', 'view'], $m->resolve('catalog', 'index'));
        $this->assertSame(['reports', 'view'], $m->resolve('catalog', 'view'));
        $this->assertSame(['reports', 'edit'], $m->resolve('catalog', 'create'));
        $this->assertSame(['reports', 'delete'], $m->resolve('catalog', 'delete'));
        $this->assertSame('db-crud', $m->explain('catalog', 'index')['source']);
        $this->assertNull($m->resolve('catalog', 'publish'), 'not a standard action — still superadmin only');
        $this->bind('catalog/publish', 'reports', 'edit');
        $this->assertSame(['reports', 'edit'], $m->resolve('catalog', 'publish'));

        // a config controller bound to another section: config levels stay, the section changes
        $this->bind('orders/*', 'reports');
        $this->assertSame(['reports', 'edit'], $m->resolve('orders', 'update'));
        $this->assertSame(['pages', 'edit'], $m->resolve('orders', 'secret'), 'explicit other section of the config stays');
        $this->assertNull($m->explain('orders', 'unknown'));
    }

    public function testProtectedAndPublicRoutesCannotBeBound()
    {
        $m = RbacManager::current();
        foreach (['staff/index', 'role/*', 'sections/index', 'site/login', 'audit/index'] as $route) {
            $f = new RouteForm(['route' => $route, 'section' => 'orders', 'level' => 'view']);
            $this->assertFalse($f->validate(), $route);
            $this->assertArrayHasKey('route', $f->errors, $route);
        }
        // a row written to the table directly is ignored for a protected route
        Yii::$app->db->createCommand()->insert('rbac_route', ['route' => 'staff/index', 'section' => 'orders', 'level' => 'view'])->execute();
        Yii::$app->db->createCommand()->insert('rbac_route', ['route' => 'role/*', 'section' => 'orders'])->execute();
        $m->invalidate();
        $this->assertSame('!', $m->resolve('staff', 'index')[0]);
        $this->assertSame('!', $m->resolve('role', 'index')[0]);

        $f = new RouteForm(['route' => 'catalog/publish', 'section' => 'orders', 'level' => 'nope']);
        $this->assertFalse($f->validate());
        $this->assertArrayHasKey('level', $f->errors);
        $f = new RouteForm(['route' => 'catalog/publish', 'section' => 'missing', 'level' => 'view']);
        $this->assertFalse($f->validate());
        $this->assertArrayHasKey('section', $f->errors);
    }

    public function testDeleteDbSectionRemovesPermissionsFromRoles()
    {
        $m = RbacManager::current();
        $auth = Yii::$app->authManager;
        $this->newSection('reports', ['view', 'edit']);
        $this->bind('catalog/publish', 'reports', 'edit');
        $this->createRole('publisher', ['reports' => ['view', 'edit'], 'orders' => ['view']]);
        $this->assertSame(1, count(SectionForm::rolesOf('reports')));

        $notes = [];
        $this->assertNull(SectionForm::deleteSection('reports', $notes));
        $this->assertStringContainsString('Roles affected: 1, bindings removed: 1', $notes[0]);
        $this->assertNull($auth->getPermission('sec:reports:view'));
        $this->assertArrayNotHasKey('sec:reports:edit', $auth->getChildren('publisher'));
        $this->assertArrayHasKey('sec:orders:view', $auth->getChildren('publisher'), 'other permissions stay');
        $this->assertNull(RbacRoute::findOne(['route' => 'catalog/publish']));
        $this->assertNull($m->resolve('catalog', 'publish'), 'back to superadmin only');

        $this->assertNotNull(SectionForm::deleteSection('orders'), 'a config section cannot be deleted');
    }

    public function testLevelsOfConfigSection()
    {
        $m = RbacManager::current();
        $auth = Yii::$app->authManager;
        $f = SectionForm::findSection('orders');
        $f->levels = ['view', 'delete', 'export'];
        $this->assertFalse($f->save(), 'edit is used by orders/update');
        $this->assertStringContainsString('orders/update', $f->getFirstError('levels'));

        $f = SectionForm::findSection('orders');
        $f->levels = ['view', 'edit', 'delete'];
        $this->assertTrue($f->save(), json_encode($f->errors));
        $this->assertNull($auth->getPermission('sec:orders:export'));
        $this->assertArrayNotHasKey('sec:orders:export', $auth->getChildren('admin'));
        $this->assertStringContainsString('sec:orders:export', $f->notes[0]);
        $this->assertNull(SectionForm::resetSection('orders'));
        $this->assertNotNull($auth->getPermission('sec:orders:export'), 'the permission is back (roles get it again in the matrix)');

        $f = SectionForm::findSection('pages');
        $f->levels = ['view', 'edit', 'delete'];
        $f->pd = true;
        $this->assertTrue($f->save());
        $this->assertNotNull($auth->getPermission('sec:pages:delete'));
        $this->assertTrue($m->isPd('pages'));
    }

    public function testResetAll()
    {
        $m = RbacManager::current();
        $this->newSection('reports');
        $f = SectionForm::findSection('orders');
        $f->title = 'Renamed';
        $f->sort = 999;
        $this->assertTrue($f->save());
        $this->assertSame(['pages', 'reports', 'orders'], array_keys($m->sections()), 'order is stored');
        $this->bind('catalog/publish', 'reports', 'view');

        SectionForm::resetAll();
        $this->assertSame(0, (int)RbacRoute::find()->count());
        $this->assertSame('Orders', $m->sections()['orders']['title']);
        $this->assertTrue($m->hasSection('reports'), 'sections of the database stay without the flag');

        SectionForm::resetAll(true);
        $this->assertFalse($m->hasSection('reports'));
        $this->assertSame(0, (int)RbacSection::find()->count());
    }

    public function testCacheOneReadAndInvalidation()
    {
        $m = RbacManager::current();
        $this->newSection('reports');
        $this->assertTrue($m->hasSection('reports'));
        // a fresh component (a new request) reads the map from the cache, not from the tables
        Yii::$app->db->createCommand()->update('rbac_section', ['title' => 'Changed behind'], ['section' => 'reports'])->execute();
        $fresh = Yii::createObject(array_merge(['class' => RbacManager::class], ['sections' => $m->configSections(), 'routes' => $m->routes]));
        $this->assertSame('Reports', $fresh->sections()['reports']['title'], 'from the cache');
        $fresh->invalidate();
        $this->assertSame('Changed behind', $fresh->sections()['reports']['title'], 'after invalidation — from the tables');

        // without a cache component the map is read once per request
        $nocache = Yii::createObject(['class' => RbacManager::class, 'cache' => null, 'sections' => $m->configSections()]);
        $this->assertSame('Changed behind', $nocache->sections()['reports']['title']);
        Yii::$app->db->createCommand()->update('rbac_section', ['title' => 'Again'], ['section' => 'reports'])->execute();
        $this->assertSame('Changed behind', $nocache->sections()['reports']['title'], 'memoized for the request');
    }

    public function testScannerAndUnassigned()
    {
        $m = RbacManager::current();
        $routes = array_column($m->scannedRoutes(), 'route');
        foreach (['catalog/index', 'catalog/publish', 'catalog/report', 'orders/secret', 'sections/index', 'sections/reset-all', 'role/update', 'staff/two-factor'] as $r) {
            $this->assertContains($r, $routes);
        }
        $un = $m->unassignedRoutes();
        $this->assertContains('catalog/publish', $un);
        $this->assertContains('catalog/report', $un);
        $this->assertNotContains('orders/index', $un);
        $this->assertNotContains('sections/index', $un, 'mapped as superadmin only');
        $this->assertNotContains('sections/reset-all', $un, 'all actions of a superadmin-only controller are mapped');
        $this->assertSame(['!', 'view'], $m->resolve('staff', 'something-new'));
    }

    public function testSectionsPageSuperadminOnlyAndReminder()
    {
        $this->createRole('reader', ['orders' => ['view']]);
        $reader = $this->createUser('reader@example.com', ['reader']);
        $this->login($reader);
        $this->assertTrue($this->denied('sections/index'));
        $this->assertSame(0, UnassignedReminder::count());
        $this->assertSame('', UnassignedReminder::widget());
        Yii::$app->user->logout();

        $boss = $this->createUser('boss@example.com', ['superadmin']);
        $this->login($boss);
        Yii::$app->layout = false;
        $html = $this->runRoute('sections/index');
        $this->assertStringContainsString('rbac-sections-table', $html);
        $this->assertStringContainsString('catalog/publish', $html);
        $this->assertGreaterThan(0, UnassignedReminder::count());
        $this->assertStringContainsString('rbac-unassigned-reminder', UnassignedReminder::widget());
        $html = $this->runRoute('sections/index', 'GET');
        $this->assertStringContainsString('table-warning', $html);

        RbacManager::current()->unassignedReminder = false;
        $this->assertSame(0, UnassignedReminder::count());
    }

    public function testPageActionsAreLoggedWithBeforeAfter()
    {
        $boss = $this->createUser('boss@example.com', ['superadmin']);
        $this->login($boss);
        $this->runRoute('sections/create', 'POST', ['SectionForm' => ['key' => 'reports', 'title' => 'Reports', 'levels' => ['view', 'edit'], 'pd' => 0, 'sort' => '']]);
        $this->assertTrue(RbacManager::current()->hasSection('reports'));
        $this->runRoute('sections/bind', 'POST', ['RouteForm' => ['route' => 'catalog/publish', 'section' => 'reports', 'level' => 'edit']]);
        $this->assertSame(['reports', 'edit'], RbacManager::current()->resolve('catalog', 'publish'));
        $this->runRoute('sections/update', 'POST', ['SectionForm' => ['title' => 'Orders 2', 'levels' => ['view', 'edit', 'delete', 'export'], 'pd' => 1, 'sort' => '10']], ['id' => 'orders']);
        $this->assertSame('Orders 2', RbacManager::current()->sections()['orders']['title']);
        $this->runRoute('sections/unbind', 'POST', ['route' => 'catalog/publish']);
        $this->assertNull(RbacManager::current()->resolve('catalog', 'publish'));

        $tables = AuditChange::find()->select('table_name')->column();
        $this->assertContains('rbac_section', $tables);
        $this->assertContains('rbac_route', $tables);
        $renamed = false;
        foreach (AuditChange::find()->where(['table_name' => 'rbac_section'])->all() as $c) {
            $renamed = $renamed || (strpos((string)$c->changes, 'Orders 2') !== false && strpos((string)$c->changes, 'title') !== false);
        }
        $this->assertTrue($renamed, 'the new title is in the log');
        $this->assertGreaterThan(0, (int)AuditEvent::find()->where(['kind' => 'change', 'section' => 'staff'])->count(), 'page actions — section «Staff and roles»');
        $del = AuditChange::find()->where(['table_name' => 'rbac_route', 'action' => 'delete'])->one();
        $this->assertNotNull($del, 'return as in the config is logged with the old value');
    }

    public function testCanRouteWithModulePathFallsBackToControllerId()
    {
        $m = RbacManager::current();
        $this->createRole('reader', ['orders' => ['view']]);
        $u = $this->createUser('reader@example.com', ['reader']);
        $this->assertTrue($m->canRoute(['/orders/index'], $u->id));
        $this->assertTrue($m->canRoute(['/shop/orders/index'], $u->id), 'module controller keyed by its id (1.0)');
        $this->assertFalse($m->canRoute(['/orders/update'], $u->id));
    }
}
