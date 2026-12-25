<?php

use yii\helpers\Html;
use yura1976\rbac\RbacManager;

/* @var $this yii\web\View */
/* @var $rows array */
/* @var $superCount int */

$m = RbacManager::current();
$labels = $m->levelLabels();
$this->title = RbacManager::t('Roles and permissions');
$this->params['breadcrumbs'][] = $this->title;
?>
<div class="role-index">
    <h2><?= Html::encode($this->title) ?></h2>
    <p class="text-muted"><?= RbacManager::t('A role is a set of permissions per section. A staff member may have several roles — permissions add up. The superadministrator (now: {n}) sees everything and is not configured in the table.', ['n' => (int)$superCount]) ?></p>
    <p><?= Html::a(RbacManager::t('Create a role'), ['create'], ['class' => 'btn btn-success']) ?></p>

    <div class="table-responsive">
        <table class="table table-sm table-bordered align-middle">
            <thead>
            <tr>
                <th><?= RbacManager::t('Section') ?></th>
                <?php foreach ($rows as $r): ?>
                    <th class="text-center">
                        <?= Html::a(Html::encode($r['title']), ['update', 'id' => $r['name']]) ?>
                        <div class="small text-muted fw-normal"><?= RbacManager::t('staff: {n}', ['n' => (int)$r['people']]) ?></div>
                    </th>
                <?php endforeach; ?>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($m->sections() as $key => $s): ?>
                <tr>
                    <td><?= Html::encode($s['title']) ?><?= !empty($s['pd']) ? ' <span class="badge bg-warning text-dark" title="' . Html::encode(RbacManager::t('Personal data: views are written to the log')) . '">' . RbacManager::t('PD') . '</span>' : '' ?></td>
                    <?php foreach ($rows as $r): ?>
                        <td class="text-center text-nowrap">
                            <?php foreach ($s['levels'] as $level): ?>
                                <?php $on = !empty($r['form']->matrix[$key][$level]); ?>
                                <span class="<?= $on ? 'fw-bold text-success' : 'text-black-50 opacity-25' ?>" title="<?= Html::encode($labels[$level] ?? $level) ?>"><?= Html::encode(mb_substr($labels[$level] ?? $level, 0, 1)) ?></span>
                            <?php endforeach; ?>
                        </td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
            <tr>
                <td></td>
                <?php foreach ($rows as $r): ?>
                    <td class="text-center">
                        <?= Html::a(RbacManager::t('Modify'), ['update', 'id' => $r['name']], ['class' => 'btn btn-sm btn-outline-primary']) ?>
                        <?php if (!$r['system'] && !$r['people']): ?>
                            <?= Html::a(RbacManager::t('Remove'), ['delete', 'id' => $r['name']], ['class' => 'btn btn-sm btn-outline-danger mt-1',
                                'data-method' => 'post', 'data-confirm' => RbacManager::t('Delete the role «{title}»?', ['title' => $r['title']])]) ?>
                        <?php endif; ?>
                    </td>
                <?php endforeach; ?>
            </tr>
            </tbody>
        </table>
    </div>
</div>
