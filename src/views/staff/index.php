<?php

use yii\grid\GridView;
use yii\helpers\Html;
use yura1976\rbac\components\TwoFactor;
use yura1976\rbac\models\StaffForm;
use yura1976\rbac\RbacManager;

/* @var $this yii\web\View */
/* @var $dataProvider yii\data\ArrayDataProvider */
/* @var $lastLogin array user_id => unix time of the last login */

$m = RbacManager::current();
$this->title = RbacManager::t('Staff');
$this->params['breadcrumbs'][] = $this->title;
$email = function ($u) use ($m) { return (string)$u->{$m->emailAttribute}; };
?>
<div class="staff-index">
    <h2><?= Html::encode($this->title) ?></h2>
    <p class="text-muted"><?= RbacManager::t('One person — one account: then the action log shows who did what. Permissions of roles —') ?>
        <?= Html::a(RbacManager::t('«Roles and permissions»'), ['role/index']) ?>.</p>
    <p><?= Html::a(RbacManager::t('Add a staff member'), ['create'], ['class' => 'btn btn-success']) ?></p>

    <?= GridView::widget([
        'dataProvider' => $dataProvider,
        'columns' => [
            ['label' => RbacManager::t('E-mail (login)'), 'value' => $email],
            ['label' => RbacManager::t('Name'), 'value' => function ($u) use ($m, $email) {
                $name = $m->nameAttribute !== null ? (string)$u->{$m->nameAttribute} : '';
                return $name === $email($u) ? '' : $name;
            }],
            ['label' => RbacManager::t('Roles'), 'value' => function ($u) { return implode(', ', StaffForm::roleTitles($u->getPrimaryKey())); }],
            ['label' => RbacManager::t('Last login'), 'value' => function ($u) use ($lastLogin) {
                $id = $u->getPrimaryKey();
                return isset($lastLogin[$id]) ? Yii::$app->formatter->asDatetime((int)$lastLogin[$id]) : '—';
            }],
            ['label' => '2FA', 'format' => 'raw', 'value' => function ($u) use ($email) {
                $id = $u->getPrimaryKey();
                $on = TwoFactor::enabled($id);
                $label = $on ? '<span class="badge bg-success">' . RbacManager::t('enabled') . '</span>'
                    : (TwoFactor::required($id) ? '<span class="badge bg-warning text-dark">' . RbacManager::t('will set up at login') . '</span>' : '<span class="text-muted">—</span>');
                if ($on && (int)$id !== (int)Yii::$app->user->id) {
                    $label .= ' ' . Html::a(RbacManager::t('Reset'), ['reset-two-factor', 'id' => $id], [
                        'class' => 'btn btn-sm btn-link p-0 ms-1', 'data-method' => 'post',
                        'data-confirm' => RbacManager::t('Reset 2FA for {email}? For example, if the phone is lost. The app will be set up again at the next login; sessions on all devices will end.', ['email' => $email($u)]),
                    ]);
                }
                return $label;
            }],
            [
                'label' => '',
                'format' => 'raw',
                'value' => function ($u) use ($email) {
                    $id = $u->getPrimaryKey();
                    return Html::a(RbacManager::t('Modify'), ['update', 'id' => $id], ['class' => 'btn btn-sm btn-outline-primary me-2'])
                        . Html::a(RbacManager::t('Log'), ['audit/index', 'AuditSearch' => ['user_id' => $id]], ['class' => 'btn btn-sm btn-outline-secondary me-2'])
                        . ((int)$id === (int)Yii::$app->user->id ? '' : Html::a(RbacManager::t('Disable access'), ['disable', 'id' => $id], [
                            'class' => 'btn btn-sm btn-outline-danger',
                            'data-method' => 'post',
                            'data-confirm' => RbacManager::t('Close the access to the admin panel for {email}? The site account stays.', ['email' => $email($u)]),
                        ]));
                },
            ],
        ],
    ]) ?>
</div>
