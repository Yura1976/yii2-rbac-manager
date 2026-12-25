<?php

use yii\helpers\Html;
use yii\widgets\ActiveForm;
use yura1976\rbac\models\StaffForm;
use yura1976\rbac\RbacManager;

/* @var $this yii\web\View */
/* @var $model yura1976\rbac\models\StaffForm */

$isNew = $model->user === null;
$this->title = $isNew ? RbacManager::t('New staff member') : RbacManager::t('Staff member {email}', ['email' => $model->email]);
$this->params['breadcrumbs'][] = ['label' => RbacManager::t('Staff'), 'url' => ['index']];
$this->params['breadcrumbs'][] = $this->title;
$min = RbacManager::current()->passwordMinLength;
?>
<div class="staff-form" style="max-width: 720px">
    <h2><?= Html::encode($this->title) ?></h2>
    <?php $form = ActiveForm::begin(); ?>
    <?= $form->errorSummary($model) ?>
    <?= $form->field($model, 'email')->input('email', ['autocomplete' => 'off', 'class' => 'form-control'])
        ->hint($isNew ? RbacManager::t('If the site already has an account with this e-mail, it gets the roles.') : '') ?>
    <?= $form->field($model, 'username')->textInput(['maxlength' => true, 'class' => 'form-control']) ?>
    <?= $form->field($model, 'password')->passwordInput(['autocomplete' => 'new-password', 'value' => '', 'class' => 'form-control'])
        ->hint($isNew ? RbacManager::t('At least {n} characters. Give it to the staff member in person, they will change it.', ['n' => $min])
            : RbacManager::t('Leave empty to keep it. Fill in if the staff member forgot the password.')) ?>
    <?= $form->field($model, 'roles')->checkboxList(StaffForm::roleList())
        ->hint(RbacManager::t('Permissions of each role — in') . ' ' . Html::a(RbacManager::t('«Roles and permissions»'), ['role/index'], ['target' => '_blank']) . '. ' . RbacManager::t('Several roles — permissions add up.')) ?>
    <?= $form->field($model, 'superadmin')->checkbox()
        ->hint(RbacManager::t('The superadministrator sees everything and manages staff and roles. Usually 1–2 people.')) ?>
    <div class="form-group mt-3">
        <?= Html::submitButton(RbacManager::t('Save'), ['class' => 'btn btn-primary']) ?>
        <?= Html::a(RbacManager::t('Cancel'), ['index'], ['class' => 'btn btn-link']) ?>
    </div>
    <?php ActiveForm::end(); ?>
</div>
