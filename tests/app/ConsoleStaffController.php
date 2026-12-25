<?php

namespace yura1976\rbac\tests\app;

/** console staff/password with substituted input: lines of $input, $tty — is there a terminal; output is collected */
class ConsoleStaffController extends \yura1976\rbac\console\StaffController
{
    public $input = [];
    public $tty = true;
    public $out = '';

    protected function isInteractive(): bool
    {
        return $this->tty;
    }

    protected function readSecret(string $prompt): ?string
    {
        $this->out .= $prompt;
        return $this->input ? array_shift($this->input) : null;
    }

    public function stdout($string)
    {
        $this->out .= $string;
        return strlen($string);
    }

    public function stderr($string)
    {
        $this->out .= $string;
        return strlen($string);
    }
}
