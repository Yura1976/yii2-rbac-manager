<?php

namespace yura1976\rbac\models;

use yii\base\Model;
use yura1976\rbac\RbacManager;

/**
 * Second step of the login: a code from the app or a backup code + "Trust this device".
 * The field is called `code` — the action log hides its value (yura1976\audit\Audit::$maskParamPattern).
 */
class TwoFactorForm extends Model
{
    public $code;
    public $trust = false;

    public function rules()
    {
        return [
            ['code', 'trim'],
            ['code', 'required', 'message' => RbacManager::t('Enter the code.')],
            ['code', 'string', 'max' => 20],
            ['trust', 'boolean'],
        ];
    }

    public function attributeLabels()
    {
        return [
            'code' => RbacManager::t('Code from the app or a backup code'),
            'trust' => RbacManager::t('Trust this device for {n} days', ['n' => RbacManager::current()->getTwoFactorConfig()->trustDays]),
        ];
    }
}
