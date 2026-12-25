<?php

namespace yura1976\rbac\reset;

use Yii;
use yii\base\BaseObject;
use yii\db\Query;
use yura1976\rbac\RbacManager;

/**
 * Password reset codes in the table `staff_reset_code` (migration of the package) and e-mail by the `mailer` component.
 * A code is valid {@see $ttl} seconds, {@see $maxAttempts} wrong entries, a new code not earlier than {@see $resendAfter}
 * seconds, at most {@see $maxPerDay} codes a day per account; requests from one IP — {@see $ipLimit} per hour (cache).
 */
class DbResetCodeProvider extends BaseObject implements ResetCodeProviderInterface
{
    public $table = '{{%staff_reset_code}}';
    public $length = 6;
    public $ttl = 900;
    public $maxAttempts = 5;
    public $resendAfter = 60;
    public $maxPerDay = 5;
    /** @var int requests per hour from one IP (0 — no limit) */
    public $ipLimit = 20;
    /** @var string|null mail views path (text view `reset-code`) */
    public $viewPath;
    /** @var string|array|null sender; null — params `senderEmail`, `supportEmail` or `adminEmail` */
    public $from;

    public function codeLength(): int
    {
        return $this->length;
    }

    public function maxAttempts(): int
    {
        return $this->maxAttempts;
    }

    public function resendAfter(): int
    {
        return $this->resendAfter;
    }

    public function ttlMinutes(): int
    {
        return intdiv($this->ttl, 60);
    }

    private function ipKey(): string
    {
        $req = Yii::$app->request;
        return 'rbac-reset-ip:' . ($req instanceof \yii\web\Request ? (string)$req->userIP : 'cli');
    }

    public function throttled(): ?string
    {
        if ($this->ipLimit <= 0 || !Yii::$app->has('cache')) {
            return null;
        }
        return (int)Yii::$app->cache->get($this->ipKey()) >= $this->ipLimit
            ? RbacManager::t('Too many requests. Try again in an hour.') : null;
    }

    public function hit(): void
    {
        if ($this->ipLimit > 0 && Yii::$app->has('cache')) {
            $cache = Yii::$app->cache;
            $cache->set($this->ipKey(), (int)$cache->get($this->ipKey()) + 1, 3600);
        }
    }

    public function send($user): void
    {
        $this->hit();
        $uid = (int)$user->getPrimaryKey();
        $db = Yii::$app->db;
        $row = (new Query())->from($this->table)->where(['user_id' => $uid])->one();
        $now = time();
        if ($row && $now - (int)$row['sent_at'] < $this->resendAfter) {
            return;
        }
        $day = (int)floor($now / 86400);
        $sentToday = $row && (int)$row['day'] === $day ? (int)$row['sent_today'] : 0;
        if ($sentToday >= $this->maxPerDay) {
            return;
        }
        $code = str_pad((string)random_int(0, 10 ** $this->length - 1), $this->length, '0', STR_PAD_LEFT);
        $data = ['code_hash' => Yii::$app->security->generatePasswordHash($code), 'expires_at' => $now + $this->ttl, 'attempts' => 0,
            'sent_at' => $now, 'day' => $day, 'sent_today' => $sentToday + 1];
        if ($row) {
            $db->createCommand()->update($this->table, $data, ['user_id' => $uid])->execute();
        } else {
            $db->createCommand()->insert($this->table, ['user_id' => $uid] + $data)->execute();
        }
        $this->mail($user, $code);
    }

    public function check($user, string $code): ?string
    {
        $uid = (int)$user->getPrimaryKey();
        $row = (new Query())->from($this->table)->where(['user_id' => $uid])->one();
        if (!$row || $row['code_hash'] === null || (int)$row['expires_at'] < time()) {
            return RbacManager::t('The code has expired. Request a new one.');
        }
        if ((int)$row['attempts'] >= $this->maxAttempts) {
            return RbacManager::t('Wrong code. No attempts left — request a new code.');
        }
        if (!Yii::$app->security->validatePassword(preg_replace('/\D/', '', $code), $row['code_hash'])) {
            $attempts = (int)$row['attempts'] + 1;
            Yii::$app->db->createCommand()->update($this->table, ['attempts' => $attempts], ['user_id' => $uid])->execute();
            $left = $this->maxAttempts - $attempts;
            return $left > 0 ? RbacManager::t('Wrong code. Attempts left: {n}.', ['n' => $left])
                : RbacManager::t('Wrong code. No attempts left — request a new code.');
        }
        Yii::$app->db->createCommand()->update($this->table, ['code_hash' => null, 'expires_at' => 0], ['user_id' => $uid])->execute();
        return null;
    }

    protected function mail($user, string $code): void
    {
        $m = RbacManager::current();
        try {
            $mailer = Yii::$app->mailer;
            $saved = [$mailer->viewPath, $mailer->htmlLayout, $mailer->textLayout];
            $mailer->viewPath = $this->viewPath ?? dirname(__DIR__) . '/mail';
            if ($this->viewPath === null) {
                // the package views are plain text without the layouts of the application
                $mailer->htmlLayout = $mailer->textLayout = false;
            }
            try {
                $message = $mailer->compose(['text' => 'reset-code'], ['code' => $code, 'minutes' => $this->ttlMinutes(), 'user' => $user]);
            } finally {
                [$mailer->viewPath, $mailer->htmlLayout, $mailer->textLayout] = $saved;
            }
            $p = Yii::$app->params;
            $from = $this->from ?? ($p['senderEmail'] ?? $p['supportEmail'] ?? $p['adminEmail'] ?? null);
            if ($from !== null) {
                $message->setFrom(is_string($from) ? [$from => Yii::$app->name] : $from);
            }
            $message->setTo($user->{$m->emailAttribute})->setSubject(RbacManager::t('Password reset code'))->send();
        } catch (\Throwable $e) {
            Yii::error('rbac reset code mail: ' . $e->getMessage(), __METHOD__);
        }
    }
}
