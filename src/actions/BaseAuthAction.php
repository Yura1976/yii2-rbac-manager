<?php

namespace yura1976\rbac\actions;

use yii\base\Action;
use yura1976\rbac\RbacManager;

/**
 * Base of the login-page actions (2FA, password reset). Add them to `actions()` of the admin SiteController and list
 * their routes in {@see RbacManager::$publicRoutes}.
 */
abstract class BaseAuthAction extends Action
{
    /** @var string|null view: a path alias (package view by default) or a name relative to the controller views */
    public $view;
    /** @var string|null|false layout for the page; null — the controller's */
    public $layout;
    /** @var string|array route of the login page */
    public $loginRoute = ['site/login'];

    abstract protected function defaultView(): string;

    protected function renderPage(array $params)
    {
        $this->manager();   // the component sets the alias @yura1976/rbac
        if ($this->layout !== null) {
            $this->controller->layout = $this->layout;
        }
        return $this->controller->render($this->view ?? '@yura1976/rbac/views/auth/' . $this->defaultView(), $params);
    }

    protected function manager(): RbacManager
    {
        return RbacManager::current();
    }

    protected function applyLayout(): void
    {
        if ($this->layout !== null) {
            $this->controller->layout = $this->layout;
        }
    }
}
