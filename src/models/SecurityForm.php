<?php

namespace yura1976\rbac\models;

use Yii;
use yii\base\Model;
use yura1976\audit\Audit;
use yura1976\rbac\components\TwoFactor;
use yura1976\rbac\RbacManager;

/**
 * Page «Security» (superadmin): roles that must use 2FA. Any change needs the current code from the superadmin's app
 * (TOTP or a backup code); a superadmin without 2FA sets it up first. The change is logged with role titles and the
 * superadmins get an e-mail. «Return as in the config» forgets the setting.
 */
class SecurityForm extends Model
{
    /** @var string[] */
    public $roles = [];
    /** @var string the field is called `code` — the action log hides its value */
    public $code;

    public function rules()
    {
        return [
            ['code', 'trim'],
            ['code', 'required', 'message' => RbacManager::t('Enter the current code from your app.')],
            ['code', 'string', 'max' => 20],
            ['roles', 'each', 'rule' => ['in', 'range' => array_keys(self::roleList())]],
        ];
    }

    public function attributeLabels()
    {
        return [
            'roles' => RbacManager::t('Roles that must use two-factor login'),
            'code' => RbacManager::t('Current code from your app (or a backup code)'),
        ];
    }

    /** staff roles and the superadmin: name => title */
    public static function roleList(): array
    {
        $m = RbacManager::current();
        $auth = Yii::$app->authManager;
        $out = [$m->superadminRole => RbacManager::t('Superadministrator')];
        $roles = $auth instanceof \yura1976\rbac\components\AuthManager ? $auth->getStaffRoles() : [];
        foreach ($roles as $name => $role) {
            $out[$name] = $role->description ?: $name;
        }
        return $out;
    }

    /** titles of roles for the log and the e-mail */
    public static function titles(array $roles): array
    {
        $list = self::roleList();
        return array_values(array_map(function ($r) use ($list) {
            return $list[$r] ?? $r;
        }, $roles));
    }

    /** the code of the logged in superadmin */
    private function checkCode(int $userId): bool
    {
        if (!TwoFactor::enabled($userId)) {
            $this->addError('code', RbacManager::t('Set up two-factor login for your own account first.'));
            return false;
        }
        [$method, $error] = TwoFactor::check($userId, (string)$this->code, true);
        if ($method === null) {
            $this->addError('code', $error);
            return false;
        }
        return true;
    }

    /**
     * Save the roles ($reset — return as in the config).
     * @return bool false — validation or code error
     */
    public function save(bool $reset = false): bool
    {
        $m = RbacManager::current();
        $userId = (int)RbacManager::currentUserId();
        if (!$this->validate() || !$m->isSuperadmin($userId) || !$this->checkCode($userId)) {
            if (!$this->hasErrors()) {
                $this->addError('code', RbacManager::t('This action is available to the superadministrator only.'));
            }
            return false;
        }
        $before = TwoFactor::roles();
        sort($before);
        $after = $reset ? TwoFactor::configRoles() : array_values(array_unique(array_map('strval', (array)$this->roles)));
        sort($after);
        $row = RbacSetting::findOne(RbacSetting::TWO_FACTOR_ROLES);
        if ($reset) {
            if ($row !== null) {
                $row->delete();
            }
        } else {
            $row = $row ?? new RbacSetting(['name' => RbacSetting::TWO_FACTOR_ROLES]);
            $row->value = json_encode($after);
            if ($row->isNewRecord || $row->getDirtyAttributes(['value'])) {
                $row->save(false);
            }
        }
        $m->invalidate();
        if ($before !== $after) {
            $audit = Audit::instance();
            if ($audit !== null) {
                $audit->change($m->settingTable === '{{%rbac_setting}}' ? 'rbac_setting' : trim($m->settingTable, '{}%'), RbacSetting::TWO_FACTOR_ROLES, 'update', [
                    RbacManager::t('Roles that must use two-factor login') => [implode(', ', self::titles($before)), implode(', ', self::titles($after))],
                ]);
            }
            $m->notifyTwoFactorRoles(self::titles($before), self::titles($after), $userId);
        }
        $this->roles = $after;
        $this->code = '';
        return true;
    }
}
