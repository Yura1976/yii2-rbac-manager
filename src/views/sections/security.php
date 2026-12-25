<?php

use yii\helpers\Html;
use yii\widgets\ActiveForm;
use yura1976\rbac\RbacManager;

/* @var $this yii\web\View */
/* @var $model yura1976\rbac\models\SecurityForm */
/* @var $roles array name => title */
/* @var $counts array name => [staff, with 2FA] */
/* @var $fromDb bool */
/* @var $configRoles string[] */
/* @var $ownEnabled bool */

$m = RbacManager::current();
$this->title = RbacManager::t('Security');
$this->params['breadcrumbs'][] = $this->title;
$titles = function (array $list) use ($roles) {
    return implode(', ', array_map(function ($r) use ($roles) { return $roles[$r] ?? $r; }, $list)) ?: RbacManager::t('nobody');
};
?>
<div class="rbac-security" style="max-width: 760px">
    <h2><?= Html::encode($this->title) ?></h2>
    <p class="text-muted"><?= RbacManager::t('Roles whose staff log in to the admin panel with a code from an app on the phone (two-factor login). Staff of a ticked role set it up at the next login or at the next action in the admin panel. Unticking does not delete the keys: the code is no longer asked, and when the role is ticked again no new setup is needed. Any staff member may enable two-factor login voluntarily on their page «2FA».') ?></p>
    <p class="small"><?= $fromDb
            ? RbacManager::t('Set on this page. In the config: {roles}.', ['roles' => Html::encode($titles($configRoles))])
            : RbacManager::t('As in the config.') ?></p>

    <?php if (!$ownEnabled): ?>
        <div class="alert alert-warning" id="rbac-security-own">
            <?= RbacManager::t('Changes need the current code from your app, and two-factor login is not set up for your account.') ?>
            <?= Html::a(RbacManager::t('Set it up'), ['/' . $m->twoFactorRoute], ['class' => 'alert-link']) ?>
        </div>
    <?php endif; ?>

    <?php $form = ActiveForm::begin(['id' => 'rbac-security-form']); ?>
    <?= $form->errorSummary($model) ?>
    <table class="table table-sm align-middle">
        <thead><tr><th></th><th><?= RbacManager::t('Role') ?></th><th class="text-center"><?= RbacManager::t('Staff') ?></th><th class="text-center"><?= RbacManager::t('2FA set up') ?></th></tr></thead>
        <tbody>
        <?php foreach ($roles as $name => $title): ?>
            <tr>
                <td style="width: 2rem"><?= Html::checkbox(Html::getInputName($model, 'roles') . '[]', in_array($name, (array)$model->roles, true), [
                        'value' => $name, 'class' => 'form-check-input', 'id' => 'rbac-2fa-' . $name, 'disabled' => !$ownEnabled]) ?></td>
                <td><label for="rbac-2fa-<?= Html::encode($name) ?>"><?= Html::encode($title) ?></label></td>
                <td class="text-center"><?= (int)($counts[$name][0] ?? 0) ?></td>
                <td class="text-center"><?= (int)($counts[$name][1] ?? 0) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?= $form->field($model, 'code')->textInput(['autocomplete' => 'one-time-code', 'inputmode' => 'numeric', 'maxlength' => 20, 'style' => 'max-width: 220px', 'disabled' => !$ownEnabled]) ?>
    <div class="form-group">
        <?= Html::submitButton(RbacManager::t('Save'), ['class' => 'btn btn-primary', 'name' => 'do', 'value' => 'save', 'disabled' => !$ownEnabled]) ?>
        <?php if ($fromDb): ?>
            <?= Html::submitButton(RbacManager::t('Return as in the config'), ['class' => 'btn btn-outline-warning', 'name' => 'do', 'value' => 'reset', 'disabled' => !$ownEnabled,
                'data-confirm' => RbacManager::t('Return the roles as in the config: {roles}?', ['roles' => $titles($configRoles)])]) ?>
        <?php endif; ?>
    </div>
    <?php ActiveForm::end(); ?>
    <p class="small text-muted"><?= RbacManager::t('Every change is written to the action log and sent to all superadministrators by e-mail.') ?></p>
</div>
