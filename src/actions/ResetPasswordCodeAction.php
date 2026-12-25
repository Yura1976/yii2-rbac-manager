<?php

namespace yura1976\rbac\actions;

use Yii;
use yura1976\rbac\models\StaffResetCodeForm;
use yura1976\rbac\RbacManager;

/** The code from the e-mail and a new password; the page and answers are the same whether the address exists or not. Route: `site/reset-password-code`. */
class ResetPasswordCodeAction extends BaseAuthAction
{
    public $sessionKey = 'staff_pwreset';
    public $requestRoute = ['site/request-password-reset'];

    protected function defaultView(): string
    {
        return 'reset-password-code';
    }

    public function run()
    {
        if (!Yii::$app->user->isGuest) {
            return $this->controller->goHome();
        }
        $this->applyLayout();
        $session = Yii::$app->session;
        $pending = $session->get($this->sessionKey);
        if (empty($pending['email'])) {
            return $this->controller->redirect($this->requestRoute);
        }
        $model = new StaffResetCodeForm();
        if ($model->load(Yii::$app->request->post())) {
            if ($model->reset($pending) !== null) {
                $session->remove($this->sessionKey);
                $session->setFlash('success', RbacManager::t('The new password is saved. Log in with it — logins on other devices have ended.'));
                return $this->controller->redirect($this->loginRoute);
            }
            $session->set($this->sessionKey, $pending);   // counter of wrong entries for an unknown address
        }
        $model->password = $model->repassword = '';
        $codes = $this->manager()->getResetCodes();
        return $this->renderPage([
            'model' => $model,
            'email' => $pending['email'],
            'wait' => max(0, ($pending['sent_at'] ?? 0) + $codes->resendAfter() - time()),
            'minutes' => $codes->ttlMinutes(),
            'length' => $codes->codeLength(),
        ]);
    }
}
