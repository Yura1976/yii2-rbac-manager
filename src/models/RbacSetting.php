<?php

namespace yura1976\rbac\models;

use yii\db\ActiveRecord;
use yura1976\rbac\RbacManager;

/**
 * A setting of the package edited by the superadmin (page «Security»). No row — the value from the config.
 * `two_factor_roles` — JSON list of roles that must use 2FA.
 *
 * @property string $name
 * @property string|null $value
 * @property int $updated_at
 * @property int|null $updated_by
 */
class RbacSetting extends ActiveRecord
{
    const TWO_FACTOR_ROLES = 'two_factor_roles';

    public static function tableName()
    {
        $m = RbacManager::find();
        return $m !== null ? $m->settingTable : '{{%rbac_setting}}';
    }

    public static function primaryKey()
    {
        return ['name'];
    }

    public function attributeLabels()
    {
        return [
            'name' => RbacManager::t('Setting'),
            'value' => RbacManager::t('Value'),
            'updated_by' => RbacManager::t('Changed by'),
        ];
    }

    public function beforeSave($insert)
    {
        $this->updated_at = time();
        $this->updated_by = RbacManager::currentUserId();
        return parent::beforeSave($insert);
    }
}
