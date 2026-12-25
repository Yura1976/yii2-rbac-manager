<?php

use yii\helpers\Html;
use yii\widgets\ActiveForm;
use yura1976\rbac\RbacManager;

/* @var $this yii\web\View */
/* @var $model yura1976\rbac\models\RoleForm */

$m = RbacManager::current();
$this->title = $model->isNew() ? RbacManager::t('New role') : RbacManager::t('Role «{title}»', ['title' => $model->title]);
$this->params['breadcrumbs'][] = ['label' => RbacManager::t('Roles and permissions'), 'url' => ['index']];
$this->params['breadcrumbs'][] = $this->title;
$formName = $model->formName();
?>
<div class="role-form" style="max-width: 980px">
    <h2><?= Html::encode($this->title) ?></h2>
    <?php if ($model->isSystem()): ?>
        <p class="alert alert-info"><?= RbacManager::t('System role: it cannot be deleted, its permissions can be changed.') ?></p>
    <?php endif; ?>
    <?php $form = ActiveForm::begin(); ?>
    <?= $form->errorSummary($model) ?>
    <?= $form->field($model, 'title')->textInput(['maxlength' => 64, 'style' => 'max-width: 420px', 'class' => 'form-control']) ?>

    <p class="text-muted mb-2"><?= RbacManager::t('Edit, delete and export include view — its box is ticked automatically.') ?></p>
    <table class="table table-sm table-bordered align-middle" id="role-matrix">
        <thead>
        <tr>
            <th><?= RbacManager::t('Section') ?></th>
            <?php foreach ($m->levelLabels() as $level => $label): ?>
                <th class="text-center"><?= Html::encode($label) ?><br>
                    <input type="checkbox" class="form-check-input" data-col="<?= Html::encode($level) ?>" title="<?= Html::encode(RbacManager::t('Tick the whole column')) ?>"></th>
            <?php endforeach; ?>
        </tr>
        </thead>
        <tbody>
        <?php foreach ($m->sections() as $key => $s): ?>
            <tr>
                <td><?= Html::encode($s['title']) ?><?= !empty($s['pd']) ? ' <span class="badge bg-warning text-dark">' . RbacManager::t('PD') . '</span>' : '' ?></td>
                <?php foreach ($m->levelLabels() as $level => $label): ?>
                    <td class="text-center">
                        <?php if (in_array($level, $s['levels'], true)): ?>
                            <?= Html::checkbox($formName . '[matrix][' . $key . '][' . $level . ']', !empty($model->matrix[$key][$level]), [
                                'value' => 1, 'class' => 'form-check-input', 'data-level' => $level, 'data-row' => $key,
                                'aria-label' => $s['title'] . ' — ' . $label,
                            ]) ?>
                        <?php else: ?>
                            <span class="text-black-50">—</span>
                        <?php endif; ?>
                    </td>
                <?php endforeach; ?>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <div class="form-group">
        <?= Html::submitButton(RbacManager::t('Save'), ['class' => 'btn btn-primary']) ?>
        <?= Html::a(RbacManager::t('Cancel'), ['index'], ['class' => 'btn btn-link']) ?>
    </div>
    <?php ActiveForm::end(); ?>
</div>
<?php
$this->registerJs(<<<'JS'
(function () {
  var t = document.getElementById('role-matrix');
  if (!t) return;
  function row(r) { return t.querySelectorAll('input[data-row="' + r + '"]'); }
  t.addEventListener('change', function (e) {
    var c = e.target;
    if (c.dataset.col) {
      t.querySelectorAll('input[data-level="' + c.dataset.col + '"]').forEach(function (x) {
        x.checked = c.checked; x.dispatchEvent(new Event('change', {bubbles: true}));
      });
      return;
    }
    if (!c.dataset.row) return;
    row(c.dataset.row).forEach(function (x) {
      if (c.checked && c.dataset.level !== 'view' && x.dataset.level === 'view') x.checked = true;
      if (!c.checked && c.dataset.level === 'view' && x.dataset.level !== 'view') x.checked = false;
    });
  });
})();
JS
);
