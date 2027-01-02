<?php

namespace divengine\tests;

use divengine\ajaxmap;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/fixtures.php';

class AjaxmapTest extends TestCase
{
    /**
     * A call as the JavaScript client sends it
     *
     * @param array<string, mixed> $query
     * @param array<string, mixed> $payload
     * @return array{status: int, type: string, body: string, outcome: string}
     */
    private function post(ajaxmap $server, array $query, array $payload = [], string $ip = '127.0.0.1'): array
    {
        return $server->handle('POST', $query, 'application/json; charset=UTF-8', '2', (string) json_encode($payload), $ip);
    }

    /** @return array<mixed> */
    private function json(string $body): array
    {
        $data = json_decode($body, true);
        $this->assertIsArray($data);

        return $data;
    }

    public function testVersionMatchesComposer(): void
    {
        $composer = $this->json((string) file_get_contents(__DIR__ . '/../composer.json'));
        $this->assertSame($composer['version'], (new ajaxmap())->getVersion());
    }

    public function testTheMappingIsData(): void
    {
        $server = new ajaxmap('demo');
        $server->addMethod('divengine\tests\sum');
        $server->addClass(Encryption::class);
        $server->addData('Server Description', 'An example');

        $response = $server->handle('GET', ['mapping' => ''], null, null, '', '127.0.0.1');
        $this->assertSame(200, $response['status']);
        $this->assertSame('application/json', $response['type']);

        $mapping = $this->json($response['body']);
        $this->assertSame('demo', $mapping['name']);
        $this->assertSame(['key' => 'divengine\tests\sum', 'class' => null, 'name' => 'divengine\tests\sum', 'params' => ['a', 'b'], 'complex' => false], $mapping['methods'][0]);
        $this->assertSame(Encryption::class, $mapping['methods'][1]['class']);
        // only public static methods of a class
        $names = array_column($mapping['methods'], 'name');
        $this->assertContains('getMd5', $names);
        $this->assertNotContains('getSha1', $names);
        $this->assertNotContains('hidden', $names);
        $this->assertSame(['Server_Description' => 'An example'], $mapping['data']);
    }

    public function testCallsByParameterName(): void
    {
        $server = new ajaxmap();
        $server->addMethod('divengine\tests\sum');
        $server->addClass(Encryption::class);

        $response = $this->post($server, ['execute' => 'divengine\tests\sum'], ['args' => ['b' => 3, 'a' => 2]]);
        $this->assertSame(['result' => 5], $this->json($response['body']));
        $this->assertSame(DIV_AJAX_MAPPING_METHOD_EXECUTED, $response['outcome']);

        $response = $this->post($server, ['execute' => Encryption::class . '::getMd5'], ['args' => ['value' => 'x']]);
        $this->assertSame(['result' => md5('x')], $this->json($response['body']));
    }

    public function testAMissingArgumentIsNull(): void
    {
        $server = new ajaxmap();
        $server->addMethod('divengine\tests\describe');

        $response = $this->post($server, ['execute' => 'divengine\tests\describe'], ['args' => []]);
        $this->assertSame(['result' => 'null'], $this->json($response['body']));
    }

    public function testNothingIsUnserialized(): void
    {
        $server = new ajaxmap();
        $server->addMethod('divengine\tests\describe');

        // in 1.x this string became an ArrayObject on the server
        $serialized = serialize(new \ArrayObject(['injected']));
        $response = $this->post($server, ['execute' => 'divengine\tests\describe'], ['args' => ['value' => $serialized]]);
        $this->assertSame(['result' => 'string'], $this->json($response['body']));
    }

    public function testOnlyRegisteredMethodsRun(): void
    {
        $server = new ajaxmap();
        $server->addMethod('divengine\tests\sum');

        foreach (['system', 'divengine\tests\notRegistered', 'phpinfo', Encryption::class . '::getMd5', 'getVersion'] as $method) {
            $response = $this->post($server, ['execute' => $method], ['args' => []]);
            $this->assertSame(404, $response['status'], $method);
            $this->assertSame(['error' => DIV_AJAX_MAPPING_METHOD_NOT_EXISTS], $this->json($response['body']), $method);
        }
    }

    public function testACallMustBeAJsonPostWithTheHeader(): void
    {
        $server = new ajaxmap();
        $server->addMethod('divengine\tests\sum');
        $query = ['execute' => 'divengine\tests\sum'];
        $body = (string) json_encode(['args' => ['a' => 1, 'b' => 2]]);

        $forged = [
            'a GET' => $server->handle('GET', $query, 'application/json', '2', $body, '127.0.0.1'),
            'a form' => $server->handle('POST', $query, 'application/x-www-form-urlencoded', '2', 'a=1&b=2', '127.0.0.1'),
            'no header' => $server->handle('POST', $query, 'application/json', null, $body, '127.0.0.1'),
            'not JSON' => $server->handle('POST', $query, 'application/json', '2', 'a=1', '127.0.0.1'),
            'args not a map' => $server->handle('POST', $query, 'application/json', '2', '{"args": 3}', '127.0.0.1'),
        ];
        foreach ($forged as $case => $response) {
            $this->assertSame(400, $response['status'], $case);
            $this->assertSame(DIV_AJAX_MAPPING_BAD_REQUEST, $response['outcome'], $case);
        }
    }

    public function testSecurityDeniesUnlessTheServerAllows(): void
    {
        $server = new ajaxmap();
        $server->addMethod('divengine\tests\sum', false, true);

        $response = $this->post($server, ['execute' => 'divengine\tests\sum'], ['args' => ['a' => 1, 'b' => 2]]);
        $this->assertSame(403, $response['status']);
        $this->assertSame(['error' => DIV_AJAX_MAPPING_ACCESS_DENIED_USER], $this->json($response['body']));
    }

    public function testLoginAndAccessOfAServer(): void
    {
        $server = new GuardedServer();

        $this->assertSame(DIV_AJAX_MAPPING_ACCESS_DENIED_USER, $this->post($server, ['execute' => 'secret'])['outcome']);

        $failed = $this->post($server, ['login' => ''], ['username' => 'demo', 'password' => 'wrong']);
        $this->assertSame(['result' => DIV_AJAX_MAPPING_LOGIN_FAILED], $this->json($failed['body']));

        $ok = $this->post($server, ['login' => ''], ['username' => 'demo', 'password' => 'demo']);
        $this->assertSame(DIV_AJAX_MAPPING_LOGIN_SUCCESSFUL, $ok['outcome']);
        $this->assertSame(['result' => 'the secret'], $this->json($this->post($server, ['execute' => 'secret'])['body']));
    }

    public function testNobodyCanLogInByDefault(): void
    {
        $response = $this->post(new ajaxmap(), ['login' => ''], ['username' => 'a', 'password' => 'b']);
        $this->assertSame(DIV_AJAX_MAPPING_LOGIN_FAILED, $response['outcome']);
    }

    public function testHostsAnyRangeIPv4AndIPv6(): void
    {
        $server = new ajaxmap();
        $server->addMethod('divengine\tests\sum', false, false, [
            ['from' => '10.0.0.0', 'to' => '10.0.0.255'],
            ['from' => '192.168.0.0', 'to' => '192.168.0.255'],
            ['from' => '2001:db8::', 'to' => '2001:db8::ffff'],
        ]);
        $call = ['execute' => 'divengine\tests\sum'];
        $args = ['args' => ['a' => 1, 'b' => 1]];

        // in 1.x an IP had to be in every range
        $this->assertSame(200, $this->post($server, $call, $args, '10.0.0.5')['status']);
        $this->assertSame(200, $this->post($server, $call, $args, '192.168.0.9')['status']);
        $this->assertSame(200, $this->post($server, $call, $args, '2001:db8::1')['status']);
        $this->assertSame(DIV_AJAX_MAPPING_ACCESS_DENIED_HOST, $this->post($server, $call, $args, '172.16.0.1')['outcome']);
        $this->assertSame(DIV_AJAX_MAPPING_ACCESS_DENIED_HOST, $this->post($server, $call, $args, '2001:db9::1')['outcome']);
    }

    public function testCheckRangeIP(): void
    {
        $this->assertTrue(ajaxmap::checkRangeIP('10.0.0.0', '10.0.0.255', '10.0.0.255'));
        $this->assertFalse(ajaxmap::checkRangeIP('10.0.0.0', '10.0.0.255', '10.0.1.0'));
        $this->assertFalse(ajaxmap::checkRangeIP('10.0.0.0', '10.0.0.255', '::1'));
        $this->assertFalse(ajaxmap::checkRangeIP('10.0.0.0', '10.0.0.255', 'not an ip'));
    }

    public function testANamespaceIsAnotherName(): void
    {
        $server = new ajaxmap();
        $server->addMethod(Encryption::class . '::getMd5', false, false, [], null, 'md5');

        $methods = $this->json($server->handle('GET', [], null, null, '', '127.0.0.1')['body'])['methods'];
        $this->assertSame(['key' => 'md5', 'class' => null, 'name' => 'md5', 'params' => ['value'], 'complex' => false], $methods[1]);
        $this->assertSame(['result' => md5('y')], $this->json($this->post($server, ['execute' => 'md5'], ['args' => ['value' => 'y']])['body']));
    }

    public function testIncludeLoadsAFileBeforeTheCall(): void
    {
        $file = sys_get_temp_dir() . '/ajaxmap-include-' . getmypid() . '.php';
        file_put_contents($file, '<?php function ajaxmap_included_function(): string { return "included"; }');
        try {
            $server = new ajaxmap();
            $server->addMethod('divengine\tests\sum', false, false, [], $file);
            $this->post($server, ['execute' => 'divengine\tests\sum'], ['args' => ['a' => 1, 'b' => 1]]);
            $this->assertTrue(function_exists('ajaxmap_included_function'));
        } finally {
            unlink($file);
        }
    }

    public function testAddMethodRefusesWhatCannotBeCalled(): void
    {
        $server = new ajaxmap();
        foreach (['no_such_function', Encryption::class . '::getSha1', Encryption::class . '::hidden', Encryption::class . '::missing'] as $name) {
            try {
                $server->addMethod($name);
                $this->fail("$name was registered");
            } catch (\Exception $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
    }

    public function testTheLibraryIsServed(): void
    {
        $response = (new ajaxmap())->handle('GET', ['lib' => ''], null, null, '', '127.0.0.1');
        $this->assertSame('application/javascript', $response['type']);
        $this->assertStringContainsString('var ajaxmap = function', $response['body']);
        $this->assertStringNotContainsString('eval(', $response['body']);
    }
}
