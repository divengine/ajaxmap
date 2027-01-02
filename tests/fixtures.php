<?php

namespace divengine\tests;

use divengine\ajaxmap;

function describe(mixed $value): string
{
    return get_debug_type($value);
}

function sum(int $a, int $b): int
{
    return $a + $b;
}

function notRegistered(): string
{
    return 'ran';
}

class Encryption
{
    public static function getMd5(string $value): string
    {
        return md5($value);
    }

    public function getSha1(string $value): string
    {
        return sha1($value);
    }

    private static function hidden(): string
    {
        return 'ran';
    }

    public static function callHidden(): string
    {
        return self::hidden();
    }
}

/** A server with a login and an access check of its own */
class GuardedServer extends ajaxmap
{
    public bool $loggedIn = false;

    public function __construct()
    {
        parent::__construct('guarded');
        $this->addMethod('secret', false, true);
    }

    public function secret(): string
    {
        return 'the secret';
    }

    public function login(string $username, string $password): bool
    {
        $this->loggedIn = $username === 'demo' && $password === 'demo';

        return $this->loggedIn;
    }

    public function checkMethodAccess(string $method, string $namespace = ''): bool
    {
        return $this->loggedIn;
    }
}
