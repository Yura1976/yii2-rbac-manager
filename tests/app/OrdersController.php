<?php

namespace yura1976\rbac\tests\app;

use yii\web\Controller;

class OrdersController extends Controller
{
    public function actionIndex()
    {
        return 'list';
    }

    public function actionUpdate()
    {
        return 'updated';
    }

    public function actionSecret()
    {
        return 'secret';
    }
}
