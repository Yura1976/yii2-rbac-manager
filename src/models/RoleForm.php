<?php

namespace yura1976\rbac\models;

use Yii;
use yii\base\Model;
use yura1976\audit\Audit;
use yura1976\rbac\RbacManager;

/**
 * Staff role: title and the matrix "section × view/edit/delete/export".
 * Edit, delete and export never come without view — view is added automatically.
 * System roles ({@see RbacManager::getSystemRoles()}): admin can be edited but not deleted; superadmin is not in the matrix.
 */
class RoleForm extends Model
{
    public $name;
    public $title;
    /** @var array [section => [level => 1]] */
    public $matrix = [];

    public function rules()
    {
        return [
            ['title', 'required'],
            ['title', 'trim'],
            ['title', 'string', 'max' => 64],
            ['title', 'validateUniqueTitle'],
            ['matrix', 'safe'],
        ];
    }

    public function validateUniqueTitle()
    {
        foreach (StaffForm::roleList() as $name => $title) {
            if ($name !== $this->name && mb_strtolower($title) === mb_strtolower($this->title)) {
                $this->addError('title', RbacManager::t('A role with this title already exists.'));
            }
        }
        if (mb_strtolower($this->title) === mb_strtolower(RbacManager::t('Superadministrator'))) {
            $this->addError('title', RbacManager::t('This title is taken by a system role.'));
        }
    }

    public function attributeLabels()
    {
        return ['title' => RbacManager::t('Role title')];
    }

    public static function findRole(string $name): ?self
    {
        $m = RbacManager::current();
        $auth = Yii::$app->authManager;
        $role = $auth->getRole($name);
        if ($role === null || $name === $m->superadminRole || !isset($auth->getChildren($name)[$m->staffPermission])) {
            return null;
        }
        $f = new static(['name' => $name, 'title' => $role->description ?: $name]);
        foreach (array_keys($auth->getChildren($name)) as $child) {
            if (($p = $m->parsePermission($child)) !== null) {
                $f->matrix[$p[0]][$p[1]] = 1;
            }
        }
        return $f;
    }

    public function isNew(): bool
    {
        return $this->name === null;
    }

    public function isSystem(): bool
    {
        return in_array($this->name, RbacManager::current()->getSystemRoles(), true);
    }

    /** permissions from the matrix of the form (with view for edit/delete/export) */
    public function wantedPermissions(): array
    {
        $m = RbacManager::current();
        $out = [];
        foreach ($m->sections as $key => $s) {
            $row = (array)($this->matrix[$key] ?? []);
            $levels = array_values(array_intersect($s['levels'], array_keys(array_filter($row))));
            if ($levels && in_array(RbacManager::VIEW, $s['levels'], true) && !in_array(RbacManager::VIEW, $levels, true)) {
                $levels[] = RbacManager::VIEW;
            }
            foreach ($levels as $level) {
                $out[] = $m->permission($key, $level);
            }
        }
        sort($out);
        return $out;
    }

    public function save(): bool
    {
        if (!$this->validate()) {
            return false;
        }
        $m = RbacManager::current();
        $auth = Yii::$app->authManager;
        $tx = Yii::$app->db->beginTransaction();
        try {
            self::ensurePermissions();
            $audit = Audit::instance();
            if ($this->isNew()) {
                $this->name = $m->rolePrefix . date('ymd_His') . '_' . mt_rand(10, 99);
                $role = $auth->createRole($this->name);
                $role->description = $this->title;
                $auth->add($role);
                $auth->addChild($role, $auth->getPermission($m->staffPermission));
                $audit && $audit->change('auth_item', $this->name, 'insert', ['description' => [null, $this->title]]);
            } else {
                $role = $auth->getRole($this->name);
                if ($role->description !== $this->title) {
                    $audit && $audit->change('auth_item', $this->name, 'update', ['description' => [$role->description, $this->title]]);
                    $role->description = $this->title;
                    $auth->update($this->name, $role);
                }
            }
            $current = array_values(array_filter(array_keys($auth->getChildren($this->name)), function ($n) use ($m) {
                return $m->isSectionPermission($n);
            }));
            sort($current);
            $wanted = $this->wantedPermissions();
            foreach (array_diff($current, $wanted) as $name) {
                $auth->removeChild($role, $auth->getPermission($name));
            }
            foreach (array_diff($wanted, $current) as $name) {
                $auth->addChild($role, $auth->getPermission($name));
            }
            if ($audit && $current !== $wanted) {
                $audit->change('auth_item_child', $this->name, 'update', [
                    RbacManager::t('added') => [null, implode(', ', array_values(array_diff($wanted, $current)))],
                    RbacManager::t('removed') => [implode(', ', array_values(array_diff($current, $wanted))), null],
                ]);
            }
            $tx->commit();
            return true;
        } catch (\Throwable $e) {
            $tx->rollBack();
            throw $e;
        }
    }

    /** delete a role: not a system one and without staff */
    public static function delete(string $name): ?string
    {
        $m = RbacManager::current();
        $auth = Yii::$app->authManager;
        $role = $auth->getRole($name);
        if ($role === null || $name === $m->superadminRole || !isset($auth->getChildren($name)[$m->staffPermission])) {
            return RbacManager::t('Role not found.');
        }
        if (in_array($name, $m->getSystemRoles(), true)) {
            return RbacManager::t('A system role cannot be deleted.');
        }
        if ($n = count($auth->getUserIdsByRole($name))) {
            return RbacManager::t('The role has staff members ({n}). Assign them another role first.', ['n' => $n]);
        }
        $auth->remove($role);
        $audit = Audit::instance();
        if ($audit !== null) {
            $audit->change('auth_item', $name, 'delete', ['description' => [$role->description, null]]);
        }
        return null;
    }

    /** section permissions that are not in the database yet (a new section in the config) */
    public static function ensurePermissions(): void
    {
        $auth = Yii::$app->authManager;
        foreach (RbacManager::current()->permissions() as $name => $description) {
            if (!$auth->getPermission($name)) {
                $p = $auth->createPermission($name);
                $p->description = $description;
                $auth->add($p);
            }
        }
    }
}
