<?php

namespace yura1976\rbac\console;

use Yii;
use yii\console\Controller;
use yii\console\ExitCode;
use yii\db\Query;
use yura1976\audit\Audit;
use yura1976\rbac\components\TwoFactor;
use yura1976\rbac\RbacManager;

/**
 * Staff from the console: assign the first superadministrator, reset 2FA, list roles.
 *   php yii staff/superadmin <e-mail or id>
 *   php yii staff/reset-2fa <e-mail or id>
 *   php yii staff/list
 */
class StaffController extends Controller
{
    public function actionSuperadmin($who)
    {
        $m = RbacManager::current();
        $user = $m->findUserByLogin($who);
        if ($user === null) {
            $this->stderr(RbacManager::t('User not found: {who}', ['who' => $who]) . "\n");
            return ExitCode::DATAERR;
        }
        $id = $user->getPrimaryKey();
        $email = $user->{$m->emailAttribute};
        $auth = Yii::$app->authManager;
        if ($auth->getAssignment($m->superadminRole, $id)) {
            $this->stdout(RbacManager::t('Already a superadministrator: {email} (id {id})', ['email' => $email, 'id' => $id]) . "\n");
            return ExitCode::OK;
        }
        $auth->assign($auth->getRole($m->superadminRole), $id);
        $audit = Audit::instance();
        if ($audit !== null) {
            $audit->log('rbac', RbacManager::t('console: superadministrator — {email} (id {id})', ['email' => $email, 'id' => $id]));
            $audit->change('auth_assignment', $id, 'insert', ['item_name' => [null, $m->superadminRole]]);
        }
        $this->stdout(RbacManager::t('Superadministrator: {email} (id {id})', ['email' => $email, 'id' => $id]) . "\n");
        return ExitCode::OK;
    }

    /**
     * Reset 2FA (lost phone and backup codes): set up the app again at the next login.
     * The account is logged out everywhere. Example: php yii staff/reset-2fa admin@example.com
     */
    public function actionReset2fa($who)
    {
        $m = RbacManager::current();
        $user = $m->findUserByLogin($who);
        if ($user === null) {
            $this->stderr(RbacManager::t('User not found: {who}', ['who' => $who]) . "\n");
            return ExitCode::DATAERR;
        }
        $id = $user->getPrimaryKey();
        $had = (new Query())->from($m->getTwoFactorConfig()->table)->where(['user_id' => $id])->exists();
        TwoFactor::reset($id, RbacManager::t('console'));
        $this->stdout(($had ? RbacManager::t('2FA reset') : RbacManager::t('2FA was not enabled — backup codes and trusted devices are reset'))
            . ': ' . RbacManager::t('{email} (id {id}). Set up the app again at the next login.', ['email' => $user->{$m->emailAttribute}, 'id' => $id]) . "\n");
        return ExitCode::OK;
    }

    public function actionList()
    {
        $m = RbacManager::current();
        $auth = Yii::$app->authManager;
        $class = $m->userClass;
        $roles = method_exists($auth, 'getStaffRoles') ? array_keys($auth->getStaffRoles()) : [];
        foreach (array_merge([$m->superadminRole], $roles) as $name) {
            $ids = $auth->getUserIdsByRole($name);
            $emails = $ids ? $class::find()->select($m->emailAttribute)->where(['id' => $ids])->column() : [];
            $this->stdout(str_pad($name, 28) . count($ids) . '  ' . implode(', ', $emails) . "\n");
        }
        return ExitCode::OK;
    }
}
