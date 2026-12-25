<?php

namespace yura1976\rbac\controllers;

use Yii;
use yii\filters\VerbFilter;
use yii\web\Controller;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yura1976\rbac\components\TwoFactor;
use yura1976\rbac\models\RouteForm;
use yura1976\rbac\models\SecurityForm;
use yura1976\rbac\models\SectionForm;
use yura1976\rbac\RbacManager;

/**
 * «Sections» (1.1.0, superadmin only): sections of the matrix and binding of the admin routes to sections on top of the config.
 * Recommended mapping: `'sections' => ['!', []]`; the controller checks the superadmin itself as well.
 * `sections/security` — page «Security»: roles that must use 2FA (changes — by the current code of the superadmin).
 */
class SectionController extends Controller
{
    use ViewPathTrait;

    public function behaviors()
    {
        return ['verbs' => ['class' => VerbFilter::class, 'actions' => [
            'delete' => ['POST'], 'reset' => ['POST'], 'bind' => ['POST'], 'unbind' => ['POST'], 'reset-all' => ['POST'],
        ]]];
    }

    protected function packageViewDir(): string
    {
        return 'sections';
    }

    public function beforeAction($action)
    {
        if (!RbacManager::current()->isSuperadmin()) {   // also «Security»
            throw new ForbiddenHttpException(RbacManager::t('This action is available to the superadministrator only.'));
        }
        return parent::beforeAction($action);
    }

    public function actionIndex($f = 'all', $q = '', $s = '')
    {
        $m = RbacManager::current();
        $m->invalidate();   // the page shows the database as it is (and finds new controllers)
        $rows = [];
        $controllers = [];
        foreach ($m->knownRoutes() as $r) {
            $public = $m->isPublicRoute($r['route']);
            $locked = !$public && $m->isLockedRoute($r['route']);
            $e = $public ? null : $m->explain($r['controller'], $r['action']);
            $source = $public ? 'public' : ($e === null ? 'unassigned' : $e['source']);
            $row = $r + ['section' => $e['section'] ?? null, 'level' => $e['level'] ?? null, 'source' => $source, 'locked' => $locked || $public];
            $controllers[$r['controller']] = true;
            if (($f === 'unassigned' && $source !== 'unassigned') || ($f === 'db' && strpos($source, 'db') !== 0)
                || ($f === 'locked' && !$row['locked'])
                || ($q !== '' && stripos($r['route'], (string)$q) === false)
                || ($s !== '' && $row['section'] !== $s)) {
                continue;
            }
            $rows[] = $row;
        }
        $bindings = [];
        foreach ($m->overrides()['routes'] as $route => [$section, $level]) {
            if (substr($route, -2) === '/*') {
                $bindings[$route] = ['section' => $section, 'locked' => $m->isLockedRoute($route)];
            }
        }
        $roles = [];
        foreach ($m->sections() as $key => $sec) {
            $roles[$key] = count(SectionForm::rolesOf($key));
        }
        return $this->render('index', [
            'rows' => $rows,
            'filter' => (string)$f, 'q' => (string)$q, 'sectionFilter' => (string)$s,
            'controllers' => array_keys($controllers),
            'controllerBindings' => $bindings,
            'unassigned' => $m->unassignedRoutes(),
            'roleCounts' => $roles,
            'route' => new RouteForm(),
        ]);
    }

    /** «Security»: roles that must use two-factor login */
    public function actionSecurity()
    {
        $m = RbacManager::current();
        $m->invalidate();
        $model = new SecurityForm(['roles' => TwoFactor::roles()]);
        $request = Yii::$app->request;
        if ($request->isPost) {
            $reset = $request->post('do') === 'reset';
            $model->roles = [];   // unticked boxes are not sent
            $model->load($request->post());
            $before = SecurityForm::titles(TwoFactor::roles());
            if ($model->save($reset)) {
                $after = SecurityForm::titles(TwoFactor::roles());
                Yii::$app->session->setFlash('success', $before === $after ? RbacManager::t('Nothing changed.')
                    : RbacManager::t('Saved. Two-factor login is required for: {roles}. The superadministrators got an e-mail.', ['roles' => $after ? implode(', ', $after) : RbacManager::t('nobody')]));
                return $this->redirect(['security']);
            }
        }
        $uid = (int)Yii::$app->user->id;
        $counts = [];
        $auth = Yii::$app->authManager;
        foreach (array_keys(SecurityForm::roleList()) as $role) {
            $ids = $auth->getUserIdsByRole($role);
            $on = 0;
            foreach ($ids as $id) {
                $on += TwoFactor::enabled($id) ? 1 : 0;
            }
            $counts[$role] = [count($ids), $on];
        }
        $model->code = '';
        return $this->render('security', [
            'model' => $model,
            'roles' => SecurityForm::roleList(),
            'counts' => $counts,
            'fromDb' => $m->twoFactorRolesSetting() !== null,
            'configRoles' => TwoFactor::configRoles(),
            'ownEnabled' => TwoFactor::enabled($uid),
        ]);
    }

    public function actionCreate()
    {
        $model = new SectionForm();
        if ($model->load(Yii::$app->request->post()) && $model->save()) {
            Yii::$app->session->setFlash('success', RbacManager::t('Section «{title}» created. Tick its permissions in «Roles and permissions» and bind actions to it.', ['title' => $model->title]));
            return $this->redirect(['index']);
        }
        return $this->render('form', ['model' => $model]);
    }

    public function actionUpdate($id)
    {
        $model = $this->findSection((string)$id);
        if (Yii::$app->request->isPost) {
            $model->levels = [];   // unticked boxes are not sent
        }
        if ($model->load(Yii::$app->request->post()) && $model->save()) {
            Yii::$app->session->setFlash('success', trim(RbacManager::t('Section «{title}» saved.', ['title' => $model->title]) . ' ' . implode(' ', $model->notes)));
            return $this->redirect(['index']);
        }
        return $this->render('form', ['model' => $model]);
    }

    public function actionDelete($id)
    {
        $notes = [];
        $error = SectionForm::deleteSection((string)$id, $notes);
        Yii::$app->session->setFlash($error ? 'error' : 'success', $error ?: implode(' ', $notes));
        return $this->redirect(['index']);
    }

    public function actionReset($id)
    {
        $notes = [];
        $error = SectionForm::resetSection((string)$id, $notes);
        Yii::$app->session->setFlash($error ? 'error' : 'success', $error ?: trim(RbacManager::t('The section is as in the config.') . ' ' . implode(' ', $notes)));
        return $this->redirect(['index']);
    }

    public function actionBind()
    {
        $model = new RouteForm();
        $model->load(Yii::$app->request->post());
        if ($model->save()) {
            Yii::$app->session->setFlash('success', RbacManager::t('Binding of «{route}» saved.', ['route' => $model->route]));
        } else {
            Yii::$app->session->setFlash('error', implode(' ', $model->getErrorSummary(true)));
        }
        return $this->redirect($this->back());
    }

    public function actionUnbind()
    {
        $route = (string)Yii::$app->request->post('route', '');
        Yii::$app->session->setFlash('success', RouteForm::unbind($route)
            ? RbacManager::t('«{route}» is as in the config.', ['route' => $route])
            : RbacManager::t('«{route}» has no binding.', ['route' => $route]));
        return $this->redirect($this->back());
    }

    public function actionResetAll()
    {
        $notes = SectionForm::resetAll((bool)Yii::$app->request->post('withDbSections'));
        Yii::$app->session->setFlash('success', trim(RbacManager::t('Sections and bindings are as in the config.') . ' ' . implode(' ', $notes)));
        return $this->redirect(['index']);
    }

    /** back to the list with its filters (hidden fields f, q, s of the forms) */
    private function back(): array
    {
        $url = ['index'];
        foreach (['f', 'q', 's'] as $p) {
            $v = Yii::$app->request->post($p);
            if (is_string($v) && $v !== '') {
                $url[$p] = $v;
            }
        }
        return $url;
    }

    private function findSection(string $key): SectionForm
    {
        $model = SectionForm::findSection($key);
        if ($model === null) {
            throw new NotFoundHttpException(RbacManager::t('Section not found.'));
        }
        return $model;
    }
}
