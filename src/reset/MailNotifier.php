<?php

namespace yura1976\rbac\reset;

use Yii;
use yii\base\BaseObject;
use yura1976\rbac\RbacManager;

/** Notifications by the `mailer` component with the package views (`@yura1976/rbac/mail` or {@see $viewPath}). */
class MailNotifier extends BaseObject implements NotifierInterface, SecurityNotifierInterface
{
    /** @var string|array|null sender; null — params `senderEmail`, `supportEmail` or `adminEmail` */
    public $from;
    /** @var string path of the mail views (text views `password-changed`, `password-reset-alert`, `two-factor-roles-changed`) */
    public $viewPath;
    /** @var bool send "password changed" to the user */
    public $notifyPasswordChanged = true;
    /** @var bool alert superadmins about resets by code */
    public $notifyReset = true;

    public function passwordChanged($user, string $context): void
    {
        if ($this->notifyPasswordChanged) {
            $this->send('password-changed', $user->{RbacManager::current()->emailAttribute}, ['user' => $user, 'context' => $context],
                RbacManager::t('The admin panel password was changed'));
        }
    }

    public function passwordResetAlert($user, array $emails): void
    {
        if (!$this->notifyReset) {
            return;
        }
        $req = Yii::$app->request;
        $vars = ['user' => $user, 'ip' => $req instanceof \yii\web\Request ? $req->userIP : null, 'agent' => $req instanceof \yii\web\Request ? $req->userAgent : null];
        foreach ($emails as $email) {
            $this->send('password-reset-alert', $email, $vars, RbacManager::t('A staff member restored the password by e-mail code'));
        }
    }

    public function twoFactorRolesChanged(array $before, array $after, string $by, array $emails): void
    {
        $req = Yii::$app->request;
        $vars = ['before' => $before, 'after' => $after, 'by' => $by, 'ip' => $req instanceof \yii\web\Request ? $req->userIP : null];
        foreach ($emails as $email) {
            $this->send('two-factor-roles-changed', $email, $vars, RbacManager::t('Two-factor login: the list of roles was changed'));
        }
    }

    public function passwordSetByConsole($user, array $emails): void
    {
        foreach ($emails as $email) {
            $this->send('password-console-alert', $email, ['user' => $user], RbacManager::t('A staff password was changed by the console command'));
        }
    }

    protected function sender()
    {
        $p = Yii::$app->params;
        $email = $this->from ?? ($p['senderEmail'] ?? $p['supportEmail'] ?? $p['adminEmail'] ?? null);
        return is_string($email) ? [$email => Yii::$app->name] : $email;
    }

    protected function send(string $view, string $to, array $vars, string $subject): void
    {
        try {
            $mailer = Yii::$app->mailer;
            $saved = [$mailer->viewPath, $mailer->htmlLayout, $mailer->textLayout];
            $mailer->viewPath = $this->viewPath ?? dirname(__DIR__) . '/mail';
            if ($this->viewPath === null) {
                // the package views are plain text without the layouts of the application
                $mailer->htmlLayout = $mailer->textLayout = false;
            }
            try {
                $message = $mailer->compose(['text' => $view], $vars);
            } finally {
                [$mailer->viewPath, $mailer->htmlLayout, $mailer->textLayout] = $saved;
            }
            $message->setTo($to)->setSubject($subject);
            if (($from = $this->sender()) !== null) {
                $message->setFrom($from);
            }
            $message->send();
        } catch (\Throwable $e) {
            Yii::error('rbac mail ' . $view . ': ' . $e->getMessage(), __METHOD__);
        }
    }
}
