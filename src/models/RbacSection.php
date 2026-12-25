<?php

namespace yura1976\rbac\models;

use yii\db\ActiveRecord;
use yura1976\rbac\RbacManager;

/**
 * A section of the admin panel in the database: a new section (source `db`) or changes of a config section (source `config`,
 * NULL columns — as in the config). See {@see RbacManager::sections()}.
 *
 * @property int $id
 * @property string $section
 * @property string $source
 * @property string|null $title
 * @property string|null $levels comma separated
 * @property int|null $pd
 * @property int|null $sort
 * @property int $created_at
 * @property int $updated_at
 * @property int|null $updated_by
 */
class RbacSection extends ActiveRecord
{
    const SOURCE_CONFIG = 'config';
    const SOURCE_DB = 'db';

    public static function tableName()
    {
        $m = RbacManager::find();
        return $m !== null ? $m->sectionTable : '{{%rbac_section}}';
    }

    public function attributeLabels()
    {
        return [
            'section' => RbacManager::t('Section key'),
            'source' => RbacManager::t('Source'),
            'title' => RbacManager::t('Title'),
            'levels' => RbacManager::t('Levels'),
            'pd' => RbacManager::t('Personal data'),
            'sort' => RbacManager::t('Order'),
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
