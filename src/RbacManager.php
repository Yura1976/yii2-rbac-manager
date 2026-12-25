<?php

namespace yura1976\rbac;

use Yii;
use yii\base\BootstrapInterface;
use yii\base\Component;
use yii\base\InvalidConfigException;
use yura1976\rbac\components\AuthManager;
use yura1976\rbac\components\TwoFactorConfig;
use yura1976\rbac\reset\DbResetCodeProvider;
use yura1976\rbac\reset\MailNotifier;
use yura1976\rbac\reset\NotifierInterface;
use yura1976\rbac\reset\ResetCodeProviderInterface;

/**
 * Section-based access for a Yii2 advanced admin panel: a staff role is a set of permissions "section × level".
 *
 * Levels: view, edit (create and update), delete, export. A permission in RBAC is `<prefix>:<section>:<level>`
 * (`sec:orders:edit` by default); edit, delete and export never come without view — {@see models\RoleForm} adds it.
 * Entering the admin panel requires the permission {@see $staffPermission} (`backend`), which every staff role has.
 *
 * {@see $routes} maps controller → section and levels of actions. Standard actions ({@see $crud}) are mapped by default,
 * the others explicitly. An action that is not in the map is denied to everybody except the superadmin: a new action
 * without mapping does not end up open.
 *
 * The superadmin (role {@see $superadminRole}) passes any check ({@see AuthManager}), is not configured in the matrix
 * and is the only one who manages staff and roles.
 *
 * Register as application component `rbac` (in common config, so that backend, console and frontend share it).
 */
class RbacManager extends Component implements BootstrapInterface
{
    const VIEW = 'view';
    const EDIT = 'edit';
    const DELETE = 'delete';
    const EXPORT = 'export';

    /** @var string id of the application component, used by {@see current()} */
    public static $componentId = 'rbac';

    /**
     * @var array sections in the order of the matrix: key => ['title' => ..., 'levels' => ['view', 'edit', ...], 'pd' => bool].
     * `pd` — the section holds personal data: its views are written to the action log.
     */
    public $sections = [];
    /**
     * @var array controller id => [section, actions]. Section `*` ({@see $anyStaff}) — any staff member, `!`
     * ({@see $superOnly}) — superadmin only. An action is a level, or [section, level] when it belongs to another section,
     * or a token of {@see $levelResolvers}.
     */
    public $routes = [];
    /** @var array standard actions mapped by default: action => level */
    public $crud = ['index' => 'view', 'view' => 'view', 'create' => 'edit', 'update' => 'edit', 'delete' => 'delete'];
    /** @var string[] routes without login (the filter does not check them) */
    public $publicRoutes = ['site/login', 'site/error', 'site/logout'];
    /** @var string[] GET routes of personal data sections that are not written to the log (hints and statuses without personal data) */
    public $pdNoLog = [];
    /** @var string[] module ids with their own access (debug panel, gii) — the filter skips them */
    public $skipModules = ['debug', 'gii'];
    /** @var array level token => fn(array $params): string — the level depends on request params (e.g. file manager commands) */
    public $levelResolvers = [];
    /** @var string|null regex for names of request params: when one matches, a "view" action becomes "export" (grid export by POST to the same page) */
    public $exportParamPattern;
    /** @var array|null level => label; null — the built-in translated labels */
    public $levels;

    /** @var string prefix of section permissions */
    public $permissionPrefix = 'sec';
    /** @var string permission "enter the admin panel", child of every staff role */
    public $staffPermission = 'backend';
    /** @var string role that passes every check */
    public $superadminRole = 'superadmin';
    /** @var string system role with all sections (can be edited, cannot be deleted) */
    public $adminRole = 'admin';
    /** @var string[]|null roles that cannot be deleted; null — admin and superadmin */
    public $systemRoles;
    /** @var string name prefix of roles created in the matrix */
    public $rolePrefix = 'role_';
    /** @var string section code "any staff member" in {@see $routes} */
    public $anyStaff = '*';
    /** @var string section code "superadmin only" in {@see $routes} */
    public $superOnly = '!';
    /** @var string section code of staff management in the action log */
    public $staffSection = 'staff';

    /** @var string ActiveRecord class of users */
    public $userClass = 'common\models\User';
    /** @var string user table (auth key checks, 2FA reset) */
    public $userTable = '{{%user}}';
    public $emailAttribute = 'email';
    /** @var string|null attribute for the display name (null — none) */
    public $nameAttribute = 'username';
    /** @var string|null status attribute (null — no statuses) */
    public $statusAttribute = 'status';
    /** @var mixed value of the status attribute for active users */
    public $activeStatus = 10;
    public $authKeyAttribute = 'auth_key';
    /** @var array extra attributes/properties for users created in "Staff" */
    public $newUserConfig = [];
    /**
     * @var callable|null fn($user, string $password, string $context): void — set a new password on the user model
     * (without saving). $context: `staff` (by superadmin), `self` (own password), `reset` (by e-mail code), `create`.
     * Default: `setPassword()` and a new auth key (other sessions end, see {@see components\SessionGuard}).
     */
    public $passwordSetter;
    /** @var int minimal length of staff passwords */
    public $passwordMinLength = 10;

    /** @var string|null view path for the staff and role screens (`<viewPath>/staff/*.php`, `<viewPath>/role/*.php`); null — package views */
    public $viewPath;
    /** @var array controllers added to a web application by {@see bootstrap()}: id => class */
    public $controllerMap = [
        'staff' => controllers\StaffController::class,
        'role' => controllers\RoleController::class,
    ];
    /** @var array controllers added to a console application by {@see bootstrap()}: id => class */
    public $consoleControllerMap = [
        'staff' => console\StaffController::class,
    ];

    /** @var array|TwoFactorConfig 2FA settings ({@see TwoFactorConfig}) */
    public $twoFactor = [];
    /** @var array|string|ResetCodeProviderInterface password reset codes: storage and delivery */
    public $resetCodes = ['class' => DbResetCodeProvider::class];
    /** @var array|string|NotifierInterface notifications (password changed, reset alert for superadmins) */
    public $notifier = ['class' => MailNotifier::class];

    public function init()
    {
        parent::init();
        // views of the package are referenced as @yura1976/rbac/... (also without the yii2-composer plugin)
        if (Yii::getAlias('@yura1976/rbac', false) === false) {
            Yii::setAlias('@yura1976/rbac', __DIR__);
        }
    }

    public function bootstrap($app)
    {
        self::registerTranslations();
        $map = $app instanceof \yii\console\Application ? $this->consoleControllerMap : $this->controllerMap;
        foreach ($map as $id => $class) {
            if (!isset($app->controllerMap[$id])) {
                $app->controllerMap[$id] = $class;
            }
        }
    }

    public static function registerTranslations(): void
    {
        if (Yii::$app !== null && !isset(Yii::$app->i18n->translations['yura1976/rbac'])) {
            Yii::$app->i18n->translations['yura1976/rbac'] = [
                'class' => \yii\i18n\PhpMessageSource::class,
                'sourceLanguage' => 'en-US',
                'basePath' => __DIR__ . '/messages',
                'fileMap' => ['yura1976/rbac' => 'rbac.php'],
            ];
        }
    }

    /** translation in the package category */
    public static function t(string $message, array $params = []): string
    {
        self::registerTranslations();
        return Yii::t('yura1976/rbac', $message, $params);
    }

    /** the configured component */
    public static function current(): self
    {
        $id = static::$componentId;
        if (Yii::$app === null || !Yii::$app->has($id)) {
            throw new InvalidConfigException('Component "' . $id . '" (' . self::class . ') is not configured.');
        }
        $m = Yii::$app->get($id);
        if (!$m instanceof self) {
            throw new InvalidConfigException('Component "' . $id . '" must be an instance of ' . self::class . '.');
        }
        return $m;
    }

    /** the component or null when it is not configured */
    public static function find(): ?self
    {
        $id = static::$componentId;
        $m = Yii::$app !== null && Yii::$app->has($id) ? Yii::$app->get($id) : null;
        return $m instanceof self ? $m : null;
    }

    // ---- sections and permissions

    public function levelLabels(): array
    {
        return $this->levels ?? [
            self::VIEW => self::t('View'),
            self::EDIT => self::t('Edit'),
            self::DELETE => self::t('Delete'),
            self::EXPORT => self::t('Export'),
        ];
    }

    public function permission(string $section, string $level): string
    {
        return $this->permissionPrefix . ':' . $section . ':' . $level;
    }

    /** parse a section permission: [section, level] or null */
    public function parsePermission(string $name): ?array
    {
        return preg_match('/^' . preg_quote($this->permissionPrefix, '/') . ':([a-z0-9_-]+):([a-z]+)$/', $name, $m) ? [$m[1], $m[2]] : null;
    }

    public function isSectionPermission(string $name): bool
    {
        return strpos($name, $this->permissionPrefix . ':') === 0;
    }

    /** all section permissions: name => description */
    public function permissions(): array
    {
        $labels = $this->levelLabels();
        $out = [];
        foreach ($this->sections as $key => $s) {
            foreach ($s['levels'] as $level) {
                $out[$this->permission($key, $level)] = $s['title'] . ' — ' . mb_strtolower($labels[$level] ?? $level);
            }
        }
        return $out;
    }

    /** section title; also for the special codes and the staff section of the log */
    public function sectionTitle(?string $section): string
    {
        if ($section === null || $section === '') {
            return '';
        }
        if (isset($this->sections[$section]['title'])) {
            return $this->sections[$section]['title'];
        }
        if ($section === $this->superOnly || $section === $this->staffSection) {
            return self::t('Staff and roles');
        }
        return $section === $this->anyStaff ? self::t('General') : $section;
    }

    /** sections for the filter of the action log: code => title */
    public function auditSections(): array
    {
        $out = [$this->staffSection => self::t('Staff and roles')];
        foreach ($this->sections as $k => $s) {
            $out[$k] = $s['title'];
        }
        return $out;
    }

    public function isPd(?string $section): bool
    {
        return $section !== null && !empty($this->sections[$section]['pd']);
    }

    public function hasController(string $id): bool
    {
        return isset($this->routes[$id]);
    }

    public function isPublicRoute(string $route): bool
    {
        return in_array($route, $this->publicRoutes, true);
    }

    /**
     * Section and level of an action: [section, level] or null — the action is not mapped.
     * @param array $params request params (for {@see $levelResolvers} and {@see $exportParamPattern})
     */
    public function resolve(string $controllerId, string $actionId, array $params = []): ?array
    {
        $map = $this->routes[$controllerId] ?? null;
        if ($map === null) {
            return null;
        }
        [$section, $actions] = $map;
        $level = $actions[$actionId] ?? ($this->crud[$actionId] ?? null);
        if ($level === null) {
            return null;
        }
        if (is_array($level)) {
            return $level;
        }
        if ($level === self::VIEW && $this->exportParamPattern !== null && preg_grep($this->exportParamPattern, array_map('strval', array_keys($params)))) {
            $level = self::EXPORT;
        }
        if (isset($this->levelResolvers[$level])) {
            $level = (string)call_user_func($this->levelResolvers[$level], $params);
        }
        return [$section, $level];
    }

    /**
     * May the user perform the action of a section.
     * @param int|string|null $userId null — current user
     */
    public function allowed(?array $resolved, $userId = null): bool
    {
        if ($resolved === null) {
            return $this->isSuperadmin($userId);
        }
        [$section, $level] = $resolved;
        if ($section === $this->anyStaff) {
            return $this->isStaff($userId);
        }
        if ($section === $this->superOnly) {
            return $this->isSuperadmin($userId);
        }
        return $this->check($this->permission($section, $level), $userId);
    }

    /** may the user open the route ['controller/action', ...] — for menus and buttons */
    public function canRoute($route, $userId = null): bool
    {
        $r = is_array($route) ? (string)reset($route) : (string)$route;
        $r = trim($r, '/');
        if ($r === '' || $r === '#') {
            return true;
        }
        $parts = explode('/', $r);
        if (count($parts) === 1) {
            $parts = [Yii::$app->controller->id ?? '', $parts[0]];
        }
        $params = is_array($route) ? array_slice($route, 1, null, true) : [];
        return $this->allowed($this->resolve($parts[count($parts) - 2], $parts[count($parts) - 1], $params), $userId);
    }

    /** section permission: can('orders', 'view') */
    public function can(string $section, string $level = self::VIEW, $userId = null): bool
    {
        return $this->check($this->permission($section, $level), $userId);
    }

    public function isStaff($userId = null): bool
    {
        return $this->check($this->staffPermission, $userId);
    }

    public function isSuperadmin($userId = null): bool
    {
        $userId = $userId ?? $this->currentId();
        if ($userId === null) {
            return false;
        }
        $auth = Yii::$app->authManager;
        return $auth instanceof AuthManager
            ? isset($auth->userAssignments($userId)[$this->superadminRole])
            : $auth->getAssignment($this->superadminRole, $userId) !== null;
    }

    /** roles of a user (cached per request with {@see AuthManager}) */
    public function assignments($userId): array
    {
        $auth = Yii::$app->authManager;
        return $auth instanceof AuthManager ? $auth->userAssignments($userId) : $auth->getAssignments($userId);
    }

    private function check(string $permission, $userId): bool
    {
        $userId = $userId ?? $this->currentId();
        return $userId !== null && Yii::$app->authManager->checkAccess($userId, $permission);
    }

    private function currentId()
    {
        $user = Yii::$app->has('user') ? Yii::$app->user : null;
        return ($user === null || !$user instanceof \yii\web\User || $user->isGuest) ? null : $user->id;
    }

    public function getSystemRoles(): array
    {
        return $this->systemRoles ?? [$this->adminRole, $this->superadminRole];
    }

    // ---- users

    /** find a user by id */
    public function findUser($id)
    {
        $class = $this->userClass;
        return $class::findOne((int)$id);
    }

    /** find a user by e-mail or by id (digits) */
    public function findUserByLogin($who)
    {
        $class = $this->userClass;
        return ctype_digit((string)$who) ? $class::findOne((int)$who) : $class::find()->where([$this->emailAttribute => (string)$who])->one();
    }

    /** identity for logging in (the identity class of the `user` component, which may differ from {@see $userClass}) */
    public function findIdentity($id)
    {
        $class = Yii::$app->user->identityClass;
        return $class::findIdentity($id);
    }

    /** a new (unsaved) user for "Staff" */
    public function createUser()
    {
        $user = Yii::createObject(['class' => $this->userClass] + $this->newUserConfig);
        if ($this->statusAttribute !== null) {
            $user->{$this->statusAttribute} = $this->activeStatus;
        }
        return $user;
    }

    public function isActive($user): bool
    {
        return $this->statusAttribute === null || (string)$user->{$this->statusAttribute} === (string)$this->activeStatus;
    }

    /** set a new password on the user (without saving) */
    public function setPassword($user, string $password, string $context): void
    {
        if ($this->passwordSetter !== null) {
            call_user_func($this->passwordSetter, $user, $password, $context);
            return;
        }
        $user->setPassword($password);
        if ($this->authKeyAttribute !== null && $user->hasAttribute($this->authKeyAttribute)) {
            $user->{$this->authKeyAttribute} = Yii::$app->security->generateRandomString();
        }
    }

    /** e-mail of a user by id */
    public function emailOf($userId): ?string
    {
        $email = (new \yii\db\Query())->select($this->emailAttribute)->from($this->userTable)->where(['id' => (int)$userId])->scalar();
        return $email === false || $email === null ? null : (string)$email;
    }

    /** ids of superadmins */
    public function superadminIds(): array
    {
        return array_map('intval', Yii::$app->authManager->getUserIdsByRole($this->superadminRole));
    }

    // ---- services

    private $_twoFactor;
    private $_resetCodes;
    private $_notifier;

    public function getTwoFactorConfig(): TwoFactorConfig
    {
        if ($this->_twoFactor === null) {
            $this->_twoFactor = $this->twoFactor instanceof TwoFactorConfig ? $this->twoFactor
                : Yii::createObject(['class' => TwoFactorConfig::class] + (array)$this->twoFactor);
        }
        return $this->_twoFactor;
    }

    public function getResetCodes(): ResetCodeProviderInterface
    {
        if ($this->_resetCodes === null) {
            $this->_resetCodes = \yii\di\Instance::ensure($this->resetCodes, ResetCodeProviderInterface::class);
        }
        return $this->_resetCodes;
    }

    public function getNotifier(): NotifierInterface
    {
        if ($this->_notifier === null) {
            $this->_notifier = \yii\di\Instance::ensure($this->notifier, NotifierInterface::class);
        }
        return $this->_notifier;
    }

    /** write an event to the action log, if it is configured */
    public function audit(string $kind, ?string $note = null, $userId = null): void
    {
        $audit = \yura1976\audit\Audit::instance();
        if ($audit !== null) {
            try {
                $audit->log($kind, $note, $userId !== null ? (int)$userId : null);
            } catch (\Throwable $e) {
                Yii::error('audit: ' . $e->getMessage(), __METHOD__);
            }
        }
    }
}
