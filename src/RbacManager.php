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
 * 1.1.0: the config is the base, the database is on top ({@see $dbOverrides}, page «Sections» — {@see controllers\SectionController}).
 * The superadmin renames config sections, changes their levels, personal data flag and order, creates new sections
 * and binds routes to sections; {@see sections()} and {@see resolve()} return the result. The map is read once
 * per request from the cache ({@see $cache}), the cache is reset on every change.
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

    /** @var bool read sections and route bindings edited in the admin panel from the database (tables of migration M261225100000) */
    public $dbOverrides = true;
    /** @var string table of sections edited in the admin panel */
    public $sectionTable = '{{%rbac_section}}';
    /** @var string table of route bindings edited in the admin panel */
    public $routeTable = '{{%rbac_route}}';
    /** @var string table of settings edited on the page «Security» (roles that must use 2FA) */
    public $settingTable = '{{%rbac_setting}}';
    /**
     * @var bool a logged in staff member whose roles require 2FA and who has not set it up is sent to {@see $twoFactorRoute}
     * at the next request (not only at the next login)
     */
    public $enforceTwoFactor = true;
    /** @var string own 2FA page (setup, backup codes, voluntary 2FA) */
    public $twoFactorRoute = 'staff/two-factor';
    /**
     * @var string|array|\yii\caching\CacheInterface|null cache of the map from the database (component id, config or object);
     * null or a missing component — no cache (the tables are read once per request)
     */
    public $cache = 'cache';
    /** @var string cache key prefix (the database DSN is added: several databases may share one cache server) */
    public $cacheKey = 'yura1976/rbac/map';
    /** @var int seconds the map is cached; 0 — until a change */
    public $cacheDuration = 0;
    /**
     * @var string[] routes that cannot be rebound in the admin panel: `controller/*` or `controller/action`.
     * {@see $publicRoutes} are always locked; public routes come only from the config.
     */
    public $lockedRoutes = ['site/login', 'site/logout', 'site/error', 'staff/*', 'role/*', 'sections/*', 'audit/*'];
    /** @var string[]|null modules whose controllers are scanned on the page «Sections»; null — all except {@see $skipModules} */
    public $scanModules;
    /** @var int seconds the list of scanned routes is cached (new controllers appear after this time or after a change) */
    public $scanCacheDuration = 3600;
    /** @var bool remind the superadmin about routes that are not mapped ({@see widgets\UnassignedReminder}) */
    public $unassignedReminder = true;
    /** @var string route of the page «Sections» (links of the reminder) */
    public $sectionsRoute = 'sections/index';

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
     * (without saving). $context: `staff` (by superadmin), `self` (own password), `reset` (by e-mail code), `create`, `console` (1.1, staff/password).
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
        'sections' => controllers\SectionController::class,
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
        foreach ($this->sections() as $key => $s) {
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
        $sections = $this->sections();
        if (isset($sections[$section]['title'])) {
            return $sections[$section]['title'];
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
        foreach ($this->sections() as $k => $s) {
            $out[$k] = $s['title'];
        }
        return $out;
    }

    public function isPd(?string $section): bool
    {
        return $section !== null && !empty($this->sections()[$section]['pd']);
    }

    public function hasController(string $id): bool
    {
        return isset($this->routes[$id]) || isset($this->overrides()['routes'][$id . '/*']);
    }

    public function isPublicRoute(string $route): bool
    {
        return in_array($route, $this->publicRoutes, true);
    }

    /**
     * Section and level of an action: [section, level] or null — the action is not mapped.
     * @param string $controllerId controller id; for a module controller — its unique id (`module/controller`), the config
     *   key may be the unique id or (as in 1.0) the controller id
     * @param array $params request params (for {@see $levelResolvers} and {@see $exportParamPattern})
     */
    public function resolve(string $controllerId, string $actionId, array $params = []): ?array
    {
        $e = $this->explain($controllerId, $actionId);
        if ($e === null) {
            return null;
        }
        $section = $e['section'];
        $level = $e['level'];
        if (!empty($e['fixed'])) {
            return [$section, $level];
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
     * Where the mapping of an action comes from: ['section' => ..., 'level' => ..., 'source' => ..., 'fixed' => bool] or null.
     * Source: `db` — binding of the route in the admin panel; `db-controller` — the controller is bound to a section
     * in the admin panel, the level is from the config; `db-crud` — the same, a standard action ({@see $crud});
     * `config` — explicit config entry; `crud` — standard action of a config controller.
     * `fixed` — the level is final ([section, level] of another section in the config), params do not change it.
     */
    public function explain(string $controllerId, string $actionId): ?array
    {
        $route = $controllerId . '/' . $actionId;
        $db = $this->isLockedRoute($route) ? [] : $this->overrides()['routes'];
        if (isset($db[$route])) {
            return ['section' => $db[$route][0], 'level' => $db[$route][1] ?? self::VIEW, 'source' => 'db', 'fixed' => false];
        }
        $cfg = $this->routes[$controllerId] ?? null;
        if ($cfg === null && ($p = strrpos($controllerId, '/')) !== false) {
            $cfg = $this->routes[substr($controllerId, $p + 1)] ?? null;   // 1.0: module controllers by their id
        }
        $actions = $cfg[1] ?? [];
        $level = $actions[$actionId] ?? null;
        if (is_array($level)) {
            return ['section' => $level[0], 'level' => $level[1], 'source' => 'config', 'fixed' => true];
        }
        $bound = $db[$controllerId . '/*'] ?? null;
        if ($bound !== null) {
            if ($level !== null) {
                return ['section' => $bound[0], 'level' => $level, 'source' => 'db-controller', 'fixed' => false];
            }
            if (isset($this->crud[$actionId])) {
                return ['section' => $bound[0], 'level' => $this->crud[$actionId], 'source' => 'db-crud', 'fixed' => false];
            }
            // a controller bound to «superadmin only» — every its action
            return $bound[0] === $this->superOnly ? ['section' => $this->superOnly, 'level' => self::VIEW, 'source' => 'db-controller', 'fixed' => false] : null;
        }
        if ($cfg === null) {
            return null;
        }
        if ($level !== null) {
            return ['section' => $cfg[0], 'level' => $level, 'source' => 'config', 'fixed' => false];
        }
        if (isset($this->crud[$actionId])) {
            return ['section' => $cfg[0], 'level' => $this->crud[$actionId], 'source' => 'crud', 'fixed' => false];
        }
        // 1.1: a controller of the config mapped to «superadmin only» covers all its actions (they are not «not mapped»)
        return $cfg[0] === $this->superOnly ? ['section' => $this->superOnly, 'level' => self::VIEW, 'source' => 'config', 'fixed' => false] : null;
    }

    /** the route cannot be rebound in the admin panel: public or {@see $lockedRoutes} */
    public function isLockedRoute(string $route): bool
    {
        $route = trim($route, '/');
        if ($this->isPublicRoute($route) || in_array($route, $this->lockedRoutes, true)) {
            return true;
        }
        $p = strrpos($route, '/');
        $controller = $p === false ? $route : substr($route, 0, $p);
        return in_array($controller . '/*', $this->lockedRoutes, true);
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
        $action = array_pop($parts);
        return $this->allowed($this->resolve(implode('/', $parts), $action, $params), $userId);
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
        return self::currentUserId();
    }

    /** id of the logged in user of a web application or null */
    public static function currentUserId(): ?int
    {
        if (Yii::$app === null || !Yii::$app->has('user')) {
            return null;
        }
        $user = Yii::$app->get('user');
        return (!$user instanceof \yii\web\User || $user->isGuest) ? null : (int)$user->id;
    }

    public function getSystemRoles(): array
    {
        return $this->systemRoles ?? [$this->adminRole, $this->superadminRole];
    }

    // ---- sections and bindings from the database (1.1.0)

    private $_overrides;
    private $_sections;

    /** sections from the config only (as they are written in {@see $sections}) */
    public function configSections(): array
    {
        return $this->sections;
    }

    /**
     * Sections in the order of the matrix: the config with the changes from the admin panel and the new sections.
     * key => ['title', 'levels', 'pd', 'sort', 'source' => config|db, 'overridden' => bool]
     */
    public function sections(): array
    {
        if ($this->_sections !== null) {
            return $this->_sections;
        }
        $rows = $this->overrides()['sections'];
        $out = [];
        $i = 0;
        foreach ($this->sections as $key => $s) {
            $s += ['levels' => [self::VIEW], 'pd' => false];
            $s['pd'] = (bool)$s['pd'];
            $s['sort'] = isset($s['sort']) ? (int)$s['sort'] : (++$i) * 10;
            $s['source'] = 'config';
            $s['overridden'] = false;
            $r = $rows[$key] ?? null;
            if ($r !== null && $r['source'] === 'config') {
                foreach (['title', 'levels', 'pd', 'sort'] as $f) {
                    if ($r[$f] !== null) {
                        $s['overridden'] = $s['overridden'] || $r[$f] !== $s[$f];
                        $s[$f] = $r[$f];
                    }
                }
            }
            $out[$key] = $s;
        }
        foreach ($rows as $key => $r) {
            if ($r['source'] === 'db' && !isset($out[$key])) {
                $out[$key] = ['title' => $r['title'] ?? $key, 'levels' => $r['levels'] ?: [self::VIEW], 'pd' => (bool)$r['pd'],
                    'sort' => $r['sort'] ?? 100000, 'source' => 'db', 'overridden' => false];
            }
        }
        uasort($out, function ($a, $b) {
            return $a['sort'] <=> $b['sort'];
        });
        return $this->_sections = $out;
    }

    /** a setting from the page «Security» or null — not changed there (the config works) */
    public function setting(string $name): ?string
    {
        return $this->overrides()['settings'][$name] ?? null;
    }

    /** roles that must use 2FA as set on the page «Security»; null — not set there (the config works) */
    public function twoFactorRolesSetting(): ?array
    {
        $v = $this->setting(models\RbacSetting::TWO_FACTOR_ROLES);
        if ($v === null) {
            return null;
        }
        $roles = json_decode($v, true);
        return is_array($roles) ? array_values(array_map('strval', $roles)) : null;
    }

    /**
     * Notify the superadmins: the roles that must use 2FA were changed. The notifier implements
     * {@see reset\SecurityNotifierInterface}, otherwise the default {@see reset\MailNotifier} sends it.
     * @param string[] $before role titles
     * @param string[] $after role titles
     */
    public function notifyTwoFactorRoles(array $before, array $after, $byUserId): void
    {
        $emails = $this->superadminEmails();
        if (!$emails) {
            return;
        }
        try {
            $this->getSecurityNotifier()->twoFactorRolesChanged($before, $after, (string)$this->emailOf($byUserId), $emails);
        } catch (\Throwable $e) {
            Yii::error('rbac: 2FA roles notification: ' . $e->getMessage(), __METHOD__);
        }
    }

    /** the notifier of the page «Security» and of the console password change (the default mailer, if the notifier does not implement it) */
    public function getSecurityNotifier(): reset\SecurityNotifierInterface
    {
        $n = $this->getNotifier();
        return $n instanceof reset\SecurityNotifierInterface ? $n : new reset\MailNotifier();
    }

    /** e-mails of all superadmins */
    public function superadminEmails(): array
    {
        $emails = [];
        foreach ($this->superadminIds() as $id) {
            if (($e = $this->emailOf($id)) !== null) {
                $emails[] = $e;
            }
        }
        return array_values(array_unique($emails));
    }

    /** a section exists (config or database) */
    public function hasSection(string $key): bool
    {
        return isset($this->sections()[$key]);
    }

    /**
     * Data from the database: ['sections' => [key => row], 'routes' => [route => [section, level]]].
     * One cached read per request; without the tables — empty.
     */
    public function overrides(): array
    {
        if ($this->_overrides === null) {
            $this->_overrides = $this->loadOverrides();
        }
        return $this->_overrides;
    }

    /** forget the map: after a change in the database (also resets the cache) */
    public function invalidate(): void
    {
        $this->_overrides = null;
        $this->_sections = null;
        $cache = $this->getCacheComponent();
        if ($cache !== null) {
            $cache->delete($this->mapCacheKey());
            $cache->delete($this->mapCacheKey('scan'));
        }
    }

    /** the cache of the map or null */
    public function getCacheComponent(): ?\yii\caching\CacheInterface
    {
        if ($this->cache === null) {
            return null;
        }
        if (is_string($this->cache)) {
            return Yii::$app !== null && Yii::$app->has($this->cache) ? Yii::$app->get($this->cache) : null;
        }
        if (!$this->cache instanceof \yii\caching\CacheInterface) {
            $this->cache = Yii::createObject($this->cache);
        }
        return $this->cache;
    }

    public function mapCacheKey(string $part = 'map'): array
    {
        $db = Yii::$app->db;
        return [$this->cacheKey, $part, $db->dsn, (string)$db->tablePrefix, $this->sectionTable, $this->routeTable];
    }

    private function loadOverrides(): array
    {
        $empty = ['sections' => [], 'routes' => [], 'settings' => []];
        if (!$this->dbOverrides || Yii::$app === null || !Yii::$app->has('db')) {
            return $empty;
        }
        $cache = $this->getCacheComponent();
        $key = $this->mapCacheKey();
        if ($cache !== null) {
            $v = $cache->get($key);
            if (is_array($v) && isset($v['sections'], $v['routes'], $v['settings'])) {
                return $v;
            }
        }
        $db = Yii::$app->db;
        try {
            // before the migration — the config only (and nothing is cached: the tables may appear any time)
            $hasSettings = $db->getTableSchema($this->settingTable) !== null;
            $hasSections = $db->getTableSchema($this->sectionTable) !== null && $db->getTableSchema($this->routeTable) !== null;
            if (!$hasSettings && !$hasSections) {
                return $empty;
            }
            $out = $empty;
            foreach ($hasSettings ? (new \yii\db\Query())->from($this->settingTable)->all($db) : [] as $r) {
                $out['settings'][(string)$r['name']] = $r['value'] === null ? null : (string)$r['value'];
            }
            if (!$hasSections) {
                return $out;   // not cached: the second migration may be applied any time
            }
            $order = array_keys($this->levelLabels());
            foreach ((new \yii\db\Query())->from($this->sectionTable)->orderBy(['id' => SORT_ASC])->all($db) as $r) {
                $levels = null;
                if ($r['levels'] !== null && $r['levels'] !== '') {
                    $levels = array_values(array_intersect($order, array_map('trim', explode(',', (string)$r['levels']))));
                }
                $out['sections'][(string)$r['section']] = [
                    'source' => (string)$r['source'],
                    'title' => $r['title'] !== null && $r['title'] !== '' ? (string)$r['title'] : null,
                    'levels' => $levels,
                    'pd' => $r['pd'] === null ? null : (bool)$r['pd'],
                    'sort' => $r['sort'] === null ? null : (int)$r['sort'],
                ];
            }
            foreach ((new \yii\db\Query())->from($this->routeTable)->orderBy(['id' => SORT_ASC])->all($db) as $r) {
                $out['routes'][(string)$r['route']] = [(string)$r['section'], $r['level'] !== null && $r['level'] !== '' ? (string)$r['level'] : null];
            }
        } catch (\Throwable $e) {
            Yii::warning('rbac: sections from the database are not read: ' . $e->getMessage(), __METHOD__);
            return $empty;
        }
        if ($cache !== null && $hasSettings) {   // both migrations applied — the map may be cached
            $cache->set($key, $out, $this->cacheDuration);
        }
        return $out;
    }

    // ---- routes of the admin panel (page «Sections»)

    /**
     * Routes of the web application found by {@see components\RouteScanner} (cached for {@see $scanCacheDuration}):
     * list of ['route', 'controller', 'action'].
     */
    public function scannedRoutes(?\yii\base\Module $app = null): array
    {
        $app = $app ?? Yii::$app;
        if (!$app instanceof \yii\web\Application) {
            return [];
        }
        $cache = $this->getCacheComponent();
        $key = $this->mapCacheKey('scan');
        if ($cache !== null && is_array($v = $cache->get($key))) {
            return $v;
        }
        $routes = (new components\RouteScanner(['skipModules' => $this->skipModules, 'modules' => $this->scanModules]))->scan($app);
        if ($cache !== null) {
            $cache->set($key, $routes, $this->scanCacheDuration);
        }
        return $routes;
    }

    /** scanned routes that are not mapped (superadmin only): list of routes */
    public function unassignedRoutes(): array
    {
        $out = [];
        foreach ($this->scannedRoutes() as $r) {
            if (!$this->isPublicRoute($r['route']) && $this->explain($r['controller'], $r['action']) === null) {
                $out[] = $r['route'];
            }
        }
        return $out;
    }

    /**
     * All known routes for the page «Sections»: scanned, explicit config entries and bindings from the database.
     * route => ['route', 'controller', 'action', 'scanned' => bool]
     */
    public function knownRoutes(): array
    {
        $out = [];
        foreach ($this->scannedRoutes() as $r) {
            $out[$r['route']] = $r + ['scanned' => true];
        }
        foreach ($this->routes as $controller => $map) {
            foreach (array_keys((array)($map[1] ?? [])) as $action) {
                $route = $controller . '/' . $action;
                $out[$route] = $out[$route] ?? ['route' => $route, 'controller' => (string)$controller, 'action' => (string)$action, 'scanned' => false];
            }
        }
        foreach (array_keys($this->overrides()['routes']) as $route) {
            $p = strrpos($route, '/');
            if ($p !== false && substr($route, $p + 1) !== '*' && !isset($out[$route])) {
                $out[$route] = ['route' => $route, 'controller' => substr($route, 0, $p), 'action' => substr($route, $p + 1), 'scanned' => false];
            }
        }
        ksort($out);
        return $out;
    }

    /** roles that have one of the permissions: list of role names */
    public function rolesWithPermissions(array $names): array
    {
        if (!$names) {
            return [];
        }
        $auth = Yii::$app->authManager;
        if ($auth instanceof \yii\rbac\DbManager) {
            return array_values(array_unique((new \yii\db\Query())->select('parent')->from($auth->itemChildTable)
                ->where(['child' => array_values($names)])->column($auth->db)));
        }
        $out = [];
        foreach ($auth->getRoles() as $name => $role) {
            if (array_intersect($names, array_keys($auth->getChildren($name)))) {
                $out[] = $name;
            }
        }
        return $out;
    }

    /**
     * Permissions in RBAC as the sections say: create the missing ones, update descriptions, remove $remove.
     * @param string[] $remove permissions to remove (a deleted section or level) — they disappear from roles too
     */
    public function syncPermissions(array $remove = []): void
    {
        $auth = Yii::$app->authManager;
        $existing = $auth->getPermissions();
        $wanted = $this->permissions();
        foreach ($remove as $name) {
            if (isset($existing[$name]) && !isset($wanted[$name])) {
                $auth->remove($existing[$name]);
            }
        }
        foreach ($wanted as $name => $description) {
            if (!isset($existing[$name])) {
                $p = $auth->createPermission($name);
                $p->description = $description;
                $auth->add($p);
            } elseif ($existing[$name]->description !== $description) {
                $p = $existing[$name];
                $p->description = $description;
                $auth->update($name, $p);
            }
        }
        $auth->invalidateCache();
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
