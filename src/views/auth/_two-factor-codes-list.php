<?php

/* @var $codes string[] */

use yii\helpers\Html;
use yura1976\rbac\RbacManager;
?>
<div class="alert alert-warning small">
    <?= RbacManager::t('<b>Save the backup codes now</b> — in a password manager or print them. They will not be shown again. Each code works once: use it to log in when the phone is not at hand.') ?>
</div>
<pre class="border rounded p-3 text-center user-select-all" style="font-size: 1.1rem; line-height: 1.8"><?= Html::encode(implode("\n", $codes)) ?></pre>
