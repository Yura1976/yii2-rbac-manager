<?php

namespace yura1976\rbac\reset;

/**
 * 1.1: notifications of the page «Security». A notifier that does not implement it — the default {@see MailNotifier} sends them.
 */
interface SecurityNotifierInterface
{
    /**
     * The roles that must use 2FA were changed — alert all superadmins.
     * @param string[] $before role titles before
     * @param string[] $after role titles after
     * @param string $by e-mail of the superadmin who changed it
     * @param string[] $emails superadmin e-mails
     */
    public function twoFactorRolesChanged(array $before, array $after, string $by, array $emails): void;

    /**
     * The password of a staff account was set by the console command `staff/password` — alert all superadmins.
     * @param \yii\db\ActiveRecord $user
     * @param string[] $emails superadmin e-mails
     */
    public function passwordSetByConsole($user, array $emails): void;
}
