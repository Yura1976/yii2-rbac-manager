<?php

use yura1976\rbac\RbacManager;

/* @var $user yii\db\ActiveRecord */

echo RbacManager::t('The admin panel password of a staff account was changed by the console command on the server (php yii staff/password).') . "\n\n";
echo RbacManager::t('Account: {email}', ['email' => $user->{RbacManager::current()->emailAttribute}]) . "\n";
echo RbacManager::t('Time: {time}', ['time' => date('Y-m-d H:i')]) . "\n";
echo RbacManager::t('The account is logged out on all devices; two-factor login stays as it was.') . "\n";
