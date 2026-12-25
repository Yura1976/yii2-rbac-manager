<?php

namespace yura1976\rbac\components;

use yura1976\rbac\RbacManager;

/**
 * DbManager where the superadmin passes any check: new sections are available to them at once, and their rights
 * cannot be narrowed in the matrix. Everything else is as in {@see \yii\rbac\DbManager}.
 */
class AuthManager extends \yii\rbac\DbManager
{
    /** @var string|null superadmin role; null — from the `rbac` component (default `superadmin`) */
    public $superadminRole;
    /** @var string|null permission of staff roles; null — from the `rbac` component (default `backend`) */
    public $staffPermission;

    public function getSuperadminRole(): string
    {
        if ($this->superadminRole === null) {
            $m = RbacManager::find();
            return $m !== null ? $m->superadminRole : 'superadmin';
        }
        return $this->superadminRole;
    }

    public function getStaffPermission(): string
    {
        if ($this->staffPermission === null) {
            $m = RbacManager::find();
            return $m !== null ? $m->staffPermission : 'backend';
        }
        return $this->staffPermission;
    }

    public function checkAccess($userId, $permissionName, $params = [])
    {
        if ($userId !== null && $userId !== '' && isset($this->userAssignments($userId)[$this->getSuperadminRole()])) {
            return true;
        }
        return parent::checkAccess($userId, $permissionName, $params);
    }

    /** assignments of a user — the same per-request cache as DbManager::checkAccess() uses */
    public function userAssignments($userId): array
    {
        $key = (string)$userId;
        if (!isset($this->checkAccessAssignments[$key])) {
            $this->checkAccessAssignments[$key] = $this->getAssignments($userId);
        }
        return $this->checkAccessAssignments[$key];
    }

    /** staff roles (with the permission to enter the admin panel), without the superadmin: name => Role */
    public function getStaffRoles(): array
    {
        $super = $this->getSuperadminRole();
        $staff = $this->getStaffPermission();
        $out = [];
        foreach ($this->getRoles() as $name => $role) {
            if ($name !== $super && isset($this->getChildren($name)[$staff])) {
                $out[$name] = $role;
            }
        }
        return $out;
    }
}
