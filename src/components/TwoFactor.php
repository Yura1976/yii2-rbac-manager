<?php

namespace yura1976\rbac\components;

use Yii;
use yii\db\Query;
use yii\web\Cookie;
use yura1976\rbac\helpers\Totp;
use yura1976\rbac\RbacManager;

/**
 * Two-factor login to the admin panel: after the password — a code from an authenticator app (TOTP) or a backup code.
 *
 * Who needs it — {@see TwoFactorConfig::$roles}. A password reset by e-mail does not disable 2FA: without the phone
 * (or a backup code) access to the mailbox is not enough.
 *  - `staff_two_factor`: secret (encrypted with {@see TwoFactorConfig::$key}), last accepted step (no code twice),
 *    wrong codes in a row and a lock after {@see TwoFactorConfig::$maxFails};
 *  - `staff_backup_code`: one-time backup codes — only hashes in the database;
 *  - `staff_trusted_device`: "trust this device" — random token in a cookie, hash and auth key fingerprint in the
 *    database: after a password change or 2FA reset the device is no longer trusted.
 * Reset: superadmin in "Staff" (for another account) or `php yii staff/reset-2fa <email|id>`.
 */
class TwoFactor
{
    public static function config(): TwoFactorConfig
    {
        return RbacManager::current()->getTwoFactorConfig();
    }

    /** roles that must use 2FA */
    public static function roles(): array
    {
        $c = self::config();
        return $c->roles ?? (Yii::$app->params[$c->rolesParam] ?? [RbacManager::current()->superadminRole]);
    }

    /** does the account need 2FA (by roles) */
    public static function required($userId): bool
    {
        $roles = self::roles();
        if (!$roles) {
            return false;
        }
        return (bool)array_intersect($roles, array_keys(RbacManager::current()->assignments($userId)));
    }

    public static function row($userId): ?array
    {
        return (new Query())->from(self::config()->table)->where(['user_id' => (int)$userId])->one() ?: null;
    }

    public static function enabled($userId): bool
    {
        return self::row($userId) !== null;
    }

    /**
     * Second step of the login, called after a valid password.
     * @return array [step, trusted]: step — null (log in now), 'code' (enter the code) or 'setup' (set up 2FA first);
     *               trusted — the login is allowed because the device is trusted. A pending step is put into the session.
     */
    public static function startLogin($user, bool $remember): array
    {
        $id = (int)$user->getId();
        if (!self::required($id) && !self::enabled($id)) {
            return [null, false];
        }
        $enabled = self::enabled($id);
        if ($enabled && self::trusted($user)) {
            return [null, true];
        }
        Yii::$app->session->set(self::config()->pendingKey, ['uid' => $id, 'remember' => $remember, 'at' => time(), 'fails' => 0]);
        return [$enabled ? 'code' : 'setup', false];
    }

    // ---- secret

    private static function key(): string
    {
        $c = self::config();
        $key = $c->key ?? (Yii::$app->params[$c->keyParam] ?? null);
        if (!$key && Yii::$app->has('request') && Yii::$app->request instanceof \yii\web\Request) {
            $key = Yii::$app->request->cookieValidationKey;
        }
        if (!$key) {
            throw new \RuntimeException('2FA: no encryption key (twoFactor key, params ' . $c->keyParam . ' or cookieValidationKey)');
        }
        return hash_hmac('sha256', $c->keyInfo, (string)$key, true);
    }

    public static function encrypt(string $secret): string
    {
        return base64_encode(Yii::$app->security->encryptByKey($secret, self::key()));
    }

    public static function decrypt(string $stored): ?string
    {
        $plain = Yii::$app->security->decryptByKey((string)base64_decode($stored, true), self::key());
        return $plain === false ? null : $plain;
    }

    /**
     * Enable 2FA: the secret is confirmed by a code. Returns backup codes (show once).
     * @return string[]
     */
    public static function enable($userId, string $secret, int $step): array
    {
        $c = self::config();
        $db = Yii::$app->db;
        $db->createCommand()->delete($c->table, ['user_id' => (int)$userId])->execute();
        $db->createCommand()->insert($c->table, [
            'user_id' => (int)$userId, 'secret' => self::encrypt($secret), 'enabled_at' => time(), 'last_step' => $step, 'fails' => 0,
        ])->execute();
        self::audit(RbacManager::t('2FA enabled'), $userId);
        return self::newBackupCodes($userId, false);
    }

    /** reset 2FA: secret, backup codes, trusted devices; the account is logged out everywhere */
    public static function reset($userId, string $who): void
    {
        $c = self::config();
        $m = RbacManager::current();
        $db = Yii::$app->db;
        $db->createCommand()->delete($c->table, ['user_id' => (int)$userId])->execute();
        $db->createCommand()->delete($c->backupTable, ['user_id' => (int)$userId])->execute();
        $db->createCommand()->delete($c->deviceTable, ['user_id' => (int)$userId])->execute();
        $db->createCommand()->update($m->userTable, [$m->authKeyAttribute => Yii::$app->security->generateRandomString()], ['id' => (int)$userId])->execute();
        // in the log — who reset it (the logged in superadmin; in the console — nobody), whose 2FA — in the note
        self::audit(RbacManager::t('2FA reset for {email} ({who}) — set it up again at the next login', ['email' => $m->emailOf($userId), 'who' => $who]), null);
    }

    // ---- code check

    /**
     * Check a code from the app or a backup code.
     * @return array [method 'totp'|'backup'|null, error text|null]
     */
    public static function check($userId, string $code, bool $allowBackup = true): array
    {
        $c = self::config();
        $row = self::row($userId);
        if ($row === null) {
            return [null, RbacManager::t('2FA is not enabled.')];
        }
        if ($row['locked_until'] && (int)$row['locked_until'] > time()) {
            return [null, self::lockedMessage((int)$row['locked_until'])];
        }
        $db = Yii::$app->db;
        $secret = self::decrypt($row['secret']);
        $digits = preg_replace('/\D/', '', $code);
        if ($secret !== null && strlen($digits) === Totp::DIGITS && ($step = Totp::verify($secret, $digits, $row['last_step'] !== null ? (int)$row['last_step'] : null)) !== null) {
            $db->createCommand()->update($c->table, ['last_step' => $step, 'fails' => 0, 'locked_until' => null], ['user_id' => (int)$userId])->execute();
            return ['totp', null];
        }
        if ($allowBackup && self::useBackupCode($userId, $code)) {
            $db->createCommand()->update($c->table, ['fails' => 0, 'locked_until' => null], ['user_id' => (int)$userId])->execute();
            return ['backup', null];
        }
        $fails = (int)$row['fails'] + 1;
        if ($fails >= $c->maxFails) {
            $until = time() + $c->lockSeconds;
            $db->createCommand()->update($c->table, ['fails' => 0, 'locked_until' => $until], ['user_id' => (int)$userId])->execute();
            self::audit(RbacManager::t('2FA: {n} wrong codes in a row — login locked for {minutes} minutes', ['n' => $c->maxFails, 'minutes' => intdiv($c->lockSeconds, 60)]), $userId, 'login_failed');
            return [null, self::lockedMessage($until)];
        }
        $db->createCommand()->update($c->table, ['fails' => $fails], ['user_id' => (int)$userId])->execute();
        self::audit(RbacManager::t('2FA: wrong code'), $userId, 'login_failed');
        return [null, RbacManager::t('Wrong code. Attempts left: {n}.', ['n' => $c->maxFails - $fails])];
    }

    private static function lockedMessage(int $until): string
    {
        return RbacManager::t('Too many wrong codes. Login is locked until {time} (server time).', ['time' => date('H:i', $until)]);
    }

    // ---- backup codes

    private static function hashCode(string $code): string
    {
        return hash('sha256', self::config()->backupSalt . strtolower(preg_replace('/[^0-9a-z]/i', '', $code)));
    }

    /** @return string[] new backup codes like abcd-efgh (the previous ones stop working) */
    public static function newBackupCodes($userId, bool $log = true): array
    {
        $c = self::config();
        $db = Yii::$app->db;
        $db->createCommand()->delete($c->backupTable, ['user_id' => (int)$userId])->execute();
        $codes = [];
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        for ($i = 0; $i < $c->backupCodes; $i++) {
            $s = '';
            for ($j = 0; $j < 8; $j++) {
                $s .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $codes[] = substr($s, 0, 4) . '-' . substr($s, 4);
        }
        $rows = array_map(function ($code) use ($userId) { return [(int)$userId, self::hashCode($code), time()]; }, $codes);
        $db->createCommand()->batchInsert($c->backupTable, ['user_id', 'code_hash', 'created_at'], $rows)->execute();
        $log && self::audit(RbacManager::t('2FA: new backup codes issued'), $userId);
        return $codes;
    }

    public static function backupLeft($userId): int
    {
        return (int)(new Query())->from(self::config()->backupTable)->where(['user_id' => (int)$userId, 'used_at' => null])->count();
    }

    private static function useBackupCode($userId, string $code): bool
    {
        if (strlen(preg_replace('/[^0-9a-z]/i', '', $code)) !== 8) {
            return false;
        }
        return Yii::$app->db->createCommand()->update(self::config()->backupTable, ['used_at' => time()],
            ['user_id' => (int)$userId, 'code_hash' => self::hashCode($code), 'used_at' => null])->execute() > 0;
    }

    // ---- trusted device

    private static function authKey($user): ?string
    {
        $attr = RbacManager::current()->authKeyAttribute;
        return $user->$attr;
    }

    /** issue the "trusted device" cookie */
    public static function trustDevice($user): void
    {
        $c = self::config();
        $token = Yii::$app->security->generateRandomString(40);
        $req = Yii::$app->request;
        $days = $c->trustDays;
        Yii::$app->db->createCommand()->insert($c->deviceTable, [
            'user_id' => (int)$user->id,
            'token_hash' => hash('sha256', $token),
            'key_fp' => SessionGuard::fingerprint(self::authKey($user)),
            'user_agent' => mb_substr((string)$req->userAgent, 0, 255),
            'ip' => mb_substr((string)$req->userIP, 0, 45),
            'created_at' => time(),
            'expires_at' => time() + $days * 86400,
        ])->execute();
        Yii::$app->response->cookies->add(new Cookie([
            'name' => $c->cookie, 'value' => (int)$user->id . ':' . $token, 'httpOnly' => true,
            'secure' => $req->isSecureConnection, 'sameSite' => Cookie::SAME_SITE_LAX,
            'expire' => time() + $days * 86400,
        ]));
        self::audit(RbacManager::t('2FA: device marked as trusted for {n} days', ['n' => $days]), $user->id);
    }

    /** is this device trusted for the account? (cookie, period, password not changed since) */
    public static function trusted($user): bool
    {
        $c = self::config();
        $value = (string)Yii::$app->request->cookies->getValue($c->cookie, '');
        if (!preg_match('/^(\d+):(.+)$/', $value, $m) || (int)$m[1] !== (int)$user->id) {
            return false;
        }
        $row = (new Query())->from($c->deviceTable)->where(['token_hash' => hash('sha256', $m[2]), 'user_id' => (int)$user->id])->one();
        if (!$row || (int)$row['expires_at'] < time() || !hash_equals((string)$row['key_fp'], SessionGuard::fingerprint(self::authKey($user)))) {
            return false;
        }
        Yii::$app->db->createCommand()->update($c->deviceTable, ['last_used_at' => time()], ['id' => $row['id']])->execute();
        return true;
    }

    public static function devices($userId): array
    {
        return (new Query())->from(self::config()->deviceTable)->where(['user_id' => (int)$userId])->andWhere(['>', 'expires_at', time()])
            ->orderBy(['created_at' => SORT_DESC])->all();
    }

    public static function forgetDevices($userId): int
    {
        $c = self::config();
        $n = Yii::$app->db->createCommand()->delete($c->deviceTable, ['user_id' => (int)$userId])->execute();
        if (Yii::$app->has('response') && Yii::$app->response instanceof \yii\web\Response) {
            Yii::$app->response->cookies->remove($c->cookie);
        }
        self::audit(RbacManager::t('2FA: trusted devices forgotten ({n})', ['n' => $n]), $userId);
        return $n;
    }

    public static function audit(string $note, $userId, string $kind = 'two_factor'): void
    {
        RbacManager::current()->audit($kind, $note, $userId);
    }
}
