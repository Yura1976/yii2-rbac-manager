<?php

namespace yura1976\rbac\tests;

use Yii;
use yura1976\audit\models\AuditEvent;
use yura1976\rbac\components\TwoFactor;
use yura1976\rbac\helpers\Totp;

class TwoFactorTest extends TestCase
{
    public function testTotpRfc6238()
    {
        // RFC 6238 appendix B, SHA1, 8 digits
        $key = '12345678901234567890';
        foreach ([59 => '94287082', 1111111109 => '07081804', 1234567890 => '89005924', 2000000000 => '69279037'] as $t => $code) {
            $this->assertSame($code, Totp::codeForKey($key, intdiv($t, 30), 8));
        }
        $this->assertSame($key, Totp::base32Decode(Totp::base32Encode($key)));
        $s = Totp::newSecret();
        $now = 1766400000;
        $this->assertSame(Totp::step($now), Totp::verify($s, Totp::code($s, Totp::step($now)), null, $now));
        $this->assertNull(Totp::verify($s, Totp::code($s, Totp::step($now) - 2), null, $now));
        $this->assertNull(Totp::verify($s, Totp::code($s, Totp::step($now)), Totp::step($now), $now), 'same step twice');
    }

    public function testRequiredByRoles()
    {
        $boss = $this->createUser('boss@example.com', ['superadmin']);
        $admin = $this->createUser('admin@example.com', ['admin']);
        $this->assertTrue(TwoFactor::required($boss->id));
        $this->assertFalse(TwoFactor::required($admin->id));
        Yii::$app->params['twoFactorRoles'] = [];
        $this->assertFalse(TwoFactor::required($boss->id));
    }

    public function testEnableCheckBackupAndLock()
    {
        $u = $this->createUser('boss@example.com', ['superadmin']);
        $secret = Totp::newSecret();
        $codes = TwoFactor::enable($u->id, $secret, Totp::step() - 2);
        $this->assertCount(10, $codes);
        $this->assertNotSame($secret, TwoFactor::row($u->id)['secret'], 'the secret is encrypted');
        $this->assertSame($secret, TwoFactor::decrypt(TwoFactor::row($u->id)['secret']));

        $this->assertSame(['totp', null], TwoFactor::check($u->id, Totp::code($secret, Totp::step())));
        $this->assertSame('backup', TwoFactor::check($u->id, $codes[0])[0]);
        $this->assertSame(9, TwoFactor::backupLeft($u->id));
        $this->assertNull(TwoFactor::check($u->id, $codes[0])[0], 'a backup code works once');

        for ($i = 0; $i < 5; $i++) {
            [$method, $error] = TwoFactor::check($u->id, '000000');
        }
        $this->assertNull($method);
        $this->assertStringContainsString('locked', $error);
        $this->assertGreaterThan(time(), (int)TwoFactor::row($u->id)['locked_until']);
        $this->assertGreaterThan(0, (int)AuditEvent::find()->where(['kind' => 'login_failed'])->count());

        TwoFactor::reset($u->id, 'test');
        $this->assertFalse(TwoFactor::enabled($u->id));
        $this->assertSame(0, TwoFactor::backupLeft($u->id));
    }

    public function testStartLogin()
    {
        $u = $this->createUser('boss@example.com', ['superadmin']);
        $this->assertSame(['setup', false], TwoFactor::startLogin($u, false));
        TwoFactor::enable($u->id, Totp::newSecret(), 0);
        $this->assertSame(['code', false], TwoFactor::startLogin($u, false));
        $this->assertSame($u->id, Yii::$app->session->get('staff_2fa_pending')['uid']);
        $admin = $this->createUser('admin@example.com', ['admin']);
        $this->assertSame([null, false], TwoFactor::startLogin($admin, false));
    }
}
