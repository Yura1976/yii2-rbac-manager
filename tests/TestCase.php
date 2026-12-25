<?php

namespace yura1976\rbac\tests;

use Yii;
use yii\web\Application;
use yura1976\audit\Audit;
use yura1976\audit\migrations\M241225000000CreateAuditTables;
use yura1976\rbac\components\AuthManager;
use yura1976\rbac\migrations\M241225000100RbacSections;
use yura1976\rbac\migrations\M241225000200StaffTwoFactor;
use yura1976\rbac\migrations\M241225000300StaffResetCode;
use yura1976\rbac\migrations\M261225100000RbacSectionOverrides;
use yura1976\rbac\migrations\M261225110000RbacSecurity;
use yura1976\rbac\RbacManager;
use yura1976\rbac\tests\app\TestMailer;
use yura1976\rbac\tests\app\TestSession;
use yura1976\rbac\tests\app\User;

abstract class TestCase extends \PHPUnit\Framework\TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $_SESSION = [];
        $_COOKIE = [];
        $this->mockApplication();
    }

    protected function tearDown(): void
    {
        Yii::$app = null;
        parent::tearDown();
    }

    protected function mockApplication(): void
    {
        new Application([
            'id' => 'rbac-test',
            'basePath' => __DIR__,
            'vendorPath' => dirname(__DIR__) . '/vendor',
            'language' => 'en-US',
            'bootstrap' => ['audit', 'rbac'],
            'controllerMap' => ['orders' => app\OrdersController::class, 'catalog' => app\CatalogController::class],
            'as access' => \yura1976\rbac\filters\SectionAccess::class,
            'components' => [
                'db' => ['class' => \yii\db\Connection::class, 'dsn' => 'sqlite::memory:'],
                'request' => ['cookieValidationKey' => 'test-key', 'scriptFile' => __FILE__, 'scriptUrl' => '/index.php', 'enableCsrfValidation' => false],
                'session' => ['class' => TestSession::class],
                'user' => ['identityClass' => User::class, 'enableAutoLogin' => false,
                    'on afterLogin' => [\yura1976\rbac\components\SessionGuard::class, 'onLogin']],
                'authManager' => ['class' => AuthManager::class],
                'mailer' => ['class' => TestMailer::class, 'useFileTransport' => false],
                'cache' => ['class' => \yii\caching\ArrayCache::class],
                'assetManager' => ['bundles' => false],
                'audit' => ['class' => Audit::class, 'skipTables' => ['auth_assignment', 'auth_item', 'auth_item_child', 'auth_rule', 'staff_two_factor', 'staff_backup_code', 'staff_trusted_device', 'staff_reset_code']],
                'rbac' => [
                    'class' => RbacManager::class,
                    'userClass' => User::class,
                    'sections' => [
                        'orders' => ['title' => 'Orders', 'levels' => ['view', 'edit', 'delete', 'export'], 'pd' => true],
                        'pages' => ['title' => 'Pages', 'levels' => ['view', 'edit']],
                    ],
                    'routes' => [
                        'site' => ['*', ['index' => 'view']],
                        'staff' => ['!', ['password' => ['*', 'edit'], 'disable' => 'edit', 'two-factor' => ['*', 'edit'], 'reset-two-factor' => 'edit']],
                        'role' => ['!', []],
                        'sections' => ['!', []],
                        'orders' => ['orders', ['secret' => ['pages', 'edit']]],
                    ],
                    'exportParamPattern' => '/^exportFull_/',
                    // superadmins of the tests have no 2FA; SecurityTest switches it on
                    'enforceTwoFactor' => false,
                ],
            ],
        ]);
        $db = Yii::$app->db;
        $db->createCommand()->createTable('user', [
            'id' => 'pk', 'email' => 'string', 'username' => 'string', 'status' => 'integer', 'auth_key' => 'string', 'password_hash' => 'string',
        ])->execute();
        ob_start();
        require_once Yii::getAlias('@yii/rbac/migrations/m140506_102106_rbac_init.php');
        $ok = (new \m140506_102106_rbac_init(['db' => $db, 'compact' => true]))->up();
        foreach ([M241225000000CreateAuditTables::class, M241225000100RbacSections::class, M241225000200StaffTwoFactor::class, M241225000300StaffResetCode::class, M261225100000RbacSectionOverrides::class, M261225110000RbacSecurity::class] as $class) {
            $ok = $ok !== false && (new $class(['db' => $db, 'compact' => true]))->up() !== false;
        }
        $out = ob_get_clean();
        if ($ok === false) {
            throw new \RuntimeException('migration failed: ' . $out);
        }
        $db->getSchema()->refresh();
        $db->createCommand('DELETE FROM audit_change')->execute();
        $db->createCommand('DELETE FROM audit_event')->execute();
        Audit::current()->reset();
        // the log tables appeared after the first commands of the setup: let the component check them again
        $ready = new \ReflectionProperty(Audit::class, 'ready');
        $ready->setAccessible(true);
        $ready->setValue(Audit::current(), null);
    }

    protected function createUser(string $email, array $roles = [], string $password = 'secret-password'): User
    {
        $u = new User(['email' => $email, 'username' => $email, 'status' => 10, 'auth_key' => Yii::$app->security->generateRandomString()]);
        $u->setPassword($password);
        $u->save(false);
        $auth = Yii::$app->authManager;
        foreach ($roles as $role) {
            $auth->assign($auth->getRole($role), $u->id);
        }
        return $u;
    }

    /** a role with section permissions [section => [levels]] */
    protected function createRole(string $name, array $matrix): void
    {
        $auth = Yii::$app->authManager;
        $m = RbacManager::current();
        $role = $auth->createRole($name);
        $role->description = ucfirst($name);
        $auth->add($role);
        $auth->addChild($role, $auth->getPermission($m->staffPermission));
        foreach ($matrix as $section => $levels) {
            foreach ($levels as $level) {
                $auth->addChild($role, $auth->getPermission($m->permission($section, $level)));
            }
        }
    }

    protected function login(User $user): void
    {
        Yii::$app->user->login($user);
    }

    protected function runRoute(string $route, string $method = 'GET', array $post = [], array $params = [])
    {
        $_SERVER['REQUEST_METHOD'] = $method;
        $_SERVER['REQUEST_URI'] = '/' . $route;
        Yii::$app->request->setBodyParams($post);
        Audit::current()->reset();   // a new request — a new log record
        Yii::$app->request->setQueryParams($params);
        return Yii::$app->runAction($route, $params);
    }
}
