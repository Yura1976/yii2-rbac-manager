<?php

namespace yura1976\rbac\controllers;

use Yii;
use yura1976\rbac\RbacManager;

/**
 * Views of package controllers: {@see RbacManager::$viewPath}/<controller id> when this directory exists, otherwise the package views
 * (1.1.0: an application that overrides only the staff and role views gets the package view of «Sections»).
 */
trait ViewPathTrait
{
    public function getViewPath()
    {
        $m = RbacManager::find();
        if ($m !== null && $m->viewPath !== null) {
            $dir = Yii::getAlias(rtrim($m->viewPath, '/') . '/' . $this->id);
            if (is_dir($dir)) {
                return $dir;
            }
        }
        return dirname(__DIR__) . '/views/' . $this->packageViewDir();
    }

    protected function packageViewDir(): string
    {
        return $this->id;
    }
}
