<?php

/* @var $this yii\web\View */
/* @var $codes string[] */

use yii\helpers\Html;
use yura1976\rbac\RbacManager;

$this->title = RbacManager::t('Backup codes');
$this->params['breadcrumbs'][] = ['label' => RbacManager::t('Two-factor login'), 'url' => ['two-factor']];
$this->params['breadcrumbs'][] = $this->title;
?>
<div style="max-width: 480px">
    <h2><?= Html::encode($this->title) ?></h2>
    <p class="text-muted"><?= RbacManager::t('The previous backup codes no longer work.') ?></p>
    <?= $this->render('@yura1976/rbac/views/auth/_two-factor-codes-list', ['codes' => $codes]) ?>
    <?= Html::a(RbacManager::t('Done'), ['two-factor'], ['class' => 'btn btn-primary']) ?>
</div>
