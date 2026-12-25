<?php

namespace yura1976\rbac\models;

use Yii;
use yii\base\Model;
use yura1976\rbac\RbacManager;

/**
 * Binding of a route on the page «Sections» (superadmin): `controller/action` → section and level, or `controller/*` →
 * section (standard actions by levels, the other actions keep the config levels). Section {@see RbacManager::$superOnly} —
 * superadmin only. Public and locked routes ({@see RbacManager::isLockedRoute()}) cannot be bound.
 */
class RouteForm extends Model
{
    public $route;
    public $section;
    public $level;

    public function rules()
    {
        return [
            [['route', 'section'], 'required'],
            [['route', 'section', 'level'], 'trim'],
            ['route', 'match', 'pattern' => '#^[a-z0-9][a-z0-9_\-]*(/[a-z0-9][a-z0-9_\-]*)*/([A-Za-z0-9][A-Za-z0-9_\-]*|\*)$#',
                'message' => RbacManager::t('Route: «controller/action» or «controller/*».')],
            ['route', 'string', 'max' => 191],
            ['route', 'validateRoute'],
            ['section', 'validateSection'],
            ['level', 'validateLevel', 'skipOnEmpty' => false],
        ];
    }

    public function attributeLabels()
    {
        return [
            'route' => RbacManager::t('Route'),
            'section' => RbacManager::t('Section'),
            'level' => RbacManager::t('Level'),
        ];
    }

    public function isController(): bool
    {
        return substr((string)$this->route, -2) === '/*';
    }

    public function validateRoute()
    {
        if (RbacManager::current()->isLockedRoute($this->route)) {
            $this->addError('route', RbacManager::t('This route is protected: it is configured only in the config.'));
        }
    }

    public function validateSection()
    {
        $m = RbacManager::current();
        if ($this->section !== $m->superOnly && !$m->hasSection($this->section)) {
            $this->addError('section', RbacManager::t('Section not found.'));
        }
    }

    public function validateLevel()
    {
        $m = RbacManager::current();
        if ($this->isController() || $this->section === $m->superOnly) {
            $this->level = null;
            return;
        }
        $levels = $m->sections()[$this->section]['levels'] ?? [];
        if ($this->level === null || $this->level === '' || !in_array($this->level, $levels, true)) {
            $this->addError('level', RbacManager::t('Choose a level of the section: {levels}.', ['levels' => implode(', ', $levels)]));
        }
    }

    public function save(): bool
    {
        if (!$this->validate()) {
            return false;
        }
        $m = RbacManager::current();
        $row = RbacRoute::findOne(['route' => $this->route]) ?? new RbacRoute(['route' => $this->route]);
        $row->section = $this->section;
        $row->level = $this->level;
        if ($row->isNewRecord || $row->getDirtyAttributes(['section', 'level'])) {
            $row->save(false);
        }
        $m->invalidate();
        return true;
    }

    /** «Return as in the config» for a route: the binding is deleted */
    public static function unbind(string $route): bool
    {
        $row = RbacRoute::findOne(['route' => $route]);
        if ($row === null) {
            return false;
        }
        $row->delete();
        RbacManager::current()->invalidate();
        return true;
    }
}
