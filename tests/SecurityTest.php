<?php

namespace yura1976\rbac\tests;

use Yii;
use yii\console\ExitCode;
use yura1976\audit\models\AuditChange;
use yura1976\audit\models\AuditEvent;
use yura1976\rbac\components\TwoFactor;
use yura1976\rbac\helpers\Totp;
use yura1976\rbac\models\RbacSetting;
use yura1976\rbac\models\SecurityForm;
use yura1976\rbac\RbacManager;
use yura1976\rbac\tests\app\ConsoleStaffController;

/** 1.1: page «Security» (roles that must use 2FA), voluntary 2FA, console staff/password */
class SecurityTest extends TestCase
{
    /** a superadmin with 2FA, logged in; returns [user, secret, backup codes] */
    private function boss(): array
    {
        $boss = $this->createUser('boss@example.com', ['superadmin']);
        $secret = Totp::newSecret();
        $codes = TwoFactor::enable($boss->id, $secret, Totp::step() - 5);
        $this->login($boss);
        return [$boss, $secret, $codes];
    }

    private function code(string $secret): string
    {
        return Totp::code($secret, Totp::step());
    }

    public function testConfigUntilChanged()
    {
        $this->assertSame(['superadmin'], TwoFactor::roles());
        $this->assertNull(RbacManager::current()->twoFactorRolesSetting());
        $this->createRole('reader', ['orders' => ['view']]);
        $list = SecurityForm::roleList();
        $this->assertSame('Superadministrator', $list['superadmin']);
        $this->assertSame('Reader', $list['reader']);
        $this->assertArrayHasKey('admin', $list);
    }

    public function testChangeNeedsCodeAndIsLoggedAndMailed()
    {
        [$boss, $secret, $codes] = $this->boss();
        $this->createRole('reader', ['orders' => ['view']]);
        $f = new SecurityForm(['roles' => ['superadmin', 'reader'], 'code' => '000000']);
        $this->assertFalse($f->save(), 'wrong code');
        $this->assertNull(RbacSetting::findOne(RbacSetting::TWO_FACTOR_ROLES));
        $f = new SecurityForm(['roles' => ['superadmin', 'reader'], 'code' => '']);
        $this->assertFalse($f->save(), 'no code');

        Yii::$app->mailer->sent = [];
        $f = new SecurityForm(['roles' => ['superadmin', 'reader'], 'code' => $this->code($secret)]);
        $this->assertTrue($f->save(), json_encode($f->errors));
        $this->assertSame(['reader', 'superadmin'], TwoFactor::roles());
        $change = AuditChange::find()->where(['table_name' => 'rbac_setting', 'action' => 'update'])->one();
        $this->assertNotNull($change);
        $this->assertStringContainsString('Reader', (string)$change->changes, 'role titles in the log');
        $this->assertCount(1, Yii::$app->mailer->sent, 'e-mail to the superadmin');
        $this->assertSame('boss@example.com', Yii::$app->mailer->sent[0]->getTo());
        $this->assertStringContainsString('Reader', Yii::$app->mailer->sent[0]->toString());

        // removing the requirement — also only by a code; a backup code works too
        $f = new SecurityForm(['roles' => [], 'code' => $codes[0]]);
        $this->assertTrue($f->save());
        $this->assertSame([], TwoFactor::roles());
        $this->assertFalse(TwoFactor::required($boss->id));

        // return as in the config
        $f = new SecurityForm(['code' => $codes[1]]);
        $this->assertTrue($f->save(true));
        $this->assertNull(RbacSetting::findOne(RbacSetting::TWO_FACTOR_ROLES));
        $this->assertSame(['superadmin'], TwoFactor::roles());

        // no codes and secrets in the log
        foreach (AuditChange::find()->all() as $c) {
            $this->assertStringNotContainsString($secret, (string)$c->changes);
            $this->assertStringNotContainsString($codes[0], (string)$c->changes);
        }
    }

    public function testSuperadminWithout2faCannotChange()
    {
        $boss = $this->createUser('boss@example.com', ['superadmin']);
        $this->login($boss);
        $f = new SecurityForm(['roles' => [], 'code' => '123456']);
        $this->assertFalse($f->save());
        $this->assertStringContainsString('Set up two-factor login', $f->getFirstError('code'));
        $this->assertSame(['superadmin'], TwoFactor::roles());

        $this->createRole('reader', ['orders' => ['view']]);
        $reader = $this->createUser('reader@example.com', ['reader']);
        $this->login($reader);
        $f = new SecurityForm(['roles' => [], 'code' => '123456']);
        $this->assertFalse($f->save(), 'not a superadmin');
    }

    public function testSecurityPageThroughTheFilter()
    {
        [$boss, $secret] = $this->boss();
        Yii::$app->layout = false;
        $html = $this->runRoute('sections/security');
        $this->assertStringContainsString('rbac-security-form', $html);
        $this->runRoute('sections/security', 'POST', ['SecurityForm' => ['roles' => ['superadmin', 'admin'], 'code' => $this->code($secret)], 'do' => 'save']);
        $this->assertSame(['admin', 'superadmin'], TwoFactor::roles());
        $event = AuditEvent::find()->where(['kind' => 'change'])->orderBy(['id' => SORT_DESC])->one();
        $this->assertNotNull($event);
        $this->assertStringNotContainsString($secret, (string)$event->params);
        $this->assertStringNotContainsString($this->code($secret), (string)$event->params, 'the code is hidden in the request params');

        $this->createRole('reader', ['orders' => ['view']]);
        $this->login($this->createUser('reader@example.com', ['reader']));
        $this->expectException(\yii\web\ForbiddenHttpException::class);
        $this->runRoute('sections/security');
    }

    public function testRoleRequirementAtLoginAndForLoggedInStaff()
    {
        [$boss, $secret] = $this->boss();
        $this->createRole('reader', ['orders' => ['view']]);
        $reader = $this->createUser('reader@example.com', ['reader']);
        $this->assertSame([null, false], TwoFactor::startLogin($reader, false));

        $f = new SecurityForm(['roles' => ['superadmin', 'reader'], 'code' => $this->code($secret)]);
        $this->assertTrue($f->save());
        $this->assertSame(['setup', false], TwoFactor::startLogin($reader, false), 'set up at the next login');

        // already logged in — sent to the own 2FA page at the next request
        RbacManager::current()->enforceTwoFactor = true;
        $this->login($reader);
        Yii::$app->response->clear();
        $result = $this->runRoute('orders/index');
        $this->assertNotSame('list', $result);
        $this->assertSame(302, Yii::$app->response->statusCode);
        $this->assertStringContainsString('two-factor', (string)Yii::$app->response->headers->get('location'));

        // set up — works again
        TwoFactor::enable($reader->id, Totp::newSecret(), 0);
        Yii::$app->response->clear();
        $this->assertSame('list', $this->runRoute('orders/index'));
        $this->assertSame(0, (int)TwoFactor::row($reader->id)['voluntary'], 'set up because of the role');

        // requirement off — the code is not asked, the key stays
        $this->login($boss);
        $f = new SecurityForm(['roles' => ['superadmin'], 'code' => Totp::code($secret, Totp::step() + 1)]);
        $this->assertTrue($f->save(), json_encode($f->errors));
        $this->assertSame([null, false], TwoFactor::startLogin($reader, false));
        $this->assertTrue(TwoFactor::enabled($reader->id), 'the key stays');
    }

    public function testVoluntaryTwoFactor()
    {
        $this->createRole('reader', ['orders' => ['view']]);
        $reader = $this->createUser('reader@example.com', ['reader']);
        $secret = Totp::newSecret();
        TwoFactor::enable($reader->id, $secret, Totp::step() - 5);
        $this->assertSame(1, (int)TwoFactor::row($reader->id)['voluntary']);
        $this->assertSame(['code', false], TwoFactor::startLogin($reader, false), 'voluntary 2FA is asked at login');
        TwoFactor::trustDevice($reader);
        $_COOKIE = [];
        foreach (Yii::$app->response->cookies as $c) {
            Yii::$app->request->cookies->readOnly = false;
            Yii::$app->request->cookies->add($c);
        }
        $this->assertSame([null, true], TwoFactor::startLogin($reader, false), 'trusted device works as well');

        // disable on the own page: by the current code
        $this->login($reader);
        Yii::$app->layout = false;
        $this->runRoute('staff/two-factor', 'POST', ['do' => 'disable', 'TwoFactorForm' => ['code' => '000000']]);
        $this->assertTrue(TwoFactor::enabled($reader->id), 'wrong code — not disabled');
        $this->runRoute('staff/two-factor', 'POST', ['do' => 'disable', 'TwoFactorForm' => ['code' => Totp::code($secret, Totp::step())]]);
        $this->assertFalse(TwoFactor::enabled($reader->id));
        $this->assertSame([null, false], TwoFactor::startLogin($reader, false));
    }

    public function testRequiredTwoFactorCannotBeDisabledByTheUser()
    {
        [$boss, $secret] = $this->boss();
        Yii::$app->layout = false;
        $this->runRoute('staff/two-factor', 'POST', ['do' => 'disable', 'TwoFactorForm' => ['code' => $this->code($secret)]]);
        $this->assertTrue(TwoFactor::enabled($boss->id));
    }

    public function testAskAgainAfterTheRequirementWasRemoved()
    {
        $this->createRole('reader', ['orders' => ['view']]);
        $reader = $this->createUser('reader@example.com', ['reader']);
        Yii::$app->params['twoFactorRoles'] = ['reader'];
        TwoFactor::enable($reader->id, Totp::newSecret(), 0);
        Yii::$app->params['twoFactorRoles'] = ['superadmin'];
        $this->assertSame([null, false], TwoFactor::startLogin($reader, false));
        $this->login($reader);
        Yii::$app->layout = false;
        $this->runRoute('staff/two-factor', 'POST', ['do' => 'ask']);
        $this->assertSame(['code', false], TwoFactor::startLogin($reader, false));
    }

    public function testConsolePassword()
    {
        $boss = $this->createUser('boss@example.com', ['superadmin']);
        TwoFactor::enable($boss->id, Totp::newSecret(), 0);
        $this->createRole('reader', ['orders' => ['view']]);
        $reader = $this->createUser('reader@example.com', ['reader'], 'old-password-1');
        TwoFactor::enable($reader->id, Totp::newSecret(), 0);
        $this->login($reader);
        TwoFactor::trustDevice($reader);
        $key = $reader->auth_key;
        $c = new ConsoleStaffController('staff', Yii::$app);

        $c->tty = false;
        $this->assertSame(ExitCode::USAGE, $c->actionPassword('reader@example.com'));
        $this->assertStringContainsString('TTY', $c->out);

        $c->tty = true;
        $c->input = ['short', 'short'];
        $this->assertSame(ExitCode::DATAERR, $c->actionPassword('reader@example.com'));
        $c->input = ['new-password-123', 'other-password-123'];
        $this->assertSame(ExitCode::DATAERR, $c->actionPassword('reader@example.com'));
        $this->assertSame(ExitCode::DATAERR, $c->actionPassword('nobody@example.com'));

        Yii::$app->mailer->sent = [];
        $c->input = ['new-password-123', 'new-password-123'];
        $c->out = '';
        $this->assertSame(ExitCode::OK, $c->actionPassword('reader@example.com'));
        $this->assertStringNotContainsString('new-password-123', $c->out, 'the password is not printed');
        $u = \yura1976\rbac\tests\app\User::findOne($reader->id);
        $this->assertTrue(Yii::$app->security->validatePassword('new-password-123', $u->password_hash));
        $this->assertNotSame($key, $u->auth_key, 'logged out everywhere');
        $this->assertTrue(TwoFactor::enabled($reader->id), '2FA stays');
        $this->assertSame([], TwoFactor::devices($reader->id), 'trusted devices forgotten');
        $subjects = array_map(function ($m) { return $m->getSubject(); }, Yii::$app->mailer->sent);
        $this->assertContains('A staff password was changed by the console command', $subjects, 'superadmins are alerted');
        foreach (AuditChange::find()->where(['table_name' => 'user'])->all() as $ch) {
            $this->assertStringNotContainsString($u->password_hash, (string)$ch->changes, 'the hash is hidden');
            $this->assertStringNotContainsString('new-password-123', (string)$ch->changes);
        }
        $this->assertSame(1, (int)AuditEvent::find()->where(['kind' => 'password_reset'])->count());
    }
}
