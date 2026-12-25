<?php

namespace yura1976\rbac\components;

use Yii;
use yii\base\BaseObject;

/**
 * 2FA settings (`twoFactor` of the `rbac` component).
 *
 * Changing {@see $keyInfo}, {@see $backupSalt} or the key itself on a running site invalidates existing secrets or
 * backup codes — keep them stable.
 */
class TwoFactorConfig extends BaseObject
{
    /** @var string[]|null roles that must use 2FA; null — `Yii::$app->params[$rolesParam]`, and if absent — the superadmin role */
    public $roles;
    /** @var string application param with the roles (read at request time, so backend params can set it) */
    public $rolesParam = 'twoFactorRoles';
    /** @var string|null key for encrypting secrets; null — `Yii::$app->params[$keyParam]`, then the cookieValidationKey of the request */
    public $key;
    /** @var string application param with the key */
    public $keyParam = 'twoFactorKey';
    /** @var string HMAC info used to derive the encryption key from {@see $key} */
    public $keyInfo = 'yii2-rbac-manager-2fa';
    /** @var string salt of backup code hashes */
    public $backupSalt = 'backup:';
    /** @var string cookie of a trusted device */
    public $cookie = '_2fa_device';
    /** @var string|null issuer shown in the authenticator app; null — the application name */
    public $issuer;
    /** @var int wrong codes in a row before the lock */
    public $maxFails = 5;
    /** @var int lock time, seconds */
    public $lockSeconds = 900;
    /** @var int "trust this device" period, days */
    public $trustDays = 30;
    /** @var int number of backup codes */
    public $backupCodes = 10;
    /** @var int time to enter the code after the password, seconds */
    public $pendingTtl = 300;
    /** @var int time to set up 2FA after the password, seconds */
    public $setupTtl = 600;
    /** @var string session key of the pending second step */
    public $pendingKey = 'staff_2fa_pending';
    /** @var string session key of the secret being set up on the own 2FA page */
    public $setupKey = 'staff_2fa_setup';
    public $table = '{{%staff_two_factor}}';
    public $backupTable = '{{%staff_backup_code}}';
    public $deviceTable = '{{%staff_trusted_device}}';

    public function getIssuer(): string
    {
        return $this->issuer ?? (string)Yii::$app->name;
    }
}
