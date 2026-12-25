<?php

namespace yura1976\rbac\models;

use Yii;
use yii\base\Model;
use yura1976\rbac\RbacManager;

/**
 * New staff password by the code from the e-mail. The password is checked before the code — an error in the password
 * does not spend attempts. After the change: a new auth key (other logins end), notifications.
 */
class StaffResetCodeForm extends Model
{
    public $code;
    public $password;
    public $repassword;

    public function rules()
    {
        $m = RbacManager::current();
        $len = $m->getResetCodes()->codeLength();
        return [
            ['code', 'filter', 'filter' => function ($v) {
                return preg_replace('/\D/', '', (string)$v);
            }],
            ['code', 'required', 'message' => RbacManager::t('Enter the code from the e-mail.')],
            ['code', 'string', 'length' => $len, 'notEqual' => RbacManager::t('The code consists of {n} digits.', ['n' => $len])],
            ['password', 'required', 'message' => RbacManager::t('Enter a new password.')],
            ['password', 'string', 'min' => $m->passwordMinLength, 'tooShort' => RbacManager::t('The password must be at least {n} characters.', ['n' => $m->passwordMinLength])],
            ['repassword', 'required', 'message' => RbacManager::t('Repeat the password.')],
            ['repassword', 'compare', 'compareAttribute' => 'password', 'message' => RbacManager::t('Passwords do not match.')],
        ];
    }

    public function attributeLabels()
    {
        return [
            'code' => RbacManager::t('Code from the e-mail'),
            'password' => RbacManager::t('New password (at least {n} characters)', ['n' => RbacManager::current()->passwordMinLength]),
            'repassword' => RbacManager::t('New password again'),
        ];
    }

    /**
     * @param array $pending session: email, fails (wrong entries for an address that does not exist), sent_at
     * @return \yii\db\ActiveRecord|null the account, if the password was changed
     */
    public function reset(array &$pending)
    {
        if (!$this->validate()) {
            return null;
        }
        $m = RbacManager::current();
        $codes = $m->getResetCodes();
        $staff = StaffResetRequestForm::findStaff($pending['email'] ?? '');
        if ($staff === null) {
            // no such address or not a staff member — answer as for a wrong code
            $pending['fails'] = ($pending['fails'] ?? 0) + 1;
            $left = $codes->maxAttempts() - $pending['fails'];
            $this->addError('code', $left > 0 ? RbacManager::t('Wrong code. Attempts left: {n}.', ['n' => $left])
                : ($left === 0 ? RbacManager::t('Wrong code. No attempts left — request a new code.') : RbacManager::t('The code is invalid. Request a new one.')));
            self::audit(RbacManager::t('wrong code: the address is not among staff — {email}', ['email' => mb_substr((string)($pending['email'] ?? ''), 0, 100)]));
            return null;
        }
        $id = $staff->getPrimaryKey();
        if (($error = $codes->check($staff, $this->code)) !== null) {
            $this->addError('code', $error);
            self::audit(RbacManager::t('wrong code: {error}', ['error' => $error]), $id);
            return null;
        }
        // the log record goes before saving: the password change (hidden columns) goes into the same record
        self::audit(RbacManager::t('password changed by the code from the e-mail'), $id);
        $user = $m->findUser($id);
        $m->setPassword($user, $this->password, 'reset');
        if ($user->hasAttribute('password_reset_token')) {
            $user->password_reset_token = null;
        }
        if (!$user->save(false)) {
            return null;
        }
        $notifier = $m->getNotifier();
        $notifier->passwordChanged($user, 'reset');
        self::alertSuperadmins($user);
        return $user;
    }

    /** alert all superadmins: a staff member restored the password by code. A superadmin gets only "password changed" about their own reset. */
    private static function alertSuperadmins($user): void
    {
        $m = RbacManager::current();
        $ids = array_diff($m->superadminIds(), [(int)$user->getPrimaryKey()]);
        if (!$ids) {
            return;
        }
        $class = $m->userClass;
        $query = $class::find()->select([$m->emailAttribute])->where(['id' => $ids]);
        if ($m->statusAttribute !== null) {
            $query->andWhere([$m->statusAttribute => $m->activeStatus]);
        }
        $emails = $query->column();
        if ($emails) {
            $m->getNotifier()->passwordResetAlert($user, $emails);
        }
    }

    /** action log: code request, wrong code, password change (neither the password nor the code is written) */
    public static function audit(string $note, $userId = null): void
    {
        RbacManager::current()->audit('password_reset', $note, $userId);
    }
}
