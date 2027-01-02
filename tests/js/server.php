<?php
// The server of the JavaScript tests: one request per run, described as JSON on stdin,
// handled by ajaxmap::handle(); prints {status, type, body}.

require __DIR__ . '/../../src/ajaxmap.php';
require __DIR__ . '/../fixtures.php';

use divengine\ajaxmap;
use divengine\tests\Encryption;
use divengine\tests\GuardedServer;

$request = json_decode((string) file_get_contents('php://stdin'), true);
if (!is_array($request)) {
    exit(1);
}

$server = new GuardedServer();
$server->addMethod('divengine\tests\sum');
$server->addMethod('divengine\tests\describe', true);
$server->addClass(Encryption::class);
$server->addData('divengine\tests\Encryption', ['algorithms' => ['md5']]);
$server->addData('Server Description', 'An example');
// the login of GuardedServer lives in the request: each run is a new process
if (($request['session'] ?? false) === true) {
    $server->loggedIn = true;
}

parse_str((string) ($request['query'] ?? ''), $query);
$response = $server->handle(
    (string) ($request['method'] ?? 'GET'),
    $query,
    isset($request['contentType']) ? (string) $request['contentType'] : null,
    isset($request['header']) ? (string) $request['header'] : null,
    (string) ($request['body'] ?? ''),
    '127.0.0.1'
);
echo json_encode(['status' => $response['status'], 'type' => $response['type'], 'body' => $response['body'], 'loggedIn' => $server->loggedIn]);
