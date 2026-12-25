<?php

namespace yura1976\rbac\controllers;

use Yii;
use yii\data\ArrayDataProvider;
use yii\db\Query;
use yii\filters\VerbFilter;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yura1976\audit\Audit;
use yura1976\rbac\components\TwoFactor;
use yura1976\rbac\helpers\Totp;
use yura1976\rbac\models\PasswordForm;
use yura1976\rbac\models\StaffForm;
use yura1976\rbac\models\TwoFactorForm;
use yura1976\rbac\RbacManager;

/**
 * Staff: accounts with access to the admin panel — one per person, roles are assigned by the superadmin.
 * Access — by the routes of {@see RbacManager}: everything except "My password" and "Two-factor login" — superadmin only.
 * Recommended mapping: `'staff' => ['!', ['password' => ['*', 'edit'], 'disable' => 'edit', 'two-factor' => ['*', 'edit'], 'reset-two-factor' => 'edit']]`.
 */
class StaffController extends Controller
{
    use ViewPathTrait;

    public function behaviors()
    {
        return ['verbs' => ['class' => VerbFilter::class, 'actions' => ['disable' => ['POST'], 'reset-two-factor' => ['POST']]]];
    }

    public function actionIndex()
    {
        $m = RbacManager::current();
        $class = $m->userClass;
        $ids = StaffForm::staffIds();
        $users = $ids ? $class::find()->where(['id' => $ids])->orderBy([$m->emailAttribute => SORT_ASC])->all() : [];
        $last = [];
        $audit = Audit::instance();
        if ($ids && $audit !== null) {
            $last = (new Query())->select(['user_id', 'at' => 'MAX(created_at)'])->from($audit->eventTable)
                ->where(['user_id' => $ids, 'kind' => 'login'])->groupBy('user_id')->indexBy('user_id')->column();
        }
        return $this->render('index', [
            'dataProvider' => new ArrayDataProvider(['allModels' => $users, 'pagination' => false]),
            'lastLogin' => $last,
        ]);
    }

    public function actionCreate()
    {
        $model = new StaffForm();
        if ($model->load(Yii::$app->request->post())) {
            $existed = RbacManager::current()->findUserByLogin(trim((string)$model->email)) !== null;
            if ($model->save()) {
                Yii::$app->session->setFlash('success', $existed
                    ? RbacManager::t('An account with this e-mail already existed — the roles were assigned to it.')
                    : RbacManager::t('Staff member added. Give them the e-mail and password in person; they can change the password via the link with their e-mail at the top of the admin panel.'));
                return $this->redirect(['index']);
            }
        }
        return $this->render('form', ['model' => $model]);
    }

    public function actionUpdate($id)
    {
        $model = StaffForm::fromUser($this->findUser($id));
        if ($model->load(Yii::$app->request->post()) && $model->save()) {
            Yii::$app->session->setFlash('success', RbacManager::t('Saved.'));
            return $this->redirect(['index']);
        }
        $model->password = '';
        return $this->render('form', ['model' => $model]);
    }

    /** close the access to the admin panel: revoke the staff roles */
    public function actionDisable($id)
    {
        $user = $this->findUser($id);
        $error = StaffForm::disable((int)$user->getPrimaryKey());
        Yii::$app->session->setFlash($error ? 'error' : 'success', $error ?: RbacManager::t('Access to the admin panel for {email} is closed.', ['email' => $this->email($user)]));
        return $this->redirect(['index']);
    }

    /** own password — any staff member */
    public function actionPassword()
    {
        $model = new PasswordForm(['user' => $this->findUser(Yii::$app->user->id)]);
        if ($model->load(Yii::$app->request->post()) && $model->save()) {
            Yii::$app->session->setFlash('success', RbacManager::t('Password changed.'));
            return $this->redirect(['site/index']);
        }
        return $this->render('password', ['model' => $model]);
    }

    /**
     * Own two-factor login page: status, setup, new backup codes by the current code, "Forget all trusted devices";
     * 1.1: voluntary 2FA — set up when the roles do not require it, «ask the code at login», disable by the current code.
     */
    public function actionTwoFactor()
    {
        $m = RbacManager::current();
        $c = $m->getTwoFactorConfig();
        $user = $this->findUser(Yii::$app->user->id);
        $id = (int)$user->getPrimaryKey();
        $session = Yii::$app->session;
        $model = new TwoFactorForm();
        $do = (string)Yii::$app->request->post('do', '');
        $enabled = TwoFactor::enabled($id);
        if (Yii::$app->request->isPost && $do === 'forget' && $enabled) {
            $n = TwoFactor::forgetDevices($id);
            $session->setFlash('success', RbacManager::t('Trusted devices forgotten: {n}. The code will be needed at the next login on them.', ['n' => $n]));
            return $this->redirect(['two-factor']);
        }
        $required = TwoFactor::required($id);
        // 1.1: voluntary 2FA — the code is asked at login although the roles do not require it
        if (Yii::$app->request->isPost && $do === 'ask' && $enabled && !$required) {
            TwoFactor::setVoluntary($id, true);
            $session->setFlash('success', RbacManager::t('The code will be asked at every login.'));
            return $this->redirect(['two-factor']);
        }
        // 1.1: disable 2FA (only when the roles do not require it) — by the current code from the app or a backup code
        if ($do === 'disable' && $enabled && $model->load(Yii::$app->request->post()) && $model->validate()) {
            if ($required) {
                $model->addError('code', RbacManager::t('Two-factor login is required for your role — it cannot be disabled.'));
            } else {
                [$method, $error] = TwoFactor::check($id, (string)$model->code, true);
                if ($method !== null) {
                    TwoFactor::disable($id);
                    $session->setFlash('success', RbacManager::t('Two-factor login is disabled.'));
                    return $this->redirect(['two-factor']);
                }
                $model->addError('code', $error);
            }
        }
        if ($do === 'codes' && $enabled && $model->load(Yii::$app->request->post()) && $model->validate()) {
            [$method, $error] = TwoFactor::check($id, (string)$model->code, false);
            if ($method === 'totp') {
                return $this->render('two-factor-codes', ['codes' => TwoFactor::newBackupCodes($id)]);
            }
            $model->addError('code', $error);
        }
        if ($do === 'setup' && !$enabled && ($secret = $session->get($c->setupKey)) && $model->load(Yii::$app->request->post()) && $model->validate()) {
            $step = Totp::verify($secret, (string)$model->code);
            if ($step !== null) {
                $session->remove($c->setupKey);
                return $this->render('two-factor-codes', ['codes' => TwoFactor::enable($id, $secret, $step)]);
            }
            $model->addError('code', RbacManager::t('Wrong code. Check the time on the phone and enter the code the app shows now.'));
        }
        $secret = null;
        if (!$enabled) {
            $secret = $session->get($c->setupKey) ?: Totp::newSecret();
            $session->set($c->setupKey, $secret);
        }
        $model->code = '';
        $row = TwoFactor::row($id);
        return $this->render('two-factor', [
            'model' => $model,
            'user' => $user,
            'required' => $required,
            'voluntary' => TwoFactor::isVoluntary($row),
            'do' => $do,
            'row' => $row,
            'backupLeft' => $row ? TwoFactor::backupLeft($id) : 0,
            'devices' => $row ? TwoFactor::devices($id) : [],
            'secret' => $secret,
            'uri' => $secret ? Totp::uri($secret, $this->email($user), $c->getIssuer()) : null,
        ]);
    }

    /** reset 2FA of another account (lost phone): set it up again at the next login */
    public function actionResetTwoFactor($id)
    {
        $user = $this->findUser($id);
        if ((int)$user->getPrimaryKey() === (int)Yii::$app->user->id) {
            Yii::$app->session->setFlash('error', RbacManager::t('You cannot reset your own 2FA here — only by the console command on the server: php yii staff/reset-2fa <e-mail>.'));
        } else {
            TwoFactor::reset($user->getPrimaryKey(), RbacManager::t('superadmin {email}', ['email' => $this->email(Yii::$app->user->identity)]));
            Yii::$app->session->setFlash('success', RbacManager::t('2FA for {email} is reset: they will set up the app again at the next login.', ['email' => $this->email($user)]));
        }
        return $this->redirect(['index']);
    }

    private function email($user): string
    {
        return (string)$user->{RbacManager::current()->emailAttribute};
    }

    protected function findUser($id)
    {
        $user = RbacManager::current()->findUser($id);
        if ($user === null) {
            throw new NotFoundHttpException(RbacManager::t('User not found.'));
        }
        return $user;
    }
}
