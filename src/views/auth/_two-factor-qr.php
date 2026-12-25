<?php

/* @var $this yii\web\View */
/* @var $secret string */
/* @var $uri string otpauth:// */

use yii\helpers\Html;
use yii\helpers\Json;
use yura1976\rbac\assets\QrCodeAsset;
use yura1976\rbac\RbacManager;

QrCodeAsset::register($this);
$this->registerJs('(function(){var q=qrcode(0,"M");q.addData(' . Json::htmlEncode($uri) . ');q.make();'
    . 'document.getElementById("two-factor-qr").innerHTML=q.createSvgTag({cellSize:5,margin:2,scalable:true});})();');
?>
<ol class="small ps-3">
    <li><?= RbacManager::t('Install an authenticator app on your phone (any app with TOTP codes).') ?></li>
    <li><?= RbacManager::t('Add an account in the app and scan the QR code. If you cannot scan it, enter the key manually.') ?></li>
    <li><?= RbacManager::t('Enter the 6 digits the app shows.') ?></li>
</ol>
<div id="two-factor-qr" class="mx-auto mb-2" style="width: 210px; height: 210px; background: #fff"></div>
<p class="small text-center mb-3"><?= RbacManager::t('Key') ?>: <code class="user-select-all" style="word-break: break-all"><?= Html::encode(trim(chunk_split($secret, 4, ' '))) ?></code></p>
