<?php

namespace yura1976\rbac\actions;

use Yii;
use yura1976\rbac\models\StaffResetCodeForm;
use yura1976\rbac\models\StaffResetRequestForm;
use yura1976\rbac\RbacManager;

/** "Forgot password?": e-mail → a code to the staff mailbox (only accounts with access to the admin panel). Route: `site/request-password-reset`. */
class RequestPasswordResetAction extends BaseAuthAction
{
    /** @var string session key of the pending reset */
    public $sessionKey = 'staff_pwreset';
    /** @var string|array route of the code page */
    public $codeRoute = ['site/reset-password-code'];

    protected function defaultView(): string
    {
        return 'request-password-reset';
    }

    public function run()
    {
        if (!Yii::$app->user->isGuest) {
            return $this->controller->goHome();
        }
        $this->applyLayout();
        $model = new StaffResetRequestForm();
        if ($model->load(Yii::$app->request->post()) && $model->validate()) {
            if (($error = $model->sendCode()) === null) {
                $staff = StaffResetRequestForm::findStaff($model->email);
                StaffResetCodeForm::audit(RbacManager::t('password reset code requested: {email}', ['email' => mb_substr($model->email, 0, 100)])
                    . ($staff === null ? ' ' . RbacManager::t('(not among staff — no code sent)') : ''), $staff ? $staff->getPrimaryKey() : null);
                Yii::$app->session->set($this->sessionKey, ['email' => $model->email, 'fails' => 0, 'sent_at' => time()]);
                return $this->controller->redirect($this->codeRoute);
            }
            $model->addError('email', $error);
        }
        return $this->renderPage(['model' => $model]);
    }
}
