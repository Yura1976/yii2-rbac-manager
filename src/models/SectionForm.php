<?php

namespace yura1976\rbac\models;

use Yii;
use yii\base\Model;
use yura1976\audit\Audit;
use yura1976\rbac\RbacManager;

/**
 * A section on the page «Sections» (superadmin): a config section can be renamed, its levels, personal data flag and
 * order changed (stored as differences from the config); a new section exists only in the database and can be deleted.
 * Permissions `sec:<section>:<level>` follow the sections ({@see RbacManager::syncPermissions()}).
 */
class SectionForm extends Model
{
    public $key;
    public $title;
    /** @var string[] */
    public $levels = [RbacManager::VIEW];
    public $pd = false;
    public $sort;

    /** @var string config|db; null — a new section */
    public $source;
    /** @var string[] messages after saving (permissions removed from roles) */
    public $notes = [];

    public function rules()
    {
        return [
            [['title', 'levels'], 'required'],
            ['key', 'required', 'when' => function () {
                return $this->isNew();
            }],
            [['key', 'title'], 'trim'],
            ['key', 'match', 'pattern' => '/^[a-z][a-z0-9_-]{1,31}$/', 'message' => RbacManager::t('Key: 2–32 characters — lowercase Latin letters, digits, «-» and «_», starts with a letter.')],
            ['key', 'validateNewKey', 'when' => function () {
                return $this->isNew();
            }],
            ['title', 'string', 'max' => 255],
            ['levels', 'validateLevels'],
            ['pd', 'boolean'],
            ['sort', 'integer', 'min' => -1000000, 'max' => 1000000],
        ];
    }

    public function attributeLabels()
    {
        return [
            'key' => RbacManager::t('Section key'),
            'title' => RbacManager::t('Title'),
            'levels' => RbacManager::t('Levels'),
            'pd' => RbacManager::t('Personal data (views are written to the log)'),
            'sort' => RbacManager::t('Order'),
        ];
    }

    public function isNew(): bool
    {
        return $this->source === null;
    }

    public function isConfig(): bool
    {
        return $this->source === RbacSection::SOURCE_CONFIG;
    }

    public static function findSection(string $key): ?self
    {
        $m = RbacManager::current();
        $s = $m->sections()[$key] ?? null;
        if ($s === null) {
            return null;
        }
        return new static(['key' => $key, 'title' => $s['title'], 'levels' => $s['levels'], 'pd' => (bool)$s['pd'],
            'sort' => $s['sort'], 'source' => $s['source']]);
    }

    public function validateNewKey()
    {
        $m = RbacManager::current();
        if ($m->hasSection($this->key) || isset($m->configSections()[$this->key])
            || in_array($this->key, [$m->anyStaff, $m->superOnly, $m->staffSection], true)) {
            $this->addError('key', RbacManager::t('This key is taken.'));
        }
    }

    public function validateLevels()
    {
        $m = RbacManager::current();
        $levels = array_values(array_intersect(array_keys($m->levelLabels()), (array)$this->levels));
        if (!in_array(RbacManager::VIEW, $levels, true)) {
            $this->addError('levels', RbacManager::t('A section always has the level «{level}».', ['level' => $m->levelLabels()[RbacManager::VIEW]]));
            return;
        }
        $this->levels = $levels;
        if (!$this->isNew()) {
            $removed = array_diff((array)($m->sections()[$this->key]['levels'] ?? []), $levels);
            foreach ($removed as $level) {
                $used = self::routesUsing($this->key, $level);
                if ($used) {
                    $this->addError('levels', RbacManager::t('The level «{level}» is used by actions: {routes}. Bind them to another level first.', [
                        'level' => $m->levelLabels()[$level] ?? $level,
                        'routes' => implode(', ', array_slice($used, 0, 10)) . (count($used) > 10 ? '…' : ''),
                    ]));
                }
            }
        }
    }

    /** routes that resolve to the section and level (config and database) */
    public static function routesUsing(string $section, string $level): array
    {
        $m = RbacManager::current();
        $out = [];
        foreach ($m->knownRoutes() as $r) {
            $e = $m->explain($r['controller'], $r['action']);
            if ($e !== null && $e['section'] === $section && $e['level'] === $level) {
                $out[] = $r['route'];
            }
        }
        return $out;
    }

    public function save(): bool
    {
        if (!$this->validate()) {
            return false;
        }
        $m = RbacManager::current();
        $tx = Yii::$app->db->beginTransaction();
        try {
            $before = $this->isNew() ? [] : (array)($m->sections()[$this->key]['levels'] ?? []);
            if ($this->isNew()) {
                $row = new RbacSection(['section' => $this->key, 'source' => RbacSection::SOURCE_DB]);
                $row->title = $this->title;
                $row->levels = implode(',', $this->levels);
                $row->pd = $this->pd ? 1 : 0;
                $row->sort = $this->sort === null || $this->sort === '' ? $this->nextSort() : (int)$this->sort;
                $row->save(false);
                $this->source = RbacSection::SOURCE_DB;
            } elseif ($this->isConfig()) {
                $cfg = $m->configSections()[$this->key];
                $cfgLevels = array_values(array_intersect(array_keys($m->levelLabels()), (array)($cfg['levels'] ?? [RbacManager::VIEW])));
                $defaultSort = $this->configSort();
                $diff = [
                    'title' => $this->title !== $cfg['title'] ? $this->title : null,
                    'levels' => $this->levels !== $cfgLevels ? implode(',', $this->levels) : null,
                    'pd' => (bool)$this->pd !== !empty($cfg['pd']) ? ($this->pd ? 1 : 0) : null,
                    'sort' => $this->sort !== null && $this->sort !== '' && (int)$this->sort !== $defaultSort ? (int)$this->sort : null,
                ];
                $row = RbacSection::findOne(['section' => $this->key]);
                if (count(array_filter($diff, function ($v) { return $v !== null; })) === 0) {
                    if ($row !== null) {
                        $row->delete();
                    }
                } else {
                    $row = $row ?? new RbacSection(['section' => $this->key, 'source' => RbacSection::SOURCE_CONFIG]);
                    $row->setAttributes($diff, false);
                    $row->save(false);
                }
            } else {
                $row = RbacSection::findOne(['section' => $this->key]);
                $row->title = $this->title;
                $row->levels = implode(',', $this->levels);
                $row->pd = $this->pd ? 1 : 0;
                $row->sort = $this->sort === null || $this->sort === '' ? $row->sort : (int)$this->sort;
                $row->save(false);
            }
            $m->invalidate();
            $this->notes = self::syncLevels($this->key, $before, $this->levels);
            $tx->commit();
        } catch (\Throwable $e) {
            $tx->rollBack();
            $m->invalidate();
            throw $e;
        }
        $m->invalidate();
        return true;
    }

    private function nextSort(): int
    {
        $max = 0;
        foreach (RbacManager::current()->sections() as $s) {
            $max = max($max, (int)$s['sort']);
        }
        return $max + 10;
    }

    /** order of a config section as in the config (position × 10 or its `sort`) */
    private function configSort(): int
    {
        $i = 0;
        foreach (RbacManager::current()->configSections() as $key => $s) {
            ++$i;
            if ($key === $this->key) {
                return isset($s['sort']) ? (int)$s['sort'] : $i * 10;
            }
        }
        return 0;
    }

    /**
     * Permissions after a change of levels: removed levels — permissions are deleted (also from roles), the rest is synced.
     * @return string[] notes for the superadmin
     */
    private static function syncLevels(string $key, array $before, array $after): array
    {
        $m = RbacManager::current();
        $remove = [];
        foreach (array_diff($before, $after) as $level) {
            $remove[] = $m->permission($key, $level);
        }
        $notes = [];
        $roles = $m->rolesWithPermissions($remove);
        $m->syncPermissions($remove);
        if ($remove) {
            $notes[] = RbacManager::t('Permissions removed: {names}; roles affected: {n}.', ['names' => implode(', ', $remove), 'n' => count($roles)]);
            self::auditPermissions($key, $remove, $roles);
        }
        return $notes;
    }

    /** RBAC tables are usually not logged row by row — one clear record instead */
    private static function auditPermissions(string $key, array $removed, array $roles): void
    {
        $audit = Audit::instance();
        if ($audit !== null && $removed) {
            $audit->change('auth_item', $key, 'delete', [
                RbacManager::t('permissions') => [implode(', ', $removed), null],
                RbacManager::t('roles') => [implode(', ', $roles), null],
            ]);
        }
    }

    /** roles that have a permission of the section: list of names */
    public static function rolesOf(string $key): array
    {
        $m = RbacManager::current();
        return $m->rolesWithPermissions(self::permissionsOf($key));
    }

    /** permissions of a section that exist in RBAC (any level) */
    private static function permissionsOf(string $key): array
    {
        $m = RbacManager::current();
        $out = [];
        foreach (array_keys($m->levelLabels()) as $level) {
            $out[] = $m->permission($key, $level);
        }
        return array_values(array_intersect($out, array_keys(Yii::$app->authManager->getPermissions())));
    }

    /**
     * Delete a section created in the admin panel: its permissions (also from roles) and route bindings.
     * @return string|null error
     */
    public static function deleteSection(string $key, ?array &$notes = null): ?string
    {
        $m = RbacManager::current();
        $s = $m->sections()[$key] ?? null;
        if ($s === null) {
            return RbacManager::t('Section not found.');
        }
        if ($s['source'] !== RbacSection::SOURCE_DB) {
            return RbacManager::t('A section from the config cannot be deleted — only changed or returned to the config.');
        }
        $tx = Yii::$app->db->beginTransaction();
        try {
            $perms = self::permissionsOf($key);
            $roles = $m->rolesWithPermissions($perms);
            $routes = RbacRoute::find()->where(['section' => $key])->all();
            foreach ($routes as $r) {
                $r->delete();
            }
            RbacSection::findOne(['section' => $key])->delete();
            $m->invalidate();
            $m->syncPermissions($perms);
            self::auditPermissions($key, $perms, $roles);
            $tx->commit();
        } catch (\Throwable $e) {
            $tx->rollBack();
            $m->invalidate();
            throw $e;
        }
        $m->invalidate();
        $notes = [RbacManager::t('Section «{title}» deleted. Roles affected: {roles}, bindings removed: {routes}.', [
            'title' => $s['title'], 'roles' => count($roles), 'routes' => count($routes)])];
        return null;
    }

    /**
     * «Return as in the config» for a config section: the changes are forgotten.
     * @return string|null error
     */
    public static function resetSection(string $key, ?array &$notes = null): ?string
    {
        $m = RbacManager::current();
        $s = $m->sections()[$key] ?? null;
        if ($s === null || $s['source'] !== RbacSection::SOURCE_CONFIG) {
            return RbacManager::t('Section not found.');
        }
        $row = RbacSection::findOne(['section' => $key]);
        $notes = [];
        if ($row === null) {
            return null;
        }
        $cfgLevels = (array)($m->configSections()[$key]['levels'] ?? [RbacManager::VIEW]);
        $tx = Yii::$app->db->beginTransaction();
        try {
            $row->delete();
            $m->invalidate();
            $notes = self::syncLevels($key, $s['levels'], $cfgLevels);
            $tx->commit();
        } catch (\Throwable $e) {
            $tx->rollBack();
            $m->invalidate();
            throw $e;
        }
        $m->invalidate();
        return null;
    }

    /**
     * «Return everything as in the config»: changes of config sections and all route bindings are forgotten;
     * with $withDbSections the sections created in the admin panel are deleted too.
     * @return string[] notes
     */
    public static function resetAll(bool $withDbSections = false): array
    {
        $m = RbacManager::current();
        $notes = [];
        $tx = Yii::$app->db->beginTransaction();
        try {
            foreach (RbacRoute::find()->all() as $r) {
                $r->delete();
            }
            $m->invalidate();
            foreach ($m->sections() as $key => $s) {
                $n = [];
                if ($s['source'] === RbacSection::SOURCE_CONFIG) {
                    self::resetSection($key, $n);
                } elseif ($withDbSections) {
                    self::deleteSection($key, $n);
                }
                $notes = array_merge($notes, (array)$n);
            }
            $tx->commit();
        } catch (\Throwable $e) {
            $tx->rollBack();
            $m->invalidate();
            throw $e;
        }
        $m->invalidate();
        return $notes;
    }
}
