<?php

namespace yura1976\rbac\models;

use yii\base\Model;
use yura1976\rbac\RbacManager;

/**
 * "Forgot password?" on the admin login page: a code to the e-mail of the staff member.
 * Codes are sent only to staff accounts (permission `backend`), the superadmin too. The answer is the same whether the
 * address exists and belongs to staff or not: it does not reveal whose address it is.
 */
class StaffResetRequestForm extends Model
{
    public $email;

    public function rules()
    {
        return [
            ['email', 'trim'],
            ['email', 'required', 'message' => RbacManager::t('Enter the e-mail.')],
            ['email', 'email'],
        ];
    }

    public function attributeLabels()
    {
        return ['email' => RbacManager::t('Account e-mail')];
    }

    /** an active staff account by e-mail or null */
    public static function findStaff($email)
    {
        $m = RbacManager::current();
        $class = $m->userClass;
        $where = [$m->emailAttribute => (string)$email];
        if ($m->statusAttribute !== null) {
            $where[$m->statusAttribute] = $m->activeStatus;
        }
        $user = $class::find()->where($where)->one();
        return $user !== null && $m->isStaff($user->getPrimaryKey()) ? $user : null;
    }

    /**
     * Send a code. Limits per address work silently — their text would reveal that the address exists.
     * @return string|null null — the request is accepted, otherwise the text (only the limit of requests per IP)
     */
    public function sendCode(): ?string
    {
        $codes = RbacManager::current()->getResetCodes();
        if (($message = $codes->throttled()) !== null) {
            return $message;
        }
        $user = self::findStaff($this->email);
        if ($user === null) {
            $codes->hit();   // the per-IP limit counts unknown addresses too
            return null;
        }
        $codes->send($user);
        return null;
    }
}
