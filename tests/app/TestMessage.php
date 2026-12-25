<?php

namespace yura1976\rbac\tests\app;

use yii\mail\BaseMessage;

class TestMessage extends BaseMessage
{
    public $data = [];

    public function getCharset() { return $this->data['charset'] ?? 'utf-8'; }
    public function setCharset($charset) { $this->data['charset'] = $charset; return $this; }
    public function getFrom() { return $this->data['from'] ?? null; }
    public function setFrom($from) { $this->data['from'] = $from; return $this; }
    public function getTo() { return $this->data['to'] ?? null; }
    public function setTo($to) { $this->data['to'] = $to; return $this; }
    public function getReplyTo() { return $this->data['replyTo'] ?? null; }
    public function setReplyTo($replyTo) { $this->data['replyTo'] = $replyTo; return $this; }
    public function getCc() { return $this->data['cc'] ?? null; }
    public function setCc($cc) { $this->data['cc'] = $cc; return $this; }
    public function getBcc() { return $this->data['bcc'] ?? null; }
    public function setBcc($bcc) { $this->data['bcc'] = $bcc; return $this; }
    public function getSubject() { return $this->data['subject'] ?? null; }
    public function setSubject($subject) { $this->data['subject'] = $subject; return $this; }
    public function setTextBody($text) { $this->data['text'] = $text; return $this; }
    public function setHtmlBody($html) { $this->data['html'] = $html; return $this; }
    public function attach($fileName, array $options = []) { return $this; }
    public function attachContent($content, array $options = []) { return $this; }
    public function embed($fileName, array $options = []) { return ''; }
    public function embedContent($content, array $options = []) { return ''; }
    public function toString() { return (string)($this->data['text'] ?? ''); }
}
