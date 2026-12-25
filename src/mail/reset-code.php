<?php

use yura1976\rbac\RbacManager;

/* @var $code string */
/* @var $minutes int */

echo RbacManager::t('Your code to reset the admin panel password: {code}', ['code' => $code]) . "\n\n";
echo RbacManager::t('The code is valid for {n} minutes. If you did not request it, ignore this e-mail.', ['n' => $minutes]) . "\n";
