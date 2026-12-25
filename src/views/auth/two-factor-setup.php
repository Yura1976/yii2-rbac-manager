<?php

/* @var $this yii\web\View */
/* @var $model yura1976\rbac\models\TwoFactorForm */
/* @var $email string */
/* @var $secret string */
/* @var $uri string */

use yii\helpers\Html;
use yii\widgets\ActiveForm;
use yura1976\rbac\RbacManager;

$this->title = RbacManager::t('Set up two-factor login');
?>
<div class="d-flex justify-content-center">
    <div class="card" style="max-width: 460px">
        <div class="card-body">
            <h5 class="card-title"><?= Html::encode($this->title) ?></h5>
            <p class="small text-muted"><?= Html::encode($email) ?>: <?= RbacManager::t('your role logs in with a code from an app on the phone. It is set up once.') ?></p>
            <?= $this->render('_two-factor-qr', ['secret' => $secret, 'uri' => $uri]) ?>
            <?php $form = ActiveForm::begin(['id' => 'two-factor-setup-form']); ?>
            <?= $form->field($model, 'code')->textInput(['autofocus' => true, 'autocomplete' => 'one-time-code', 'inputmode' => 'numeric', 'maxlength' => 20, 'class' => 'form-control'])->label(RbacManager::t('Code from the app')) ?>
            <?= $form->field($model, 'trust')->checkbox()->hint(RbacManager::t('Do not tick on someone else\'s computer.')) ?>
            <?= Html::submitButton(RbacManager::t('Enable and log in'), ['class' => 'btn btn-primary w-100']) ?>
            <?php ActiveForm::end(); ?>
            <p class="mt-3 mb-0 small"><?= Html::a(RbacManager::t('← Back to login'), ['site/login']) ?></p>
        </div>
    </div>
</div>
