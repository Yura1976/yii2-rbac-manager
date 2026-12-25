<?php

namespace yura1976\rbac\reset;

/** Notifications of the staff module. Implement to use your own e-mail templates. */
interface NotifierInterface
{
    /**
     * The password of a staff account was changed.
     * @param \yii\db\ActiveRecord $user
     * @param string $context staff | self | reset | console (1.1)
     */
    public function passwordChanged($user, string $context): void;

    /**
     * A staff member restored the password by e-mail code — alert the superadmins.
     * @param \yii\db\ActiveRecord $user
     * @param string[] $emails superadmin e-mails (without the user)
     */
    public function passwordResetAlert($user, array $emails): void;
}
