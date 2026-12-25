<?php

/* @var $this yii\web\View */
/* @var $model yura1976\rbac\models\StaffResetCodeForm */
/* @var $email string */
/* @var $wait int seconds before the code can be sent again */
/* @var $minutes int */
/* @var $length int */

use yii\helpers\Html;
use yii\widgets\ActiveForm;
use yura1976\rbac\RbacManager;

$this->title = RbacManager::t('Password recovery');
?>
<div class="d-flex justify-content-center">
    <div class="card" style="max-width: 420px">
        <div class="card-body">
            <h5 class="card-title"><?= Html::encode($this->title) ?></h5>
            <p class="small"><?= RbacManager::t('If <b>{email}</b> is a staff address, we have sent a {n}-digit code to it. Enter the code and a new password — the code is valid for {minutes} minutes.', ['email' => Html::encode($email), 'n' => $length, 'minutes' => $minutes]) ?></p>
            <?php $form = ActiveForm::begin(['id' => 'reset-password-code-form', 'action' => ['site/reset-password-code']]); ?>
            <?= $form->field($model, 'code')->textInput(['autofocus' => true, 'inputmode' => 'numeric', 'autocomplete' => 'one-time-code', 'maxlength' => $length, 'class' => 'form-control']) ?>
            <?= $form->field($model, 'password')->passwordInput(['autocomplete' => 'new-password', 'class' => 'form-control']) ?>
            <?= $form->field($model, 'repassword')->passwordInput(['autocomplete' => 'new-password', 'class' => 'form-control']) ?>
            <?= Html::submitButton(RbacManager::t('Save the password'), ['class' => 'btn btn-primary w-100']) ?>
            <?php ActiveForm::end(); ?>
            <div class="mt-3 small d-flex justify-content-between align-items-center">
                <?= Html::beginForm(['site/resend-reset-code'], 'post', ['class' => 'm-0']) ?>
                <?= Html::submitButton($wait > 0 ? RbacManager::t('Send the code again (in {n} s)', ['n' => $wait]) : RbacManager::t('Send the code again'),
                    ['class' => 'btn btn-link btn-sm p-0', 'disabled' => $wait > 0]) ?>
                <?= Html::endForm() ?>
                <?= Html::a(RbacManager::t('Another e-mail'), ['site/request-password-reset']) ?>
            </div>
        </div>
    </div>
</div>
