<?php

namespace yura1976\rbac\tests\app;

/** session in memory (CLI) */
class TestSession extends \yii\web\Session
{
    public function open()
    {
        if (!isset($_SESSION)) {
            $_SESSION = [];
        }
    }

    public function getIsActive()
    {
        return true;
    }

    public function regenerateID($deleteOldSession = false)
    {
    }

    public function close()
    {
    }

    public function destroy()
    {
        $_SESSION = [];
    }
}
