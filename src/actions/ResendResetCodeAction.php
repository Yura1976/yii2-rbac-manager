<?php

namespace yura1976\rbac\actions;

use Yii;
use yii\base\Action;
use yura1976\rbac\models\StaffResetRequestForm;
use yura1976\rbac\RbacManager;

/** "Send the code again" (POST only — add a VerbFilter rule). Route: `site/resend-reset-code`. */
class ResendResetCodeAction extends Action
{
    public $sessionKey = 'staff_pwreset';
    public $requestRoute = ['site/request-password-reset'];
    public $codeRoute = ['site/reset-password-code'];

    public function run()
    {
        $session = Yii::$app->session;
        $pending = $session->get($this->sessionKey);
        if (empty($pending['email'])) {
            return $this->controller->redirect($this->requestRoute);
        }
        if (time() - ($pending['sent_at'] ?? 0) < RbacManager::current()->getResetCodes()->resendAfter()) {
            $session->setFlash('warning', RbacManager::t('A new code can be requested a minute after the previous one.'));
        } elseif (($error = (new StaffResetRequestForm(['email' => $pending['email']]))->sendCode()) !== null) {
            $session->setFlash('warning', $error);
        } else {
            $session->set($this->sessionKey, ['email' => $pending['email'], 'fails' => 0, 'sent_at' => time()]);
            $session->setFlash('success', RbacManager::t('If this is a staff address, we have sent a new code to it. The previous code no longer works.'));
        }
        return $this->controller->redirect($this->codeRoute);
    }
}
