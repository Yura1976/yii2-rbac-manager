<?php

use yura1976\rbac\RbacManager;

/* @var $user yii\db\ActiveRecord */
/* @var $context string staff | self | reset | console */

$how = [
    'staff' => RbacManager::t('by the superadministrator'),
    'self' => RbacManager::t('in the admin panel (own password)'),
    'reset' => RbacManager::t('by e-mail code'),
    'console' => RbacManager::t('by the command on the server'),
][$context] ?? $context;
echo RbacManager::t('The password of your admin panel account was changed ({how}).', ['how' => $how]) . "\n";
echo RbacManager::t('Sessions on other devices have ended. If it was not you, contact the administrator.') . "\n";
