<?php

namespace yura1976\rbac\tests\app;

use yii\mail\BaseMailer;

class TestMailer extends BaseMailer
{
    public $messageClass = TestMessage::class;
    /** @var TestMessage[] */
    public $sent = [];

    protected function sendMessage($message)
    {
        $this->sent[] = $message;
        return true;
    }
}
