<?php

namespace yura1976\rbac\controllers;

use Yii;
use yura1976\rbac\RbacManager;

/** Views of package controllers: {@see RbacManager::$viewPath}/<controller id> or the package views. */
trait ViewPathTrait
{
    public function getViewPath()
    {
        $m = RbacManager::find();
        if ($m !== null && $m->viewPath !== null) {
            return Yii::getAlias(rtrim($m->viewPath, '/') . '/' . $this->id);
        }
        return dirname(__DIR__) . '/views/' . $this->packageViewDir();
    }

    protected function packageViewDir(): string
    {
        return $this->id;
    }
}
