<?php

namespace Melipayamak;

class MelipayamakApi
{
    private $username;
    private $password;
    private $baseUrl = 'http://api.payamak-panel.com/post/send.asmx';

    public function __construct($username, $password)
    {
        $this->username = $username;
        $this->password = $password;
    }

    public function sms()
    {
        return new SMS($this->username, $this->password, $this->baseUrl);
    }
}
