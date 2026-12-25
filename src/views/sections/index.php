<?php

use yii\helpers\Html;
use yura1976\rbac\RbacManager;

/* @var $this yii\web\View */
/* @var $rows array */
/* @var $filter string */
/* @var $q string */
/* @var $sectionFilter string */
/* @var $controllers string[] */
/* @var $controllerBindings array */
/* @var $unassigned string[] */
/* @var $roleCounts array */
/* @var $route yura1976\rbac\models\RouteForm */

$m = RbacManager::current();
$labels = $m->levelLabels();
$sections = $m->sections();
$this->title = RbacManager::t('Sections and access');
$this->params['breadcrumbs'][] = $this->title;
$sourceLabels = [
    'public' => RbacManager::t('public (config)'),
    'config' => RbacManager::t('config'),
    'crud' => RbacManager::t('CRUD-auto (config)'),
    'db' => RbacManager::t('database'),
    'db-controller' => RbacManager::t('database: whole controller'),
    'db-crud' => RbacManager::t('CRUD-auto (database)'),
    'unassigned' => RbacManager::t('not mapped — superadmin only'),
];
$sectionName = function ($key) use ($m, $sections) {
    if ($key === null) {
        return '';
    }
    if ($key === $m->superOnly) {
        return RbacManager::t('Superadmin only');
    }
    if ($key === $m->anyStaff) {
        return RbacManager::t('Any staff member');
    }
    return $sections[$key]['title'] ?? $key;
};
$back = ['f' => $filter, 'q' => $q, 's' => $sectionFilter];
$hidden = function () use ($back) {
    $out = '';
    foreach ($back as $k => $v) {
        if ($v !== '') {
            $out .= Html::hiddenInput($k, $v);
        }
    }
    return $out;
};
$sectionOptions = [];
foreach ($sections as $key => $s) {
    $sectionOptions[$key] = $s['title'];
}
$sectionOptions[$m->superOnly] = RbacManager::t('Superadmin only');
$levelsBySection = [];
foreach ($sections as $key => $s) {
    $levelsBySection[$key] = $s['levels'];
}
?>
<div class="rbac-sections">
    <h2><?= Html::encode($this->title) ?></h2>
    <p class="text-muted"><?= RbacManager::t('Sections of the role matrix and which section each action of the admin panel belongs to. The config is the base; changes made here are stored in the database and written to the action log. An action that is not mapped is available to the superadministrator only.') ?></p>

    <?php if ($unassigned): ?>
        <div class="alert alert-warning" id="rbac-unassigned">
            <?= RbacManager::t('Not mapped: {n} actions — available to the superadministrator only.', ['n' => count($unassigned)]) ?>
            <?= Html::a(RbacManager::t('Show'), ['index', 'f' => 'unassigned'], ['class' => 'alert-link']) ?>
        </div>
    <?php endif; ?>

    <h3 class="h5 mt-4"><?= RbacManager::t('Sections') ?></h3>
    <p><?= Html::a(RbacManager::t('New section'), ['create'], ['class' => 'btn btn-success btn-sm']) ?></p>
    <div class="table-responsive">
        <table class="table table-sm table-bordered align-middle" id="rbac-sections-table">
            <thead>
            <tr>
                <th><?= RbacManager::t('Order') ?></th>
                <th><?= RbacManager::t('Section') ?></th>
                <th><?= RbacManager::t('Levels') ?></th>
                <th><?= RbacManager::t('Source') ?></th>
                <th class="text-center"><?= RbacManager::t('Roles') ?></th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($sections as $key => $s): ?>
                <tr data-section="<?= Html::encode($key) ?>">
                    <td class="text-muted small"><?= (int)$s['sort'] ?></td>
                    <td>
                        <?= Html::encode($s['title']) ?>
                        <?= !empty($s['pd']) ? ' <span class="badge bg-warning text-dark" title="' . Html::encode(RbacManager::t('Personal data: views are written to the log')) . '">' . RbacManager::t('PD') . '</span>' : '' ?>
                        <div class="small text-muted"><code><?= Html::encode($key) ?></code></div>
                    </td>
                    <td class="small"><?= Html::encode(implode(', ', array_map(function ($l) use ($labels) { return mb_strtolower($labels[$l] ?? $l); }, $s['levels']))) ?></td>
                    <td class="small">
                        <?php if ($s['source'] === 'db'): ?>
                            <span class="badge bg-info text-dark"><?= RbacManager::t('database') ?></span>
                        <?php elseif ($s['overridden']): ?>
                            <span class="badge bg-primary"><?= RbacManager::t('config, changed') ?></span>
                        <?php else: ?>
                            <span class="text-muted"><?= RbacManager::t('config') ?></span>
                        <?php endif; ?>
                    </td>
                    <td class="text-center"><?= (int)($roleCounts[$key] ?? 0) ?></td>
                    <td class="text-nowrap">
                        <?= Html::a(RbacManager::t('Modify'), ['update', 'id' => $key], ['class' => 'btn btn-sm btn-outline-primary']) ?>
                        <?= Html::a(RbacManager::t('Actions'), ['index', 's' => $key], ['class' => 'btn btn-sm btn-outline-secondary']) ?>
                        <?php if ($s['source'] === 'config' && $s['overridden']): ?>
                            <?= Html::a(RbacManager::t('Return as in the config'), ['reset', 'id' => $key], ['class' => 'btn btn-sm btn-outline-warning',
                                'data-method' => 'post', 'data-confirm' => RbacManager::t('Return the section «{title}» as in the config?', ['title' => $s['title']])]) ?>
                        <?php endif; ?>
                        <?php if ($s['source'] === 'db'): ?>
                            <?= Html::a(RbacManager::t('Remove'), ['delete', 'id' => $key], ['class' => 'btn btn-sm btn-outline-danger',
                                'data-method' => 'post', 'data-confirm' => RbacManager::t('Delete the section «{title}»? Its permissions will be removed from roles ({n}), its bindings — deleted; the actions become superadmin only.', ['title' => $s['title'], 'n' => (int)($roleCounts[$key] ?? 0)])]) ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <h3 class="h5 mt-4" id="rbac-routes"><?= RbacManager::t('Actions of the admin panel') ?></h3>
    <div class="card mb-3">
        <div class="card-body">
            <form method="post" action="<?= Html::encode(\yii\helpers\Url::to(['bind'])) ?>" class="row g-2 align-items-end" id="rbac-bind-form">
                <?= Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->getCsrfToken()) ?>
                <?= $hidden() ?>
                <div class="col-md-4">
                    <label class="form-label small mb-0" for="rbac-bind-route"><?= RbacManager::t('Route («controller/action» or «controller/*» — the whole controller)') ?></label>
                    <?= Html::activeTextInput($route, 'route', ['class' => 'form-control form-control-sm', 'id' => 'rbac-bind-route', 'list' => 'rbac-route-list', 'autocomplete' => 'off']) ?>
                    <datalist id="rbac-route-list">
                        <?php foreach ($controllers as $c): ?>
                            <?php if (!$m->isLockedRoute($c . '/*')): ?><option value="<?= Html::encode($c . '/*') ?>"><?php endif; ?>
                        <?php endforeach; ?>
                        <?php foreach ($rows as $r): ?>
                            <?php if (!$r['locked']): ?><option value="<?= Html::encode($r['route']) ?>"><?php endif; ?>
                        <?php endforeach; ?>
                    </datalist>
                </div>
                <div class="col-md-4">
                    <label class="form-label small mb-0" for="rbac-bind-section"><?= RbacManager::t('Section') ?></label>
                    <?= Html::activeDropDownList($route, 'section', $sectionOptions, ['class' => 'form-select form-select-sm', 'id' => 'rbac-bind-section', 'prompt' => '—']) ?>
                </div>
                <div class="col-md-2">
                    <label class="form-label small mb-0" for="rbac-bind-level"><?= RbacManager::t('Level') ?></label>
                    <?= Html::activeDropDownList($route, 'level', $labels, ['class' => 'form-select form-select-sm', 'id' => 'rbac-bind-level', 'prompt' => '—']) ?>
                </div>
                <div class="col-md-2">
                    <?= Html::submitButton(RbacManager::t('Bind'), ['class' => 'btn btn-primary btn-sm w-100']) ?>
                </div>
                <div class="col-12 small text-muted"><?= RbacManager::t('For a whole controller the level is not chosen: index and view — view, create and update — edit, delete — delete, the other actions keep their levels from the config.') ?></div>
            </form>
        </div>
    </div>

    <?php if ($controllerBindings): ?>
        <p class="mb-1"><b><?= RbacManager::t('Whole controllers bound in the admin panel') ?>:</b></p>
        <ul class="small">
            <?php foreach ($controllerBindings as $r => $b): ?>
                <li><code><?= Html::encode($r) ?></code> → <?= Html::encode($sectionName($b['section'])) ?>
                    <?= $b['locked'] ? ' <span class="text-muted">(' . RbacManager::t('protected — ignored') . ')</span>' : '' ?>
                    <form method="post" action="<?= Html::encode(\yii\helpers\Url::to(['unbind'])) ?>" class="d-inline">
                        <?= Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->getCsrfToken()) ?><?= $hidden() ?>
                        <?= Html::hiddenInput('route', $r) ?>
                        <button type="submit" class="btn btn-link btn-sm p-0 align-baseline"><?= RbacManager::t('Return as in the config') ?></button>
                    </form>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <form method="get" action="<?= Html::encode(\yii\helpers\Url::to(['index'])) ?>" class="row g-2 align-items-end mb-2">
        <div class="col-auto">
            <div class="btn-group btn-group-sm" role="group">
                <?php foreach (['all' => RbacManager::t('All'), 'unassigned' => RbacManager::t('Not mapped ({n})', ['n' => count($unassigned)]),
                                   'db' => RbacManager::t('Changed in the admin panel'), 'locked' => RbacManager::t('Protected')] as $k => $label): ?>
                    <?= Html::a(Html::encode($label), ['index', 'f' => $k, 'q' => $q, 's' => $sectionFilter], ['class' => 'btn ' . ($filter === $k ? 'btn-secondary' : 'btn-outline-secondary')]) ?>
                <?php endforeach; ?>
            </div>
        </div>
        <?= Html::hiddenInput('f', $filter) ?>
        <div class="col-auto"><?= Html::textInput('q', $q, ['class' => 'form-control form-control-sm', 'placeholder' => RbacManager::t('Search by route')]) ?></div>
        <div class="col-auto"><?= Html::dropDownList('s', $sectionFilter, $sectionOptions + [$m->anyStaff => RbacManager::t('Any staff member')], ['class' => 'form-select form-select-sm', 'prompt' => RbacManager::t('All sections')]) ?></div>
        <div class="col-auto"><?= Html::submitButton(RbacManager::t('Find'), ['class' => 'btn btn-sm btn-outline-primary']) ?></div>
    </form>

    <div class="table-responsive">
        <table class="table table-sm table-striped align-middle" id="rbac-routes-table">
            <thead>
            <tr>
                <th><?= RbacManager::t('Route') ?></th>
                <th><?= RbacManager::t('Section') ?></th>
                <th><?= RbacManager::t('Level') ?></th>
                <th><?= RbacManager::t('Source') ?></th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            <?php foreach ($rows as $r): ?>
                <tr data-route="<?= Html::encode($r['route']) ?>" class="<?= $r['source'] === 'unassigned' ? 'table-warning' : '' ?>">
                    <td><code><?= Html::encode($r['route']) ?></code><?= !$r['scanned'] ? ' <span class="small text-muted" title="' . Html::encode(RbacManager::t('Not found among the controllers of the application')) . '">?</span>' : '' ?></td>
                    <td><?= Html::encode($sectionName($r['section'])) ?></td>
                    <td><?= Html::encode($r['level'] !== null ? mb_strtolower($labels[$r['level']] ?? RbacManager::t('by request ({token})', ['token' => $r['level']])) : '') ?></td>
                    <td class="small"><?= Html::encode($sourceLabels[$r['source']] ?? $r['source']) ?><?= $r['locked'] && $r['source'] !== 'public' ? ', ' . RbacManager::t('protected') : '' ?></td>
                    <td class="text-nowrap">
                        <?php if (!$r['locked']): ?>
                            <button type="button" class="btn btn-sm btn-outline-primary rbac-edit" data-route="<?= Html::encode($r['route']) ?>"
                                    data-section="<?= Html::encode($r['section'] === $m->anyStaff ? '' : (string)$r['section']) ?>" data-level="<?= Html::encode((string)$r['level']) ?>"><?= RbacManager::t('Change') ?></button>
                            <?php if ($r['source'] === 'db'): ?>
                                <form method="post" action="<?= Html::encode(\yii\helpers\Url::to(['unbind'])) ?>" class="d-inline">
                                    <?= Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->getCsrfToken()) ?><?= $hidden() ?>
                                    <?= Html::hiddenInput('route', $r['route']) ?>
                                    <button type="submit" class="btn btn-sm btn-outline-warning"><?= RbacManager::t('Return as in the config') ?></button>
                                </form>
                            <?php endif; ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            <?php if (!$rows): ?>
                <tr><td colspan="5" class="text-muted"><?= RbacManager::t('Nothing found.') ?></td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="card border-warning mt-4">
        <div class="card-body">
            <form method="post" action="<?= Html::encode(\yii\helpers\Url::to(['reset-all'])) ?>"
                  onsubmit="return confirm(<?= Html::encode(json_encode(RbacManager::t('Return all sections and bindings as in the config?'), JSON_UNESCAPED_UNICODE)) ?>)">
                <?= Html::hiddenInput(Yii::$app->request->csrfParam, Yii::$app->request->getCsrfToken()) ?>
                <p class="mb-2"><?= RbacManager::t('Return everything as in the config: changes of config sections and all bindings of actions are deleted.') ?></p>
                <div class="form-check mb-2">
                    <?= Html::checkbox('withDbSections', false, ['class' => 'form-check-input', 'id' => 'rbac-with-db', 'value' => 1]) ?>
                    <label class="form-check-label" for="rbac-with-db"><?= RbacManager::t('also delete the sections created in the admin panel (their permissions are removed from roles)') ?></label>
                </div>
                <?= Html::submitButton(RbacManager::t('Return everything as in the config'), ['class' => 'btn btn-outline-danger btn-sm']) ?>
            </form>
        </div>
    </div>
</div>
<?php
$this->registerJs('var rbacLevels = ' . json_encode($levelsBySection) . ';' . <<<'JS'
(function () {
  var f = document.getElementById('rbac-bind-form');
  if (!f) return;
  var route = document.getElementById('rbac-bind-route'), sec = document.getElementById('rbac-bind-section'), lvl = document.getElementById('rbac-bind-level');
  function sync() {
    var whole = /\/\*$/.test(route.value), allowed = rbacLevels[sec.value] || [];
    lvl.disabled = whole || !rbacLevels[sec.value];
    Array.prototype.forEach.call(lvl.options, function (o) { o.disabled = o.value !== '' && allowed.indexOf(o.value) < 0; });
    if (lvl.selectedOptions[0] && lvl.selectedOptions[0].disabled) lvl.value = '';
  }
  route.addEventListener('input', sync); sec.addEventListener('change', sync); sync();
  document.querySelectorAll('.rbac-edit').forEach(function (b) {
    b.addEventListener('click', function () {
      route.value = b.dataset.route; sec.value = b.dataset.section; sync(); lvl.value = b.dataset.level; sync();
      f.scrollIntoView({behavior: 'smooth', block: 'center'}); sec.focus();
    });
  });
})();
JS
, \yii\web\View::POS_END);
