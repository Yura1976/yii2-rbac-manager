# yii2-rbac-manager

> Author: [Yuriy Demchishin](https://demchishin.ru) — website development to order.

Section-based access control for Yii2 **advanced** admin panels, built on the standard `yii\rbac\DbManager`.

* a staff role is a set of permissions **"section × level"** (view, edit, delete, export) — sections, levels and the
  map "controller/action → section and level" live in the config;
* an action that is not mapped is denied to everybody except the **superadmin**, so a new action never ends up open;
* the superadmin passes every check, is not configured in the matrix and is the only one who manages staff and roles;
* **Sections and access** page (1.1): the config stays the base, the superadmin renames sections, changes levels,
  creates new sections and binds routes on top of it in the database; controllers are scanned, not mapped actions
  are listed and reminded about; every change is logged "before → after"; "Return as in the config";
* access filter for the backend (`beforeAction`) with logging to [yura1976/yii2-audit](https://github.com/Yura1976/yii2-audit):
  changes, exports, views of personal data sections, denied access;
* screens: **Staff** (accounts, roles, 2FA status, disable access), **Roles and permissions** (matrix),
  **My password**, **Two-factor login**;
* **password reset by e-mail code** for staff (own table + standard mailer, or your own provider and templates);
* **session guard**: a password change logs the account out on all other devices;
* **2FA (TOTP)** for chosen roles: QR code drawn in the browser, backup codes, "trust this device for 30 days",
  lock after 5 wrong codes, reset by the superadmin or by console;
* **Security** page (1.1): which roles must use 2FA — changed only with the superadmin's current code, logged and
  mailed to all superadmins; **voluntary 2FA** for any staff member;
* console: `staff/superadmin`, `staff/reset-2fa`, `staff/list`, `staff/password` (1.1, emergency password change);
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
`superadmin`, 2FA tables, the table of reset codes and (1.1) the tables `rbac_section` and `rbac_route` of the page
«Sections and access». Without the last two tables the package works from the config only.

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
'bootstrap' => ['log', 'audit', 'rbac'],      // rbac adds the controllers staff, role and sections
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

### Sections and access (1.1)

The page `sections/index` (controller `yura1976\rbac\controllers\SectionController`, superadmin only; map it as
`'sections' => ['!', []]`) edits the map on top of the config:

* **sections**: a config section can be renamed, its levels, personal data flag and order changed — only the
  differences are stored (`rbac_section`, source `config`); new sections exist only in the database (source `db`) and
  only they can be deleted. Permissions `sec:<section>:<level>` are created, renamed and deleted together with the
  sections (same names as before — roles keep working). Deleting a section or a level removes its permissions from
  roles (the page shows how many roles are affected); a level that actions use cannot be removed; `view` is always on;
* **routes**: `controller/action` → section and level, or superadmin only; `controller/*` binds a whole controller —
  `index`/`view` → view, `create`/`update` → edit, `delete` → delete, the other actions keep their config levels.
  Public routes come only from the config; `lockedRoutes` (login, logout, error, `staff/*`, `role/*`, `sections/*`,
  `audit/*` by default) cannot be rebound;
* **scanning**: controllers of `controllerNamespace` (and one level of subdirectories), `controllerMap` and modules
  (`scanModules`, except `skipModules`), inline actions and `actions()`. The table shows the current section, level
  and source: config / CRUD-auto / database / not mapped. Not mapped actions are superadmin only;
* **reminder**: `yura1976\rbac\widgets\UnassignedReminder::widget()` (e.g. on the admin home page) and
  `UnassignedReminder::count()` for a menu label; switch off with `unassignedReminder => false`;
* **"Return as in the config"** for a section, a route and for everything;
* **log**: the tables `rbac_section` and `rbac_route` are written by yura1976/yii2-audit "before → after" (do not put
  them into `skipTables`; add `'yura1976\rbac\models' => '@yura1976/rbac/models'` to `modelNamespaces` of the audit
  component for column labels); removed permissions are written as one record;
* **cache**: the map is read once per request from the `cache` component (`cache`, `cacheKey` + DSN, `cacheDuration`)
  and reset on every change; without a cache — one read of the two tables per request.

In code use `sections()` (config + database) instead of the `sections` property (config only); `explain()` tells where
the mapping of an action comes from. Module controllers are resolved by their unique id (`module/controller`), the
config key may still be the controller id.

### Security: roles with required 2FA, voluntary 2FA (1.1)

Page `sections/security` (same controller, superadmin only; table `rbac_setting`, column `staff_two_factor.voluntary` —
migration `M261225110000RbacSecurity`):

* ticks of the staff roles (and the superadmin) that must use 2FA. Until changed here — `twoFactor.roles` /
  params `twoFactorRoles` of the config. Every change, and «Return as in the config», needs the **current code from the
  superadmin's app** (TOTP or a backup code); a superadmin without 2FA sets it up first. The change is written to the log
  ("before → after" with role titles, the code is hidden) and mailed to all superadmins
  (`reset\SecurityNotifierInterface::twoFactorRolesChanged()`; a notifier that does not implement it — `MailNotifier`);
* a ticked role: its staff set up 2FA at the next login; already logged in — at the next request they are sent to the
  own 2FA page (`enforceTwoFactor`, `twoFactorRoute`);
* unticked: the code is not asked any more, keys stay — ticking again needs no new setup. «Reset» in «Staff» is as before;
* voluntary 2FA: on the own page («2FA») any staff member may set it up (asked at login, «trust this device» works the
  same) and disable it with the current code when their roles do not require it. 2FA set up because of a role
  requirement can be switched to «ask at every login» there.

Without the migration the behaviour is as in 1.0 (config roles, every enabled 2FA is asked).

### Console: emergency password change (1.1)

`php yii staff/password <e-mail|id>` — for a staff member or a superadmin without e-mail. The new password is asked
twice **without echo** and never accepted as an argument; without a terminal (no TTY) the command stops with a hint.
Minimal length — `passwordMinLength`. The auth key changes (logged out everywhere), trusted 2FA devices are forgotten,
2FA itself stays. The log gets the change (password hash and auth key are hidden) and a `password_reset` record;
the superadmins get an e-mail (`SecurityNotifierInterface::passwordSetByConsole()`), the user — «password changed»
(context `console`).

### Views

Set `viewPath` of the `rbac` component (`<viewPath>/staff/*.php`, `<viewPath>/role/*.php`, `<viewPath>/sections/*.php`;
a directory that does not exist — the package views) or use a theme;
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
| `controllerMap`, `consoleControllerMap` | staff, role, sections / staff | controllers added by bootstrap |
| `dbOverrides`, `sectionTable`, `routeTable` | `true`, `{{%rbac_section}}`, `{{%rbac_route}}` | sections and bindings from the database (1.1) |
| `cache`, `cacheKey`, `cacheDuration` | `cache`, `yura1976/rbac/map`, 0 | cache of the map |
| `lockedRoutes` | login, logout, error, staff, role, sections, audit | routes that cannot be rebound |
| `scanModules`, `scanCacheDuration` | all, 3600 | scanning of routes |
| `unassignedReminder`, `sectionsRoute` | `true`, `sections/index` | reminder about not mapped actions |
| `settingTable`, `enforceTwoFactor`, `twoFactorRoute` | `{{%rbac_setting}}`, `true`, `staff/two-factor` | page «Security», 2FA for logged in staff |

2FA roles and the encryption key can also come from application params `twoFactorRoles` and `twoFactorKey`
(without a key — `cookieValidationKey` of the request; changing it makes stored secrets unreadable, reset 2FA then).

## Tests

```bash
composer install
vendor/bin/phpunit
```

## Author & website development

Created and maintained by **Yuriy Demchishin**, a web developer with 20+ years of experience.
The package was extracted from a production Yii2 website, where it manages staff roles, section permissions and two-factor login.

I build websites for businesses to order: corporate websites, landing pages, online stores, portals
and admin panels, **WordPress website development**, custom web applications in PHP (Yii2) and Python
(Django, FastAPI) with MySQL and PostgreSQL. Turnkey projects together with partner designers and
advertising specialists.

- Website: [demchishin.ru](https://demchishin.ru)
- Telegram: [@IWebproger](https://t.me/IWebproger)

## License

MIT, see [LICENSE](LICENSE). The bundled [qrcode-generator](https://github.com/kazuhikoarase/qrcode-generator) is MIT, © Kazuhiko Arase.
