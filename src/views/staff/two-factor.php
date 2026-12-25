<?php

/* @var $this yii\web\View */
/* @var $model yura1976\rbac\models\TwoFactorForm */
/* @var $user yii\db\ActiveRecord */
/* @var $required bool */
/* @var $voluntary bool */
/* @var $do string */
/* @var $row array|null */
/* @var $backupLeft int */
/* @var $devices array */
/* @var $secret string|null */
/* @var $uri string|null */

use yii\helpers\Html;
use yii\widgets\ActiveForm;
use yura1976\rbac\RbacManager;

$this->title = RbacManager::t('Two-factor login');
$this->params['breadcrumbs'][] = $this->title;
$f = Yii::$app->formatter;
$email = (string)$user->{RbacManager::current()->emailAttribute};
?>
<div class="staff-two-factor" style="max-width: 640px">
    <h2><?= Html::encode($this->title) ?></h2>
    <p class="text-muted"><?= Html::encode($email) ?>. <?= RbacManager::t('After the password the admin panel asks for a code from the app on the phone. A password reset by e-mail does not disable two-factor login.') ?></p>

    <?php if ($row === null): ?>
        <?php if (!$required): ?>
            <p><?= RbacManager::t('Two-factor login is not required for your role. You may enable it voluntarily: the code will be asked at every login.') ?></p>
        <?php else: ?>
            <div class="alert alert-warning"><?= RbacManager::t('Two-factor login is required for your role. Set it up now — otherwise the admin panel will ask for it at the next login.') ?></div>
        <?php endif; ?>
        <div style="max-width: 420px">
            <?= $this->render('@yura1976/rbac/views/auth/_two-factor-qr', ['secret' => $secret, 'uri' => $uri]) ?>
            <?php $form = ActiveForm::begin(['id' => 'two-factor-own-setup-form']); ?>
            <?= Html::hiddenInput('do', 'setup') ?>
            <?= $form->field($model, 'code')->textInput(['autocomplete' => 'one-time-code', 'inputmode' => 'numeric', 'maxlength' => 20, 'class' => 'form-control'])->label(RbacManager::t('Code from the app')) ?>
            <?= Html::submitButton(RbacManager::t('Enable'), ['class' => 'btn btn-primary']) ?>
            <?php ActiveForm::end(); ?>
        </div>
    <?php else: ?>
        <table class="table table-sm">
            <tr><th style="width: 220px"><?= RbacManager::t('Enabled') ?></th><td><?= $f->asDatetime((int)$row['enabled_at']) ?></td></tr>
            <tr><th><?= RbacManager::t('Backup codes left') ?></th><td><?= (int)$backupLeft ?><?= $backupLeft <= 3 ? ' <span class="text-danger">— ' . RbacManager::t('issue new ones') . '</span>' : '' ?></td></tr>
            <tr><th><?= RbacManager::t('Code at login') ?></th><td><?= $required ? RbacManager::t('asked — required for your role') : ($voluntary ? RbacManager::t('asked — enabled by you') : RbacManager::t('not asked — not required for your role now')) ?></td></tr>
        </table>
        <?php if (!$required && !$voluntary): ?>
            <?= Html::beginForm(['two-factor'], 'post', ['id' => 'two-factor-ask-form', 'class' => 'mb-3']) ?>
            <?= Html::hiddenInput('do', 'ask') ?>
            <?= Html::submitButton(RbacManager::t('Ask the code at every login'), ['class' => 'btn btn-outline-primary btn-sm']) ?>
            <?= Html::endForm() ?>
        <?php endif; ?>

        <h5 class="mt-4"><?= RbacManager::t('New backup codes') ?></h5>
        <p class="small text-muted"><?= RbacManager::t('The previous codes will stop working. The current code from the app is needed.') ?></p>
        <?php $form = ActiveForm::begin(['id' => 'two-factor-codes-form', 'options' => ['class' => 'row g-2 align-items-start']]); ?>
        <?= Html::hiddenInput('do', 'codes') ?>
        <div class="col-auto"><?= $form->field($model, 'code')->textInput(['autocomplete' => 'one-time-code', 'inputmode' => 'numeric', 'maxlength' => 20, 'placeholder' => RbacManager::t('6 digits'), 'class' => 'form-control'])->label(false) ?></div>
        <div class="col-auto"><?= Html::submitButton(RbacManager::t('Issue new codes'), ['class' => 'btn btn-outline-primary']) ?></div>
        <?php ActiveForm::end(); ?>

        <h5 class="mt-4"><?= RbacManager::t('Trusted devices') ?></h5>
        <?php if (!$devices): ?>
            <p class="text-muted"><?= RbacManager::t('None: the code is asked at every login.') ?></p>
        <?php else: ?>
            <table class="table table-sm small">
                <tr><th><?= RbacManager::t('Since') ?></th><th><?= RbacManager::t('Until') ?></th><th><?= RbacManager::t('Last login') ?></th><th><?= RbacManager::t('IP, browser') ?></th></tr>
                <?php foreach ($devices as $d): ?>
                    <tr>
                        <td><?= $f->asDatetime((int)$d['created_at']) ?></td>
                        <td><?= $f->asDate((int)$d['expires_at']) ?></td>
                        <td><?= $d['last_used_at'] ? $f->asDatetime((int)$d['last_used_at']) : '—' ?></td>
                        <td><?= Html::encode($d['ip']) ?> <span class="text-muted"><?= Html::encode(mb_substr((string)$d['user_agent'], 0, 80)) ?></span></td>
                    </tr>
                <?php endforeach; ?>
            </table>
            <?= Html::beginForm(['two-factor'], 'post', ['id' => 'two-factor-forget-form']) ?>
            <?= Html::hiddenInput('do', 'forget') ?>
            <?= Html::submitButton(RbacManager::t('Forget all trusted devices'), ['class' => 'btn btn-outline-danger btn-sm',
                'data-confirm' => RbacManager::t('The code will be needed at the next login on all devices. Continue?')]) ?>
            <?= Html::endForm() ?>
        <?php endif; ?>
        <?php if (!$required): ?>
            <h5 class="mt-4"><?= RbacManager::t('Disable two-factor login') ?></h5>
            <p class="small text-muted"><?= RbacManager::t('The key, backup codes and trusted devices are deleted. The current code from the app or a backup code is needed.') ?></p>
            <?php $form = ActiveForm::begin(['id' => 'two-factor-disable-form', 'options' => ['class' => 'row g-2 align-items-start']]); ?>
            <?= Html::hiddenInput('do', 'disable') ?>
            <div class="col-auto"><?= $form->field($model, 'code')->textInput(['autocomplete' => 'one-time-code', 'maxlength' => 20, 'placeholder' => RbacManager::t('code'), 'class' => 'form-control', 'id' => 'two-factor-disable-code'])->label(false) ?></div>
            <div class="col-auto"><?= Html::submitButton(RbacManager::t('Disable'), ['class' => 'btn btn-outline-danger']) ?></div>
            <?php ActiveForm::end(); ?>
        <?php endif; ?>
        <p class="small text-muted mt-4"><?= RbacManager::t('Lost the phone and the backup codes — 2FA is reset by the command on the server:') ?>
            <code>php yii staff/reset-2fa <?= Html::encode($email) ?></code>.</p>
    <?php endif; ?>
</div>
