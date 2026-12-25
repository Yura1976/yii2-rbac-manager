<?php

/* @var $this yii\web\View */
/* @var $model yura1976\rbac\models\StaffResetRequestForm */

use yii\helpers\Html;
use yii\widgets\ActiveForm;
use yura1976\rbac\RbacManager;

$this->title = RbacManager::t('Password recovery');
$len = RbacManager::current()->getResetCodes()->codeLength();
?>
<div class="d-flex justify-content-center">
    <div class="card" style="max-width: 420px">
        <div class="card-body">
            <h5 class="card-title"><?= Html::encode($this->title) ?></h5>
            <p class="small text-muted"><?= RbacManager::t('Enter the e-mail you use to log in to the admin panel. We will send a {n}-digit code to it to set a new password.', ['n' => $len]) ?></p>
            <?php $form = ActiveForm::begin(['id' => 'request-password-reset-form']); ?>
            <?= $form->field($model, 'email')->textInput(['autofocus' => true, 'type' => 'email', 'autocomplete' => 'username', 'class' => 'form-control']) ?>
            <?= Html::submitButton(RbacManager::t('Get the code'), ['class' => 'btn btn-primary w-100']) ?>
            <?php ActiveForm::end(); ?>
            <p class="mt-3 mb-0 small"><?= Html::a(RbacManager::t('← Back to login'), ['site/login']) ?></p>
        </div>
    </div>
</div>
