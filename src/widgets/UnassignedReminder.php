<?php

namespace yura1976\rbac\widgets;

use yii\base\Widget;
use yii\helpers\Html;
use yura1976\rbac\RbacManager;

/**
 * Reminder for the superadmin: actions of the admin panel that are not mapped to sections (available to the superadmin only).
 * Nothing for other users, when {@see RbacManager::$unassignedReminder} is off, or when everything is mapped.
 * Put it on the home page of the admin panel: `<?= UnassignedReminder::widget() ?>`; for a menu label — {@see count()}.
 */
class UnassignedReminder extends Widget
{
    /** @var array HTML options of the alert */
    public $options = ['class' => 'alert alert-warning'];

    public function run()
    {
        $n = self::count();
        if ($n === 0) {
            return '';
        }
        $m = RbacManager::current();
        return Html::tag('div', RbacManager::t('Not mapped to sections: {n} actions of the admin panel — available to the superadministrator only.', ['n' => $n])
            . ' ' . Html::a(RbacManager::t('Distribute'), [$m->sectionsRoute, 'f' => 'unassigned'], ['class' => 'alert-link']),
            $this->options + ['id' => 'rbac-unassigned-reminder']);
    }

    /** number of unmapped actions for the current superadmin (0 for others or when the reminder is off) */
    public static function count(): int
    {
        $m = RbacManager::find();
        if ($m === null || !$m->unassignedReminder || !$m->isSuperadmin()) {
            return 0;
        }
        try {
            return count($m->unassignedRoutes());
        } catch (\Throwable $e) {
            \Yii::warning('rbac reminder: ' . $e->getMessage(), __METHOD__);
            return 0;
        }
    }
}
