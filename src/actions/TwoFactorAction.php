<?php

namespace yura1976\rbac\actions;

use Yii;
use yura1976\rbac\components\TwoFactor;
use yura1976\rbac\models\TwoFactorForm;
use yura1976\rbac\RbacManager;

/** Second step of the login: a code from the app or a backup code. Route: `site/two-factor`. */
class TwoFactorAction extends BaseAuthAction
{
    use TwoFactorTrait;

    /** @var string|array route of the setup step */
    public $setupRoute = ['site/two-factor-setup'];

    protected function defaultView(): string
    {
        return 'two-factor';
    }

    public function run()
    {
        if (!Yii::$app->user->isGuest) {
            return $this->controller->goHome();
        }
        $this->applyLayout();
        $c = $this->manager()->getTwoFactorConfig();
        if (($p = $this->pendingTwoFactor($c->pendingTtl)) === null) {
            return $this->twoFactorExpired();
        }
        [, $user] = $p;
        $id = $user->getPrimaryKey();
        if (!TwoFactor::enabled($id)) {
            return $this->controller->redirect($this->setupRoute);
        }
        $model = new TwoFactorForm();
        if ($model->load(Yii::$app->request->post()) && $model->validate()) {
            [$method, $error] = TwoFactor::check($id, (string)$model->code);
            if ($method !== null) {
                $this->finishTwoFactor($user, (bool)$model->trust, $method === 'backup'
                    ? RbacManager::t('2FA: login by a backup code ({n} left)', ['n' => TwoFactor::backupLeft($id)])
                    : RbacManager::t('2FA: login by a code from the app'));
                if ($method === 'backup') {
                    Yii::$app->session->setFlash('warning', RbacManager::t('You logged in with a backup code — it no longer works. Codes left: {n}. New codes — on the page «Two-factor login».', ['n' => TwoFactor::backupLeft($id)]));
                }
                return $this->controller->goBack();
            }
            $model->addError('code', $error);
        }
        $model->code = '';
        return $this->renderPage(['model' => $model, 'email' => $user->{$this->manager()->emailAttribute}]);
    }
}
