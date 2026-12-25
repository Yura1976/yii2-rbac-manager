<?php

namespace yura1976\rbac\filters;

use Yii;
use yii\base\ActionFilter;
use yii\web\ForbiddenHttpException;
use yura1976\audit\Audit;
use yura1976\rbac\components\SessionGuard;
use yura1976\rbac\RbacManager;

/**
 * Access to the admin panel by section permissions. Attach to the backend application: `'as access' => SectionAccess::class`.
 *
 * Action → section and level ({@see RbacManager::resolve()}) → permission `sec:<section>:<level>`. An unmapped action —
 * superadmin only. The action log (yura1976/yii2-audit, component `audit`) gets: changes (non-GET), exports, views of
 * personal data sections and denied access.
 */
class SectionAccess extends ActionFilter
{
    /** @var bool check the auth key fingerprint of the session ({@see SessionGuard}) */
    public $sessionGuard = true;

    public function beforeAction($action)
    {
        $m = RbacManager::current();
        $route = $action->getUniqueId();
        if ($m->isPublicRoute($route)) {
            return true;
        }
        // debug panel and gii (development only) — the modules have their own access by IP
        $module = $action->controller->module;
        if ($module !== null && $module !== Yii::$app && in_array($module->id, $m->skipModules, true)) {
            return true;
        }
        $user = Yii::$app->user;
        if ($user->isGuest) {
            $user->loginRequired();
            return false;
        }
        // the password of the account was changed (on another device, by code, by the superadmin) — this session is over
        if ($this->sessionGuard && !SessionGuard::valid($user->identity)) {
            $id = (int)$user->id;
            $user->logout();
            $m->audit('logout', RbacManager::t('session ended: the account password was changed'), $id);
            Yii::$app->session->setFlash('warning', RbacManager::t('The account password was changed — log in with the new password.'));
            $user->loginRequired();
            return false;
        }
        // 1.1: the roles now require 2FA and it is not set up — to the own 2FA page at once (not at the next login)
        if ($m->enforceTwoFactor && $route !== $m->twoFactorRoute && !$this->twoFactorReady($m, (int)$user->id)) {
            Yii::$app->session->setFlash('warning', RbacManager::t('Two-factor login is now required for your role. Set it up to continue working in the admin panel.'));
            Yii::$app->response->redirect([ '/' . $m->twoFactorRoute]);
            return false;
        }
        $request = Yii::$app->request;
        $params = array_merge($request->getQueryParams(), (array)$request->getBodyParams());
        $resolved = $m->resolve($action->controller->getUniqueId(), $action->id, $params);
        $staff = $m->isStaff();
        $audit = Audit::instance();

        if (!$staff || !$m->allowed($resolved)) {
            if ($staff && $audit) {
                $audit->begin('denied', $this->auditSection($m, $resolved), $resolved === null
                    ? RbacManager::t('the action is not mapped to permissions')
                    : RbacManager::t('no permission {name}', ['name' => $m->permission(...$resolved)]));
            }
            $labels = $m->levelLabels();
            throw new ForbiddenHttpException($staff
                ? ($resolved === null ? RbacManager::t('This action is available to the superadministrator only.')
                    : RbacManager::t('No permission: «{section}» — {level}.', ['section' => $m->sectionTitle($resolved[0]), 'level' => mb_strtolower($labels[$resolved[1]] ?? $resolved[1])]))
                : RbacManager::t('Access denied.'));
        }

        if ($audit) {
            $section = $this->auditSection($m, $resolved);
            $level = $resolved[1] ?? null;
            if (!in_array($request->method, ['GET', 'HEAD', 'OPTIONS'], true)) {
                $audit->begin($level === RbacManager::EXPORT ? 'export' : 'change', $section);
            } elseif ($level === RbacManager::EXPORT) {
                $audit->begin('export', $section);
            } elseif ($m->isPd($section) && !in_array($route, $m->pdNoLog, true)) {
                $audit->begin('view', $section);
            } else {
                $audit->context($section);
            }
        }
        return true;
    }

    /**
     * 2FA is not required for the account, or it is set up. Remembered in the session once set up (no query per request);
     * a 2FA reset changes the auth key — the session ends ({@see SessionGuard}).
     */
    private function twoFactorReady(RbacManager $m, int $userId): bool
    {
        if (!\yura1976\rbac\components\TwoFactor::required($userId)) {
            return true;
        }
        $session = Yii::$app->session;
        $key = $m->getTwoFactorConfig()->pendingKey . '_ready';
        if ((int)$session->get($key) === $userId) {
            return true;
        }
        if (\yura1976\rbac\components\TwoFactor::enabled($userId)) {
            $session->set($key, $userId);
            return true;
        }
        return false;
    }

    private function auditSection(RbacManager $m, ?array $resolved): ?string
    {
        if ($resolved === null) {
            return null;
        }
        return $resolved[0] === $m->superOnly ? $m->staffSection : ($resolved[0] === $m->anyStaff ? null : $resolved[0]);
    }
}
