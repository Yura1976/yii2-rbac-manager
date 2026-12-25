<?php

use yii\helpers\Html;
use yii\widgets\ActiveForm;
use yura1976\rbac\RbacManager;

/* @var $this yii\web\View */
/* @var $model yura1976\rbac\models\SectionForm */

$m = RbacManager::current();
$this->title = $model->isNew() ? RbacManager::t('New section') : RbacManager::t('Section «{title}»', ['title' => $model->title]);
$this->params['breadcrumbs'][] = ['label' => RbacManager::t('Sections and access'), 'url' => ['index']];
$this->params['breadcrumbs'][] = $this->title;
?>
<div class="rbac-section-form" style="max-width: 760px">
    <h2><?= Html::encode($this->title) ?></h2>
    <?php if ($model->isConfig()): ?>
        <p class="alert alert-info"><?= RbacManager::t('The section is from the config: its key cannot be changed and it cannot be deleted. What you change here is stored on top of the config; «Return as in the config» forgets it.') ?></p>
    <?php endif; ?>
    <?php $form = ActiveForm::begin(); ?>
    <?= $form->errorSummary($model) ?>
    <?php if ($model->isNew()): ?>
        <?= $form->field($model, 'key')->textInput(['maxlength' => 32, 'style' => 'max-width: 320px'])
            ->hint(RbacManager::t('Latin letters, digits, «-», «_»; permissions will be named sec:<key>:<level>. The key cannot be changed later.')) ?>
    <?php else: ?>
        <p><?= Html::encode($model->getAttributeLabel('key')) ?>: <code><?= Html::encode($model->key) ?></code></p>
    <?php endif; ?>
    <?= $form->field($model, 'title')->textInput(['maxlength' => 255]) ?>
    <?= $form->field($model, 'levels')->checkboxList($m->levelLabels(), ['itemOptions' => ['labelOptions' => ['class' => 'me-3']]])
        ->hint(RbacManager::t('«View» is always on. A level that actions use cannot be removed; a removed level disappears from roles.')) ?>
    <?= $form->field($model, 'pd')->checkbox() ?>
    <?= $form->field($model, 'sort')->textInput(['type' => 'number', 'style' => 'max-width: 160px'])->hint(RbacManager::t('Position in the matrix: smaller is higher.')) ?>
    <div class="form-group">
        <?= Html::submitButton(RbacManager::t('Save'), ['class' => 'btn btn-primary']) ?>
        <?= Html::a(RbacManager::t('Cancel'), ['index'], ['class' => 'btn btn-link']) ?>
    </div>
    <?php ActiveForm::end(); ?>
</div>
