<?php

namespace yura1976\rbac\models;

use yii\db\ActiveRecord;
use yura1976\rbac\RbacManager;

/**
 * Binding of a route to a section in the database: `controller/action` → section and level, or `controller/*` → section
 * (standard actions by levels, the other actions keep their config levels). Section `!` — superadmin only.
 *
 * @property int $id
 * @property string $route
 * @property string $section
 * @property string|null $level
 * @property int $created_at
 * @property int $updated_at
 * @property int|null $updated_by
 */
class RbacRoute extends ActiveRecord
{
    public static function tableName()
    {
        $m = RbacManager::find();
        return $m !== null ? $m->routeTable : '{{%rbac_route}}';
    }

    public function attributeLabels()
    {
        return [
            'route' => RbacManager::t('Route'),
            'section' => RbacManager::t('Section'),
            'level' => RbacManager::t('Level'),
            'updated_by' => RbacManager::t('Changed by'),
        ];
    }

    public function beforeSave($insert)
    {
        $now = time();
        if ($insert) {
            $this->created_at = $now;
        }
        $this->updated_at = $now;
        $this->updated_by = RbacManager::currentUserId();
        return parent::beforeSave($insert);
    }
}
