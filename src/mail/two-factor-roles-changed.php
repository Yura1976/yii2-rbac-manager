<?php

use yura1976\rbac\RbacManager;

/* @var $before string[] */
/* @var $after string[] */
/* @var $by string */
/* @var $ip string|null */

$none = RbacManager::t('nobody');
echo RbacManager::t('The list of roles that must use two-factor login to the admin panel was changed.') . "\n\n";
echo RbacManager::t('Was: {roles}', ['roles' => $before ? implode(', ', $before) : $none]) . "\n";
echo RbacManager::t('Now: {roles}', ['roles' => $after ? implode(', ', $after) : $none]) . "\n\n";
echo RbacManager::t('Changed by: {email}', ['email' => $by]) . "\n";
echo RbacManager::t('Time: {time}', ['time' => date('Y-m-d H:i')]) . "\n";
echo 'IP: ' . ($ip ?? '—') . "\n";
