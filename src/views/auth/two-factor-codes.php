<?php

/* @var $this yii\web\View */
/* @var $codes string[] */

use yii\helpers\Html;
use yura1976\rbac\RbacManager;

$this->title = RbacManager::t('Backup codes');
?>
<div class="d-flex justify-content-center">
    <div class="card" style="max-width: 460px">
        <div class="card-body">
            <h5 class="card-title"><?= RbacManager::t('Two-factor login is enabled') ?></h5>
            <?= $this->render('_two-factor-codes-list', ['codes' => $codes]) ?>
            <?= Html::a(RbacManager::t('Continue'), ['site/index'], ['class' => 'btn btn-primary w-100']) ?>
        </div>
    </div>
</div>
