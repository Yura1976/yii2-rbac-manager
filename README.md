# yii2-rbac-manager

Section-based access control for Yii2 **advanced** admin panels, built on the standard `yii\rbac\DbManager`.

* a staff role is a set of permissions **"section × level"** (view, edit, delete, export) — sections, levels and the
  map "controller/action → section and level" live in the config;
* an action that is not mapped is denied to everybody except the **superadmin**, so a new action never ends up open;
* the superadmin passes every check, is not configured in the matrix and is the only one who manages staff and roles;
* access filter for the backend (`beforeAction`) with logging to [yura1976/yii2-audit](https://github.com/Yura1976/yii2-audit):
  changes, exports, views of personal data sections, denied access;
* screens: **Staff** (accounts, roles, 2FA status, disable access), **Roles and permissions** (matrix),
  **My password**, **Two-factor login**;
* **password reset by e-mail code** for staff (own table + standard mailer, or your own provider and templates);
* **session guard**: a password change logs the account out on all other devices;
* **2FA (TOTP)** for chosen roles: QR code drawn in the browser, backup codes, "trust this device for 30 days",
  lock after 5 wrong codes, reset by the superadmin or by console;
* console: `staff/superadmin`, `staff/reset-2fa`, `staff/list`;
* English and Russian messages; views use neutral Bootstrap markup and can be replaced.

PHP 8.1+, Yii 2.0.45+.

## Installation

```bash
composer require yura1976/yii2-rbac-manager
```

Migrations (RBAC tables of Yii first):

```bash
php yii migrate --migrationPath=@yii/rbac/migrations
php yii migrate --migrationNamespaces='yura1976\audit\migrations'
php yii migrate --migrationNamespaces='yura1976\rbac\migrations'
php yii staff/superadmin admin@example.com
```

`yura1976\rbac\migrations` creates the permission `backend`, section permissions, roles `admin` (all sections) and
`superadmin`, 2FA tables and the table of reset codes.

## Configuration

`common/config/main.php` — shared by backend, console and frontend:

```php
'components' => [
    'authManager' => ['class' => \yura1976\rbac\components\AuthManager::class],
    'rbac' => [
        'class' => \yura1976\rbac\RbacManager::class,
        'userClass' => \common\models\User::class,
        'sections' => [
            'orders' => ['title' => 'Orders', 'levels' => ['view', 'edit', 'delete', 'export'], 'pd' => true],
            'pages' => ['title' => 'Pages', 'levels' => ['view', 'edit', 'delete']],
            'audit' => ['title' => 'Action log', 'levels' => ['view']],
        ],
        'routes' => [
            // controller => [section, actions]; '*' — any staff member, '!' — superadmin only
            'site' => ['*', ['index' => 'view']],
            'staff' => ['!', ['password' => ['*', 'edit'], 'disable' => 'edit', 'two-factor' => ['*', 'edit'], 'reset-two-factor' => 'edit']],
            'role' => ['!', []],
            'audit' => ['audit', []],
            'order' => ['orders', ['export' => 'export', 'close' => 'edit']],   // index/view/create/update/delete are mapped by default
            'page' => ['pages', []],
        ],
        'publicRoutes' => ['site/login', 'site/error', 'site/logout',
            'site/request-password-reset', 'site/reset-password-code', 'site/resend-reset-code',
            'site/two-factor', 'site/two-factor-setup'],
        'twoFactor' => ['roles' => ['superadmin'], 'issuer' => 'My admin'],
    ],
],
```

`backend/config/main.php`:

```php
'bootstrap' => ['log', 'audit', 'rbac'],      // rbac adds the controllers staff and role
'as access' => \yura1976\rbac\filters\SectionAccess::class,
'controllerMap' => ['audit' => \yura1976\audit\controllers\AuditController::class],
'components' => [
    'audit' => ['class' => \yura1976\audit\Audit::class, 'skipTables' => [
        'auth_assignment', 'auth_item', 'auth_item_child', 'auth_rule',
        'staff_two_factor', 'staff_backup_code', 'staff_trusted_device', 'staff_reset_code',
    ]],
    'user' => [
        'identityClass' => \common\models\User::class,
        'on afterLogin' => [\yura1976\rbac\components\SessionGuard::class, 'onLogin'],
    ],
],
```

`console/config/main.php`: `'bootstrap' => ['log', 'audit', 'rbac']` (adds `staff/*` commands).

### Login page: 2FA and password reset

Add the actions to the backend `SiteController`:

```php
public function actions()
{
    return [
        'error' => ['class' => \yii\web\ErrorAction::class],
        'two-factor' => \yura1976\rbac\actions\TwoFactorAction::class,
        'two-factor-setup' => \yura1976\rbac\actions\TwoFactorSetupAction::class,
        'request-password-reset' => \yura1976\rbac\actions\RequestPasswordResetAction::class,
        'reset-password-code' => \yura1976\rbac\actions\ResetPasswordCodeAction::class,
        'resend-reset-code' => \yura1976\rbac\actions\ResendResetCodeAction::class,   // POST only
    ];
}
```

and start the second step in your login form after a valid password:

```php
use yura1976\rbac\components\TwoFactor;

[$step, $trusted] = TwoFactor::startLogin($user, $this->rememberMe);
if ($step !== null) {
    return $controller->redirect([$step === 'setup' ? 'site/two-factor-setup' : 'site/two-factor']);
}
Yii::$app->user->login($user, $this->rememberMe ? 3600 * 24 * 30 : 0);
```

Every action has `view` and `layout` properties, e.g. `['class' => TwoFactorAction::class, 'layout' => 'main-login', 'view' => 'two-factor']`.

### Checks in code

```php
$rbac = Yii::$app->rbac;
$rbac->can('orders', 'export');
$rbac->canRoute(['order/update', 'id' => 5]);   // menus and buttons
$rbac->isStaff();
$rbac->isSuperadmin();
```

### Your own e-mails and codes

* `resetCodes` — implement `yura1976\rbac\reset\ResetCodeProviderInterface` (generate, send, check codes);
* `notifier` — implement `yura1976\rbac\reset\NotifierInterface` ("password changed", reset alert for superadmins);
* `passwordSetter` — `function ($user, string $password, string $context)` when your user model sets passwords differently.

### Views

Set `viewPath` of the `rbac` component (`<viewPath>/staff/*.php`, `<viewPath>/role/*.php`) or use a theme;
login-page actions take `view`. The package views are in `src/views`.

### Main options of `RbacManager`

| Property | Default | Meaning |
|---|---|---|
| `sections`, `routes`, `crud` | | sections and the action map |
| `publicRoutes` | login, error, logout | routes without login |
| `pdNoLog` | `[]` | GET routes of personal data sections that are not logged |
| `levelResolvers` | `[]` | level token => `fn(array $params): string` |
| `exportParamPattern` | `null` | request params that turn "view" into "export" |
| `permissionPrefix`, `staffPermission` | `sec`, `backend` | permission names |
| `superadminRole`, `adminRole`, `systemRoles` | `superadmin`, `admin` | roles |
| `userClass`, `userTable`, `emailAttribute`, `nameAttribute`, `statusAttribute`, `activeStatus`, `authKeyAttribute` | | user model |
| `newUserConfig`, `passwordSetter`, `passwordMinLength` | `[]`, `null`, 10 | creating staff accounts |
| `twoFactor` | | `TwoFactorConfig`: `roles`, `key`, `keyInfo`, `backupSalt`, `cookie`, `issuer`, `maxFails`, `lockSeconds`, `trustDays`, `backupCodes`, tables |
| `controllerMap`, `consoleControllerMap` | staff, role / staff | controllers added by bootstrap |

2FA roles and the encryption key can also come from application params `twoFactorRoles` and `twoFactorKey`
(without a key — `cookieValidationKey` of the request; changing it makes stored secrets unreadable, reset 2FA then).

## Tests

```bash
composer install
vendor/bin/phpunit
```

## License

MIT, see [LICENSE](LICENSE). The bundled [qrcode-generator](https://github.com/kazuhikoarase/qrcode-generator) is MIT, © Kazuhiko Arase.
