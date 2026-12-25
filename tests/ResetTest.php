<?php

namespace yura1976\rbac\tests;

use Yii;
use yura1976\rbac\models\StaffResetCodeForm;
use yura1976\rbac\models\StaffResetRequestForm;
use yura1976\rbac\RbacManager;
use yura1976\rbac\tests\app\User;

class ResetTest extends TestCase
{
    public function testResetByCode()
    {
        $boss = $this->createUser('boss@example.com', ['superadmin']);
        $u = $this->createUser('staff@example.com', ['admin'], 'old-password-1');
        $f = new StaffResetRequestForm(['email' => 'staff@example.com']);
        $this->assertNull($f->sendCode());
        $mail = Yii::$app->mailer->sent;
        $this->assertCount(1, $mail);
        $this->assertSame('staff@example.com', $mail[0]->getTo());
        $this->assertTrue((bool)preg_match('/(\d{6})/', $mail[0]->toString(), $m));
        $code = $m[1];

        $pending = ['email' => 'staff@example.com'];
        $wrong = new StaffResetCodeForm(['code' => $code === '000000' ? '111111' : '000000', 'password' => 'new-password-1', 'repassword' => 'new-password-1']);
        $this->assertNull($wrong->reset($pending));
        $this->assertSame('Wrong code. Attempts left: 4.', $wrong->getFirstError('code'));

        $ok = new StaffResetCodeForm(['code' => $code, 'password' => 'new-password-1', 'repassword' => 'new-password-1']);
        $this->assertNotNull($ok->reset($pending), json_encode($ok->errors));
        $this->assertTrue(Yii::$app->security->validatePassword('new-password-1', User::findOne($u->id)->password_hash));
        $to = array_map(function ($msg) { return $msg->getTo(); }, Yii::$app->mailer->sent);
        $this->assertContains('boss@example.com', $to, 'superadmins are alerted');
    }

    public function testNoCodeForNonStaffAndSameAnswer()
    {
        $this->createUser('site@example.com');
        $f = new StaffResetRequestForm(['email' => 'site@example.com']);
        $this->assertNull($f->sendCode(), 'the answer does not reveal the account');
        $this->assertCount(0, Yii::$app->mailer->sent);
        $this->assertNull(StaffResetRequestForm::findStaff('site@example.com'));
        $pending = ['email' => 'site@example.com'];
        $form = new StaffResetCodeForm(['code' => '123456', 'password' => 'new-password-1', 'repassword' => 'new-password-1']);
        $this->assertNull($form->reset($pending));
        $this->assertSame(1, $pending['fails']);
        $this->assertSame(6, RbacManager::current()->getResetCodes()->codeLength());
    }
}
