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
 *   php yii staff/password <e-mail or id>   (1.1: emergency password change without e-mail; asks the password twice, hidden)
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

    /**
     * Emergency password change of a staff member or superadmin without e-mail (1.1). The password is asked twice
     * without echo — never as an argument (it would stay in the shell history and the process list). The account is
     * logged out everywhere (new auth key), trusted 2FA devices are forgotten, 2FA itself stays. The action log gets
     * the change (password hash and auth key — hidden), the superadmins get an e-mail.
     * Example: php yii staff/password admin@example.com
     */
    public function actionPassword($who)
    {
        $m = RbacManager::current();
        $user = $m->findUserByLogin($who);
        if ($user === null) {
            $this->stderr(RbacManager::t('User not found: {who}', ['who' => $who]) . "\n");
            return ExitCode::DATAERR;
        }
        if (!$this->isInteractive()) {
            $this->stderr(RbacManager::t('The password is entered only in a terminal (no TTY now). Run it in an interactive shell: php yii staff/password {who} — the password is asked twice and not shown; it is not accepted as an argument.', ['who' => $who]) . "\n");
            return ExitCode::USAGE;
        }
        $email = (string)$user->{$m->emailAttribute};
        $this->stdout(RbacManager::t('Account: {email}', ['email' => $email]) . "\n");
        $min = $m->passwordMinLength;
        $p1 = $this->readSecret(RbacManager::t('New password (at least {n} characters): ', ['n' => $min]));
        $p2 = $this->readSecret(RbacManager::t('New password again: '));
        if ($p1 === null || $p2 === null || $p1 === '') {
            $this->stderr(RbacManager::t('No password entered — nothing changed.') . "\n");
            return ExitCode::DATAERR;
        }
        if (mb_strlen($p1) < $min) {
            $this->stderr(RbacManager::t('The password is shorter than {n} characters — nothing changed.', ['n' => $min]) . "\n");
            return ExitCode::DATAERR;
        }
        if (!hash_equals($p1, $p2)) {
            $this->stderr(RbacManager::t('Passwords do not match.') . ' ' . RbacManager::t('Nothing changed.') . "\n");
            return ExitCode::DATAERR;
        }
        $id = (int)$user->getPrimaryKey();
        $m->setPassword($user, $p1, 'console');
        if (!$user->save(false)) {
            $this->stderr(RbacManager::t('The account was not saved.') . "\n");
            return ExitCode::SOFTWARE;
        }
        // as after a usual password change: other sessions end (new auth key), trusted devices are not trusted any more
        $c = $m->getTwoFactorConfig();
        $devices = 0;
        try {
            $devices = Yii::$app->db->createCommand()->delete($c->deviceTable, ['user_id' => $id])->execute();
        } catch (\Throwable $e) {
            Yii::warning('rbac: trusted devices: ' . $e->getMessage(), __METHOD__);
        }
        $m->audit('password_reset', RbacManager::t('console: password of {email} (id {id}) changed by the command staff/password; trusted devices forgotten: {n}', ['email' => $email, 'id' => $id, 'n' => $devices]));
        $m->getNotifier()->passwordChanged($user, 'console');
        $emails = $m->superadminEmails();
        if ($emails) {
            try {
                $m->getSecurityNotifier()->passwordSetByConsole($user, $emails);
            } catch (\Throwable $e) {
                Yii::error('rbac: console password notification: ' . $e->getMessage(), __METHOD__);
            }
        }
        $this->stdout(RbacManager::t('Password changed: {email} (id {id}). The account is logged out on all devices; two-factor login stays as it was.', ['email' => $email, 'id' => $id]) . "\n");
        return ExitCode::OK;
    }

    /** is STDIN a terminal (tests override it) */
    protected function isInteractive(): bool
    {
        if (!defined('STDIN')) {
            return false;
        }
        if (function_exists('stream_isatty')) {
            return @stream_isatty(STDIN);
        }
        return function_exists('posix_isatty') && @posix_isatty(STDIN);
    }

    /** read a line without echo (tests override it); null — end of input */
    protected function readSecret(string $prompt): ?string
    {
        $this->stdout($prompt);
        $stty = DIRECTORY_SEPARATOR === '/' ? trim((string)@shell_exec('stty -g 2>/dev/null')) : '';
        if ($stty !== '') {
            @shell_exec('stty -echo 2>/dev/null');
        }
        try {
            $line = fgets(STDIN);
        } finally {
            if ($stty !== '') {
                @shell_exec('stty ' . escapeshellarg($stty) . ' 2>/dev/null');
            }
            $this->stdout("\n");
        }
        return $line === false ? null : rtrim($line, "\r\n");
    }
}
