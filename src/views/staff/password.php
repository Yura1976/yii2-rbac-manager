<?php

use yii\helpers\Html;
use yii\widgets\ActiveForm;
use yura1976\rbac\RbacManager;

/* @var $this yii\web\View */
/* @var $model yura1976\rbac\models\PasswordForm */

$this->title = RbacManager::t('My password');
$this->params['breadcrumbs'][] = $this->title;
?>
<div class="staff-password" style="max-width: 480px">
    <h2><?= Html::encode($this->title) ?></h2>
    <p class="text-muted"><?= Html::encode(Yii::$app->user->identity->{RbacManager::current()->emailAttribute}) ?></p>
    <?php $form = ActiveForm::begin(); ?>
    <?= $form->field($model, 'current')->passwordInput(['autocomplete' => 'current-password', 'class' => 'form-control']) ?>
    <?= $form->field($model, 'password')->passwordInput(['autocomplete' => 'new-password', 'class' => 'form-control']) ?>
    <?= $form->field($model, 'repeat')->passwordInput(['autocomplete' => 'new-password', 'class' => 'form-control']) ?>
    <?= Html::submitButton(RbacManager::t('Change password'), ['class' => 'btn btn-primary']) ?>
    <?php ActiveForm::end(); ?>
</div>
