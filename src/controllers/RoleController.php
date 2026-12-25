<?php

namespace yura1976\rbac\controllers;

use Yii;
use yii\filters\VerbFilter;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yura1976\rbac\models\RoleForm;
use yura1976\rbac\models\StaffForm;
use yura1976\rbac\RbacManager;

/** Roles and permissions: the superadmin creates roles and ticks permissions per section — view, edit, delete, export. */
class RoleController extends Controller
{
    use ViewPathTrait;

    public function behaviors()
    {
        return ['verbs' => ['class' => VerbFilter::class, 'actions' => ['delete' => ['POST']]]];
    }

    public function actionIndex()
    {
        RoleForm::ensurePermissions();
        $m = RbacManager::current();
        $auth = Yii::$app->authManager;
        $rows = [];
        foreach (StaffForm::roleList() as $name => $title) {
            $rows[] = ['name' => $name, 'title' => $title, 'people' => count($auth->getUserIdsByRole($name)),
                'system' => in_array($name, $m->getSystemRoles(), true), 'form' => RoleForm::findRole($name)];
        }
        return $this->render('index', [
            'rows' => $rows,
            'superCount' => count(StaffForm::superadminIds()),
        ]);
    }

    public function actionCreate()
    {
        $model = new RoleForm();
        if ($model->load(Yii::$app->request->post()) && $model->save()) {
            Yii::$app->session->setFlash('success', RbacManager::t('Role «{title}» created. Assign it to a staff member in «Staff».', ['title' => $model->title]));
            return $this->redirect(['index']);
        }
        return $this->render('form', ['model' => $model]);
    }

    public function actionUpdate($id)
    {
        $model = RoleForm::findRole((string)$id);
        if ($model === null) {
            throw new NotFoundHttpException(RbacManager::t('Role not found.'));
        }
        if (Yii::$app->request->isPost) {
            $model->matrix = [];   // unticked boxes are not sent
        }
        if ($model->load(Yii::$app->request->post()) && $model->save()) {
            Yii::$app->session->setFlash('success', RbacManager::t('Permissions of the role «{title}» saved.', ['title' => $model->title]));
            return $this->redirect(['index']);
        }
        return $this->render('form', ['model' => $model]);
    }

    public function actionDelete($id)
    {
        $error = RoleForm::delete((string)$id);
        Yii::$app->session->setFlash($error ? 'error' : 'success', $error ?: RbacManager::t('Role deleted.'));
        return $this->redirect(['index']);
    }
}
