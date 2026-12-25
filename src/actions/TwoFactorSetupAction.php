<?php

namespace yura1976\rbac\actions;

use Yii;
use yura1976\rbac\components\TwoFactor;
use yura1976\rbac\helpers\Totp;
use yura1976\rbac\models\TwoFactorForm;
use yura1976\rbac\RbacManager;

/**
 * 2FA setup at login: QR code for the app, confirmation by a code, backup codes — once.
 * The secret before confirmation is only in the session. Route: `site/two-factor-setup`.
 */
class TwoFactorSetupAction extends BaseAuthAction
{
    use TwoFactorTrait;

    /** @var string|array route of the code step */
    public $codeRoute = ['site/two-factor'];
    /** @var string|null view of the backup codes page */
    public $codesView;

    protected function defaultView(): string
    {
        return 'two-factor-setup';
    }

    public function run()
    {
        if (!Yii::$app->user->isGuest) {
            return $this->controller->goHome();
        }
        $this->applyLayout();
        $m = $this->manager();
        $c = $m->getTwoFactorConfig();
        if (($p = $this->pendingTwoFactor($c->setupTtl)) === null) {
            return $this->twoFactorExpired();
        }
        [$pending, $user] = $p;
        $id = $user->getPrimaryKey();
        $email = $user->{$m->emailAttribute};
        if (TwoFactor::enabled($id)) {
            return $this->controller->redirect($this->codeRoute);
        }
        if (empty($pending['secret'])) {
            $pending['secret'] = Totp::newSecret();
            Yii::$app->session->set($c->pendingKey, $pending);
        }
        $model = new TwoFactorForm();
        if ($model->load(Yii::$app->request->post()) && $model->validate()) {
            $step = Totp::verify($pending['secret'], (string)$model->code);
            if ($step !== null) {
                $codes = TwoFactor::enable($id, $pending['secret'], $step);
                $this->finishTwoFactor($user, (bool)$model->trust, RbacManager::t('2FA: enabled, login by a code from the app'));
                return $this->controller->render($this->codesView ?? '@yura1976/rbac/views/auth/two-factor-codes', ['codes' => $codes, 'first' => true]);
            }
            $pending['fails'] = (int)($pending['fails'] ?? 0) + 1;
            if ($pending['fails'] >= $c->maxFails) {
                TwoFactor::audit(RbacManager::t('2FA: setup — {n} wrong codes, login cancelled', ['n' => $c->maxFails]), $id, 'login_failed');
                Yii::$app->session->remove($c->pendingKey);
                Yii::$app->session->setFlash('error', RbacManager::t('Wrong code {n} times — log in again and set up the app again.', ['n' => $c->maxFails]));
                return $this->controller->redirect($this->loginRoute);
            }
            Yii::$app->session->set($c->pendingKey, $pending);
            $model->addError('code', RbacManager::t('Wrong code. Check the time on the phone and enter the code the app shows now.'));
        }
        $model->code = '';
        return $this->renderPage([
            'model' => $model,
            'email' => $email,
            'secret' => $pending['secret'],
            'uri' => Totp::uri($pending['secret'], $email, $c->getIssuer()),
        ]);
    }
}
