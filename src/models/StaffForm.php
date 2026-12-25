<?php

namespace yura1976\rbac\models;

use Yii;
use yii\base\Model;
use yii\db\Query;
use yura1976\audit\Audit;
use yura1976\rbac\RbacManager;

/**
 * Staff member: account + roles. One person — one account: roles are assigned only by the superadmin.
 * If an account with this e-mail already exists (e.g. a site user) — it gets the roles; the password changes only when entered.
 */
class StaffForm extends Model
{
    public $email;
    public $username;
    public $password;
    /** @var string[] staff roles */
    public $roles = [];
    /** @var bool superadministrator */
    public $superadmin = false;

    /** @var \yii\db\ActiveRecord|null */
    public $user;

    public function rules()
    {
        $m = RbacManager::current();
        return [
            [['email'], 'required'],
            ['email', 'trim'],
            ['email', 'email'],
            ['username', 'string', 'max' => 255],
            ['password', 'string', 'min' => $m->passwordMinLength],
            ['password', 'required', 'when' => function () use ($m) {
                return $this->user === null && $m->findUserByLogin((string)$this->email) === null;
            }, 'message' => RbacManager::t('A new staff member needs a password (at least {n} characters).', ['n' => $m->passwordMinLength])],
            ['roles', 'each', 'rule' => ['in', 'range' => array_keys(self::roleList())]],
            ['superadmin', 'boolean'],
            ['roles', 'validateHasRole', 'skipOnEmpty' => false],
        ];
    }

    public function validateHasRole()
    {
        if (!$this->superadmin && !array_filter((array)$this->roles)) {
            $this->addError('roles', RbacManager::t('Choose at least one role. To close the access, click «Disable access» in the staff list.'));
        }
    }

    public function attributeLabels()
    {
        return [
            'email' => RbacManager::t('E-mail (login)'),
            'username' => RbacManager::t('Full name'),
            'password' => RbacManager::t('Password'),
            'roles' => RbacManager::t('Roles'),
            'superadmin' => RbacManager::t('Superadministrator — all permissions, staff and roles'),
        ];
    }

    public static function fromUser($user): self
    {
        $m = RbacManager::current();
        $email = $user->{$m->emailAttribute};
        $name = $m->nameAttribute !== null ? $user->{$m->nameAttribute} : null;
        $f = new static(['user' => $user, 'email' => $email, 'username' => $name === $email ? '' : $name]);
        $assigned = Yii::$app->authManager->getAssignments($user->getPrimaryKey());
        $f->roles = array_values(array_intersect(array_keys($assigned), array_keys(self::roleList())));
        $f->superadmin = isset($assigned[$m->superadminRole]);
        return $f;
    }

    /** staff roles: name => title */
    public static function roleList(): array
    {
        $out = [];
        foreach (self::staffRoles() as $name => $role) {
            $out[$name] = $role->description ?: $name;
        }
        asort($out);
        return $out;
    }

    /** staff roles without the superadmin: name => Role */
    public static function staffRoles(): array
    {
        $auth = Yii::$app->authManager;
        if (method_exists($auth, 'getStaffRoles')) {
            return $auth->getStaffRoles();
        }
        $m = RbacManager::current();
        $out = [];
        foreach ($auth->getRoles() as $name => $role) {
            if ($name !== $m->superadminRole && isset($auth->getChildren($name)[$m->staffPermission])) {
                $out[$name] = $role;
            }
        }
        return $out;
    }

    /** titles of the roles of a user (empty — not a staff member) */
    public static function roleTitles($userId): array
    {
        $assigned = Yii::$app->authManager->getAssignments($userId);
        $out = isset($assigned[RbacManager::current()->superadminRole]) ? [RbacManager::t('Superadministrator')] : [];
        foreach (self::roleList() as $name => $title) {
            if (isset($assigned[$name])) {
                $out[] = $title;
            }
        }
        return $out;
    }

    /** ids of staff members (a staff role or superadmin) */
    public static function staffIds(): array
    {
        $names = array_merge(array_keys(self::roleList()), [RbacManager::current()->superadminRole]);
        $auth = Yii::$app->authManager;
        return array_map('intval', (new Query())->select('user_id')->distinct()->from($auth->assignmentTable)
            ->where(['item_name' => $names])->column($auth->db));
    }

    public static function superadminIds(): array
    {
        return RbacManager::current()->superadminIds();
    }

    public function save(): bool
    {
        if (!$this->validate()) {
            return false;
        }
        $m = RbacManager::current();
        $me = (int)Yii::$app->user->id;
        $tx = Yii::$app->db->beginTransaction();
        try {
            $user = $this->user ?? $m->findUserByLogin((string)$this->email);
            $existed = $user !== null;
            if ($user === null) {
                $user = $m->createUser();
            }
            $user->{$m->emailAttribute} = $this->email;
            if ($m->nameAttribute !== null) {
                if ($this->username !== null && $this->username !== '') {
                    $user->{$m->nameAttribute} = $this->username;
                } elseif (!$existed) {
                    $user->{$m->nameAttribute} = $this->email;
                }
            }
            $passwordChanged = $existed && $this->password !== null && $this->password !== '';
            if ($this->password !== null && $this->password !== '') {
                $m->setPassword($user, $this->password, $existed ? 'staff' : 'create');
            }
            if (!$existed && $m->statusAttribute !== null) {
                $user->{$m->statusAttribute} = $m->activeStatus;
            }
            if (!$user->save()) {
                $this->addErrors($user->getErrors());
                $tx->rollBack();
                return false;
            }
            $this->user = $user;
            $id = (int)$user->getPrimaryKey();

            // the superadmin role cannot be taken from oneself or from the last superadmin
            $isSuper = isset(Yii::$app->authManager->getAssignments($id)[$m->superadminRole]);
            if ($isSuper && !$this->superadmin) {
                if ($id === $me) {
                    $this->addError('superadmin', RbacManager::t('You cannot remove the superadministrator role from yourself.'));
                    $tx->rollBack();
                    return false;
                }
                if (count(self::superadminIds()) <= 1) {
                    $this->addError('superadmin', RbacManager::t('This is the last superadministrator.'));
                    $tx->rollBack();
                    return false;
                }
            }
            $this->applyRoles($id, $this->superadmin ? array_merge((array)$this->roles, [$m->superadminRole]) : (array)$this->roles);
            $tx->commit();
            if ($passwordChanged && $m->isStaff($id)) {
                $m->getNotifier()->passwordChanged($user, 'staff');
            }
            return true;
        } catch (\Throwable $e) {
            $tx->rollBack();
            throw $e;
        }
    }

    /** close the access to the admin panel: revoke all staff roles (the site account stays) */
    public static function disable(int $userId): ?string
    {
        if ($userId === (int)Yii::$app->user->id) {
            return RbacManager::t('You cannot disable your own access.');
        }
        if (in_array($userId, self::superadminIds(), true) && count(self::superadminIds()) <= 1) {
            return RbacManager::t('This is the last superadministrator.');
        }
        (new static())->applyRoles($userId, []);
        return null;
    }

    /** assign exactly these staff roles (other roles of the site are not touched) + action log */
    protected function applyRoles(int $userId, array $wanted): void
    {
        $auth = Yii::$app->authManager;
        $staff = array_merge(array_keys(self::roleList()), [RbacManager::current()->superadminRole]);
        $wanted = array_values(array_intersect(array_unique($wanted), $staff));
        $current = array_values(array_intersect(array_keys($auth->getAssignments($userId)), $staff));
        $add = array_diff($wanted, $current);
        $remove = array_diff($current, $wanted);
        foreach ($remove as $name) {
            $auth->revoke($auth->getRole($name), $userId);
        }
        foreach ($add as $name) {
            $auth->assign($auth->getRole($name), $userId);
        }
        $audit = Audit::instance();
        if (($add || $remove) && $audit !== null) {
            sort($current);
            sort($wanted);
            $audit->change('auth_assignment', $userId, 'update', ['roles' => [implode(', ', $current), implode(', ', $wanted)]]);
        }
    }
}
