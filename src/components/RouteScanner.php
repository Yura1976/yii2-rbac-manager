<?php

namespace yura1976\rbac\components;

use Yii;
use yii\base\BaseObject;
use yii\base\Controller;
use yii\base\Module;
use yii\helpers\Inflector;

/**
 * Finds the routes of a web application: controllers of `controllerNamespace` (also one level of subdirectories),
 * `controllerMap` and modules (recursively), actions — inline (`actionXxx()`, also inherited from the application's
 * base controllers, not from Yii) and from `actions()`.
 */
class RouteScanner extends BaseObject
{
    /** @var string[] module ids that are not scanned */
    public $skipModules = ['debug', 'gii'];
    /** @var string[]|null module ids that are scanned; null — all except {@see $skipModules} */
    public $modules;

    /** @return array list of ['route' => 'controller/action', 'controller' => unique id, 'action' => id] sorted by route */
    public function scan(Module $app): array
    {
        $out = [];
        $this->scanModule($app, $out, true);
        ksort($out);
        return array_values($out);
    }

    private function scanModule(Module $module, array &$out, bool $isApp): void
    {
        foreach ($this->controllerIds($module) as $id => $config) {
            try {
                $controller = Yii::createObject($config, [$id, $module]);
            } catch (\Throwable $e) {
                Yii::warning("rbac scan: controller $id: " . $e->getMessage(), __METHOD__);
                continue;
            }
            if (!$controller instanceof Controller) {
                continue;
            }
            foreach ($this->actionIds($controller) as $action) {
                $route = $controller->getUniqueId() . '/' . $action;
                $out[$route] = ['route' => $route, 'controller' => $controller->getUniqueId(), 'action' => $action];
            }
        }
        foreach (array_keys($module->getModules()) as $id) {
            if (in_array($id, $this->skipModules, true) || ($this->modules !== null && !in_array($id, $this->modules, true))) {
                continue;
            }
            try {
                $child = $module->getModule($id);
            } catch (\Throwable $e) {
                Yii::warning("rbac scan: module $id: " . $e->getMessage(), __METHOD__);
                continue;
            }
            if ($child !== null) {
                $this->scanModule($child, $out, false);
            }
        }
    }

    /** controller id => class or config */
    private function controllerIds(Module $module): array
    {
        $out = [];
        $ns = trim((string)$module->controllerNamespace, '\\');
        $dir = $ns !== '' ? Yii::getAlias('@' . str_replace('\\', '/', $ns), false) : false;
        if ($dir && is_dir($dir)) {
            $files = array_merge(glob($dir . '/*Controller.php') ?: [], glob($dir . '/*/*Controller.php') ?: []);
            foreach ($files as $file) {
                $rel = substr($file, strlen($dir) + 1, -4);   // Sub/NameController
                $parts = explode('/', $rel);
                $name = array_pop($parts);
                $class = $ns . '\\' . ($parts ? implode('\\', $parts) . '\\' : '') . $name;
                if (!class_exists($class) || !is_subclass_of($class, Controller::class) || (new \ReflectionClass($class))->isAbstract()) {
                    continue;
                }
                $id = Inflector::camel2id(substr($name, 0, -10));
                if ($parts) {
                    $id = implode('/', array_map('strtolower', $parts)) . '/' . $id;
                }
                $out[$id] = $class;
            }
        }
        foreach ($module->controllerMap as $id => $config) {
            $out[$id] = $config;
        }
        return $out;
    }

    /** action ids of a controller */
    private function actionIds(Controller $controller): array
    {
        $ids = [];
        try {
            foreach (array_keys($controller->actions()) as $id) {
                $ids[(string)$id] = true;
            }
        } catch (\Throwable $e) {
            Yii::warning('rbac scan: ' . get_class($controller) . '::actions(): ' . $e->getMessage(), __METHOD__);
        }
        foreach ((new \ReflectionClass($controller))->getMethods(\ReflectionMethod::IS_PUBLIC) as $m) {
            if ($m->isStatic() || !preg_match('/^action([A-Z]\w*)$/', $m->name, $mm) || strpos($m->class, 'yii\\') === 0) {
                continue;
            }
            $ids[Inflector::camel2id($mm[1])] = true;
        }
        $ids = array_keys($ids);
        sort($ids);
        return $ids;
    }
}
