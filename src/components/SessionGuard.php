<?php

namespace yura1976\rbac\components;

use Yii;
use yii\db\Query;
use yii\web\IdentityInterface;
use yura1976\rbac\RbacManager;

/**
 * Log out everywhere after a password change.
 *
 * Changing a staff password (reset by code, own password, password set by the superadmin) changes the auth key of the
 * account. "Remember me" on other devices stops working by itself, but already open sessions keep working. So at login
 * a fingerprint of the auth key is put into the session and compared with the account on every request
 * ({@see \yura1976\rbac\filters\SectionAccess}): no match — log out and ask to log in again. For the one who changed
 * their own password the fingerprint is refreshed ({@see rememberKey()}) — their session stays.
 *
 * Attach to the user component: `'on afterLogin' => [SessionGuard::class, 'onLogin']`.
 */
class SessionGuard
{
    /** @var string session key of the fingerprint */
    public static $sessionKey = 'staff_key';
    /** @var string salt of the fingerprint */
    public static $salt = 'staff-session:';

    public static function fingerprint(?string $authKey): string
    {
        return substr(hash('sha256', static::$salt . (string)$authKey), 0, 32);
    }

    /** login (by password or by "remember me") — user component event afterLogin */
    public static function onLogin($event): void
    {
        $identity = $event->identity ?? null;
        if ($identity !== null) {
            static::remember($identity);
        }
    }

    public static function remember(IdentityInterface $identity): void
    {
        static::rememberKey($identity->getAuthKey());
    }

    public static function rememberKey(?string $authKey): void
    {
        if (Yii::$app->has('session')) {
            Yii::$app->session->set(static::$sessionKey, static::fingerprint($authKey));
        }
    }

    /**
     * Is the session still valid? Sessions opened before the check appeared, without a fingerprint, get one.
     * @return bool false — the password was changed, the session must end
     */
    public static function valid(IdentityInterface $identity): bool
    {
        $session = Yii::$app->session;
        $stored = $session->get(static::$sessionKey);
        $m = RbacManager::find();
        // auth key from the database: the identity object may have been loaded before the password change
        $key = (new Query())->select($m !== null ? $m->authKeyAttribute : 'auth_key')->from($m !== null ? $m->userTable : '{{%user}}')
            ->where(['id' => $identity->getId()])->scalar();
        $current = static::fingerprint($key === false || $key === null ? null : (string)$key);
        if ($stored === null) {
            $session->set(static::$sessionKey, $current);
            return true;
        }
        return hash_equals((string)$stored, $current);
    }
}
