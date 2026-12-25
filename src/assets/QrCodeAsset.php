<?php

namespace yura1976\rbac\assets;

use yii\web\AssetBundle;

/** qrcode-generator (MIT, Kazuhiko Arase): the 2FA QR code is drawn in the browser, the secret is not sent anywhere. */
class QrCodeAsset extends AssetBundle
{
    public $sourcePath = __DIR__ . '/qrcode';
    public $js = ['qrcode.min.js'];
}
