<?php

namespace yura1976\rbac\actions;

use Yii;
use yii\web\Response;
use yura1976\rbac\components\TwoFactor;
use yura1976\rbac\RbacManager;

/** The pending second step of the login (shared by {@see TwoFactorAction} and {@see TwoFactorSetupAction}). */
trait TwoFactorTrait
{
    /** pending second step: [data, account] or null (none, expired, the account is no longer staff) */
    protected function pendingTwoFactor(int $ttl): ?array
    {
        $m = RbacManager::current();
        $pending = Yii::$app->session->get($m->getTwoFactorConfig()->pendingKey);
        if (empty($pending['uid']) || time() - (int)($pending['at'] ?? 0) > $ttl) {
            return null;
        }
        $user = $m->findIdentity((int)$pending['uid']);
        if ($user === null || !$m->isActive($user) || !$m->isStaff($user->getPrimaryKey())) {
            return null;
        }
        return [$pending, $user];
    }

    protected function twoFactorExpired(): Response
    {
        Yii::$app->session->remove(RbacManager::current()->getTwoFactorConfig()->pendingKey);
        Yii::$app->session->setFlash('warning', RbacManager::t('The time to enter the code has expired — log in again.'));
        return $this->controller->redirect($this->loginRoute);
    }

    /** login after the second step: "trust the device" — also "remember me" for the trust period, otherwise until the browser closes */
    protected function finishTwoFactor($user, bool $trust, string $note): void
    {
        $c = RbacManager::current()->getTwoFactorConfig();
        Yii::$app->session->remove($c->pendingKey);
        Yii::$app->user->login($user, $trust ? 3600 * 24 * $c->trustDays : 0);
        TwoFactor::audit($note, $user->getPrimaryKey(), 'login');
        if ($trust) {
            TwoFactor::trustDevice($user);
        }
    }
}
