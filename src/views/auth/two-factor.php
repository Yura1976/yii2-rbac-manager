<?php

/* @var $this yii\web\View */
/* @var $model yura1976\rbac\models\TwoFactorForm */
/* @var $email string */

use yii\helpers\Html;
use yii\widgets\ActiveForm;
use yura1976\rbac\RbacManager;

$this->title = RbacManager::t('Confirmation code');
?>
<div class="d-flex justify-content-center">
    <div class="card" style="max-width: 420px">
        <div class="card-body">
            <h5 class="card-title"><?= Html::encode($this->title) ?></h5>
            <p class="small text-muted"><?= Html::encode($email) ?>: <?= RbacManager::t('enter the 6 digits from the authenticator app. No phone at hand — use one of the backup codes.') ?></p>
            <?php $form = ActiveForm::begin(['id' => 'two-factor-form']); ?>
            <?= $form->field($model, 'code')->textInput(['autofocus' => true, 'autocomplete' => 'one-time-code', 'inputmode' => 'text', 'maxlength' => 20, 'class' => 'form-control']) ?>
            <?= $form->field($model, 'trust')->checkbox()->hint(RbacManager::t('Do not tick on someone else\'s computer.')) ?>
            <?= Html::submitButton(RbacManager::t('Log in'), ['class' => 'btn btn-primary w-100']) ?>
            <?php ActiveForm::end(); ?>
            <p class="mt-3 mb-0 small"><?= Html::a(RbacManager::t('← Back to login'), ['site/login']) ?></p>
        </div>
    </div>
</div>
