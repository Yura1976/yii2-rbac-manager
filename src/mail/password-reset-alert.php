<?php

use yura1976\rbac\RbacManager;

/* @var $user yii\db\ActiveRecord */
/* @var $ip string|null */
/* @var $agent string|null */

echo RbacManager::t('A staff member restored the admin panel password by e-mail code.') . "\n\n";
echo RbacManager::t('Account: {email}', ['email' => $user->{RbacManager::current()->emailAttribute}]) . "\n";
echo RbacManager::t('Time: {time}', ['time' => date('Y-m-d H:i')]) . "\n";
echo 'IP: ' . ($ip ?? '—') . "\n";
echo RbacManager::t('Browser: {agent}', ['agent' => $agent ?? '—']) . "\n";
