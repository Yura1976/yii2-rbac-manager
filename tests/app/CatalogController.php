<?php

namespace yura1976\rbac\tests\app;

use yii\base\Action;
use yii\web\Controller;

/** a controller that is not in the config map: CRUD actions, an extra inline action and one from actions() */
class CatalogController extends Controller
{
    public function actions()
    {
        return ['report' => ['class' => Action::class]];
    }

    public function actionIndex()
    {
        return 'catalog-index';
    }

    public function actionView()
    {
        return 'catalog-view';
    }

    public function actionCreate()
    {
        return 'catalog-create';
    }

    public function actionDelete()
    {
        return 'catalog-delete';
    }

    public function actionPublish()
    {
        return 'catalog-publish';
    }
}
