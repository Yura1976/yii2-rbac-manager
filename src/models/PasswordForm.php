<?php

namespace yura1976\rbac\models;

use Yii;
use yii\base\Model;
use yura1976\rbac\components\SessionGuard;
use yura1976\rbac\RbacManager;

/** Own password of a staff member: current + new twice. */
class PasswordForm extends Model
{
    public $current;
    public $password;
    public $repeat;
    /** @var \yii\db\ActiveRecord */
    public $user;
    /** @var string attribute with the password hash */
    public $hashAttribute = 'password_hash';

    public function rules()
    {
        return [
            [['current', 'password', 'repeat'], 'required'],
            ['password', 'string', 'min' => RbacManager::current()->passwordMinLength],
            ['repeat', 'compare', 'compareAttribute' => 'password', 'message' => RbacManager::t('Passwords do not match.')],
            ['current', function () {
                if (!Yii::$app->security->validatePassword((string)$this->current, (string)$this->user->{$this->hashAttribute})) {
                    $this->addError('current', RbacManager::t('Wrong current password.'));
                }
            }],
        ];
    }

    public function attributeLabels()
    {
        return [
            'current' => RbacManager::t('Current password'),
            'password' => RbacManager::t('New password (at least {n} characters)', ['n' => RbacManager::current()->passwordMinLength]),
            'repeat' => RbacManager::t('New password again'),
        ];
    }

    public function save(): bool
    {
        if (!$this->validate()) {
            return false;
        }
        $m = RbacManager::current();
        $m->setPassword($this->user, $this->password, 'self');
        // the auth key changes with the password: other sessions end (SessionGuard), this one stays
        if (!$this->user->save(false)) {
            return false;
        }
        if ($m->authKeyAttribute !== null && $this->user->hasAttribute($m->authKeyAttribute)) {
            SessionGuard::rememberKey($this->user->{$m->authKeyAttribute});
        }
        $m->getNotifier()->passwordChanged($this->user, 'self');
        return true;
    }
}
