<?php

/*
 * Tests run with the package's own vendor (composer install) or with the vendor of an application:
 * YII2_AUTOLOAD=/path/to/app/vendor/autoload.php AUDIT_SRC=/path/to/yii2-audit/src vendor/bin/phpunit
 */
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
defined('YII_ENABLE_ERROR_HANDLER') or define('YII_ENABLE_ERROR_HANDLER', false);
defined('YII_DEBUG') or define('YII_DEBUG', true);
defined('YII_ENV') or define('YII_ENV', 'test');

$autoload = getenv('YII2_AUTOLOAD') ?: __DIR__ . '/../vendor/autoload.php';
$loader = require $autoload;
$loader->addPsr4('yura1976\\rbac\\', __DIR__ . '/../src', true);
$loader->addPsr4('yura1976\\rbac\\tests\\', __DIR__, true);
if (getenv('AUDIT_SRC')) {
    $loader->addPsr4('yura1976\\audit\\', getenv('AUDIT_SRC'), true);
}
require_once dirname($autoload) . '/yiisoft/yii2/Yii.php';
Yii::setAlias('@yura1976/rbac', dirname(__DIR__) . '/src');
