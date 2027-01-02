<?php

namespace divengine;

/**
 * Divengine PHP Ajax Mapping
 *
 * Server instance
 *
 * Mapping PHP data, functions and methods in JavaScript
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation.
 *
 * This program is distributed in the hope that it will be useful, but
 * WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY
 * or FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License
 *
 * You should have received a copy of the GNU General Public License
 * along with this program as the file LICENSE.txt; if not, please see
 * http://www.gnu.org/licenses/gpl.txt.
 *
 * @author  Rafa Rodriguez <rafageist@hotmail.com>
 * @version 2.0.0
 *
 */
if (!defined("DIV_AJAX_MAPPING_ACCESS_DENIED_HOST")) {
    define("DIV_AJAX_MAPPING_ACCESS_DENIED_HOST", "DIV_AJAX_MAPPING_ACCESS_DENIED_HOST");
    define("DIV_AJAX_MAPPING_ACCESS_DENIED_USER", "DIV_AJAX_MAPPING_ACCESS_DENIED_USER");
    define("DIV_AJAX_MAPPING_LOGIN_SUCCESSFUL", "DIV_AJAX_MAPPING_LOGIN_SUCCESSFUL");
    define("DIV_AJAX_MAPPING_LOGIN_FAILED", "DIV_AJAX_MAPPING_LOGIN_FAILED");
    define("DIV_AJAX_MAPPING_LOGOUT_SUCCESSFUL", "DIV_AJAX_MAPPING_LOGOUT_SUCCESSFUL");
    define("DIV_AJAX_MAPPING_METHOD_EXECUTED", "DIV_AJAX_MAPPING_METHOD_EXECUTED");
    define("DIV_AJAX_MAPPING_METHOD_NOT_EXISTS", "DIV_AJAX_MAPPING_METHOD_NOT_EXISTS");
    define("DIV_AJAX_MAPPING_BAD_REQUEST", "DIV_AJAX_MAPPING_BAD_REQUEST");
}

use ReflectionClass;
use ReflectionFunction;
use ReflectionObject;
use Exception;

/**
 * How to use?
 *
 * $server = new ajaxmap(); // Server instance
 * $server->addMethod("getEnterprise"); // Add a function
 * $server->addMethod("Company::getEmployees", false, true); // Add a static method that needs checkMethodAccess()
 * $server->addData("Company", ["name" => "My Company", "phone" => "(444)-485758"]); // Add some data
 * $server->go();
 *
 * The protocol is JSON. A call is a POST with a JSON body and the X-Ajaxmap header,
 * which a form or a page of another site cannot send without the server's consent
 * (CORS), so calls cannot be forged from another site. Nothing the client sends is
 * unserialized or evaluated: each argument is a JSON value, and only the methods the
 * server registered can be called.
 */
class ajaxmap
{
    /** The header every call must carry */
    public const HEADER = 'X-Ajaxmap';

    private string $__version = "2.0.0";

    /** @var array<string, array{security: bool, hosts: array<int, array{from: string, to: string}>, name: string, params: array<int, string>, params_complex: bool, include: string|array<int, string>|null, namespace: string|null}> */
    private array $methods = [];

    /** @var array<string, mixed> */
    private array $data = [];

    public ?string $name = null;

    public function __construct(string $name = "ajaxmap")
    {
        $this->name = $name;
    }

    public function getVersion(): string
    {
        return $this->__version;
    }

    /**
     * Add data
     *
     * @param string $var
     * @param mixed $value
     */
    public function addData(string $var, mixed $value): void
    {
        $var = str_replace(" ", "_", $var);
        $this->data[$var] = $value;
    }

    /**
     * Register a function, a public static method (Class::method) or a public method of this server
     *
     * @param string $name
     * @param boolean $params_complex the JavaScript function takes one object with the parameters
     * @param boolean $security the call needs checkMethodAccess() to return true
     * @param array<int, array{from: string, to: string}> $hosts IP ranges allowed to call it; empty means any
     * @param string|array<int, string>|null $include files to include before the call
     * @param string|null $namespace another name for it in JavaScript
     *
     * @throws \ReflectionException if the class does not exist.
     * @throws Exception when the method is not public and static, or the name is not callable
     */
    public function addMethod(string $name, bool $params_complex = false, bool $security = false, array $hosts = [], string|array|null $include = null, ?string $namespace = null): void
    {
        $params = [];
        $class_name = '';

        if (str_contains($name, "::")) {
            $parts = explode("::", $name, 2);
            $class_name = $parts[0];
            $name = $parts[1];
            if (!class_exists($class_name)) {
                throw new \ReflectionException("Class $class_name does not exist");
            }
            $r = new ReflectionClass($class_name);
            if (!$r->hasMethod($name)) {
                throw new Exception("-- $class_name::$name -- does not exist");
            }
            $m = $r->getMethod($name);
            if (!$m->isStatic() || !$m->isPublic()) {
                throw new Exception("-- $class_name::$name -- is not a static or public method");
            }
            foreach ($m->getParameters() as $param) {
                $params[] = $param->getName();
            }
            $class_name .= '::';
        } elseif (function_exists($name)) {
            foreach ((new ReflectionFunction($name))->getParameters() as $param) {
                $params[] = $param->getName();
            }
        } elseif (method_exists($this, $name) && (new ReflectionObject($this))->getMethod($name)->isPublic()) {
            foreach ((new ReflectionObject($this))->getMethod($name)->getParameters() as $param) {
                $params[] = $param->getName();
            }
        } else {
            throw new Exception("-- $name -- is not a function or a public method of this server");
        }

        $m = [
            "security" => $security,
            "hosts" => $hosts,
            "name" => $class_name . $name,
            "params" => $params,
            "params_complex" => $params_complex,
            "include" => $include,
            "namespace" => $namespace
        ];

        $this->methods[$class_name . $name] = $m;
        if ($namespace !== null && $namespace !== '') {
            $this->methods[$namespace] = $m;
        }
    }

    /**
     * Add the public static methods of a class
     *
     * @param string $class_name
     * @throws Exception
     */
    public function addClass(string $class_name): void
    {
        if (class_exists($class_name)) {
            $r = new ReflectionClass($class_name);
            foreach ($r->getMethods() as $method) {
                if ($method->isStatic() && $method->isPublic()) {
                    $this->addMethod($class_name . "::" . $method->getName());
                }
            }
        }
    }

    /**
     * The mapping: what the JavaScript client builds its functions and data from.
     *
     * @return array{name: string|null, version: string, methods: array<int, array{key: string, class: string|null, name: string, params: array<int, string>, complex: bool}>, data: array<string, mixed>}
     */
    public function describe(): array
    {
        $methods = [];
        foreach ($this->methods as $key => $m) {
            $alias = $m['namespace'] !== null && $m['namespace'] !== '' && $key === $m['namespace'];
            $class = null;
            $name = $key;
            if (!$alias && str_contains($key, '::')) {
                [$class, $name] = explode('::', $key, 2);
            }
            $methods[] = [
                'key' => $key,
                'class' => $class,
                'name' => $name,
                'params' => $m['params'],
                'complex' => $m['params_complex'],
            ];
        }

        return [
            'name' => $this->name,
            'version' => $this->__version,
            'methods' => $methods,
            'data' => $this->data,
        ];
    }

    /**
     * Handle a request, without touching globals or sending anything: go() does that.
     *
     * @param string $httpMethod GET, POST...
     * @param array<mixed> $query the query string ($_GET)
     * @param string|null $contentType the Content-Type header
     * @param string|null $header the X-Ajaxmap header
     * @param string $body the request body
     * @param string $ip the client's IP address
     *
     * @return array{status: int, type: string, body: string, outcome: string}
     */
    public function handle(string $httpMethod, array $query, ?string $contentType, ?string $header, string $body, string $ip): array
    {
        if (isset($query['lib'])) {
            return $this->answer(200, (string) file_get_contents(__DIR__ . '/ajaxmap.js'), DIV_AJAX_MAPPING_METHOD_EXECUTED, 'application/javascript');
        }

        $isAction = isset($query['login']) || isset($query['logout']) || isset($query['execute']);
        if (!$isAction) {
            // the mapping: JSON, which another site cannot read (same-origin policy)
            return $this->answer(200, self::jsonEncode($this->describe()), DIV_AJAX_MAPPING_METHOD_EXECUTED);
        }

        // every action is a POST of JSON with the header: a form or another site cannot send it
        if (strtoupper($httpMethod) !== 'POST' || $header === null || $header === ''
            || $contentType === null || stripos($contentType, 'application/json') !== 0) {
            return $this->error(400, DIV_AJAX_MAPPING_BAD_REQUEST);
        }

        $payload = $body === '' ? [] : json_decode($body, true);
        if (!is_array($payload)) {
            return $this->error(400, DIV_AJAX_MAPPING_BAD_REQUEST);
        }

        if (isset($query['login'])) {
            $username = $payload['username'] ?? null;
            $password = $payload['password'] ?? null;
            if (!is_string($username) || !is_string($password)) {
                return $this->error(400, DIV_AJAX_MAPPING_BAD_REQUEST);
            }
            $r = $this->login($username, $password) === true ? DIV_AJAX_MAPPING_LOGIN_SUCCESSFUL : DIV_AJAX_MAPPING_LOGIN_FAILED;

            return $this->answer(200, self::jsonEncode(['result' => $r]), $r);
        }

        if (isset($query['logout'])) {
            $this->logout();

            return $this->answer(200, self::jsonEncode(['result' => DIV_AJAX_MAPPING_LOGOUT_SUCCESSFUL]), DIV_AJAX_MAPPING_LOGOUT_SUCCESSFUL);
        }

        $method = $query['execute'];
        if (!is_string($method) || !isset($this->methods[$method])) {
            return $this->error(404, DIV_AJAX_MAPPING_METHOD_NOT_EXISTS);
        }

        $args = $payload['args'] ?? [];
        if (!is_array($args)) {
            return $this->error(400, DIV_AJAX_MAPPING_BAD_REQUEST);
        }

        // Check host: the IP must be in one of the ranges, if there are any
        $hosts = $this->methods[$method]['hosts'];
        if (!empty($hosts)) {
            $allowed = false;
            foreach ($hosts as $host) {
                if (self::checkRangeIP($host['from'], $host['to'], $ip)) {
                    $allowed = true;
                    break;
                }
            }
            if (!$allowed) {
                return $this->error(403, DIV_AJAX_MAPPING_ACCESS_DENIED_HOST);
            }
        }

        $namespace = $this->methods[$method]['namespace'] ?? '';
        if ($this->methods[$method]['security'] && !$this->checkMethodAccess($method, (string) $namespace)) {
            return $this->error(403, DIV_AJAX_MAPPING_ACCESS_DENIED_USER);
        }

        return $this->answer(200, self::jsonEncode(['result' => $this->execute($method, $args)]), DIV_AJAX_MAPPING_METHOD_EXECUTED);
    }

    /**
     * Execute a registered method with the arguments of a call, by parameter name
     *
     * @param string $method
     * @param array<mixed> $args
     *
     * @return mixed
     */
    private function execute(string $method, array $args): mixed
    {
        // Execute hook before
        $this->_before($method);

        $m = $this->methods[$method];

        ob_start();
        $include = $m['include'];
        if (is_string($include)) {
            include_once $include;
        } elseif (is_array($include)) {
            foreach ($include as $inc) {
                include_once $inc;
            }
        }
        ob_end_clean();

        $values = [];
        foreach ($m['params'] as $p) {
            $values[] = $args[$p] ?? null;
        }

        $name = $m['name'];
        if (str_contains($name, '::')) {
            [$class, $function] = explode('::', $name, 2);
            $callable = [$class, $function];
        } elseif (function_exists($name)) {
            $callable = $name;
        } else {
            $callable = [$this, $name];
        }

        $result = is_callable($callable) ? call_user_func_array($callable, $values) : null;

        // Execute hook after
        $this->_after($method);

        return $result;
    }

    /**
     * @return array{status: int, type: string, body: string, outcome: string}
     */
    private function answer(int $status, string $body, string $outcome, string $type = 'application/json'): array
    {
        return ['status' => $status, 'type' => $type, 'body' => $body, 'outcome' => $outcome];
    }

    /**
     * @return array{status: int, type: string, body: string, outcome: string}
     */
    private function error(int $status, string $outcome): array
    {
        return $this->answer($status, self::jsonEncode(['error' => $outcome]), $outcome);
    }

    /**
     * Secure is_string
     *
     * @param mixed $value
     *
     * @return boolean
     */
    final public static function isString(mixed $value): bool
    {
        if (is_string($value)) return true;
        if (is_object($value)) if (method_exists($value, "__toString")) return true;

        return false;
    }

    /**
     * JSON Encode
     *
     * @param mixed $data
     *
     * @return string
     */
    final public static function jsonEncode(mixed $data): string
    {
        return (string) json_encode($data, JSON_PRESERVE_ZERO_FRACTION | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_HEX_TAG | JSON_HEX_AMP);
    }

    /**
     * Answer the current request: the library, the mapping, a login, a logout or a call
     *
     * @return string one of the DIV_AJAX_MAPPING_* outcomes
     */
    public function go(): string
    {
        $contentType = $_SERVER['CONTENT_TYPE'] ?? $_SERVER['HTTP_CONTENT_TYPE'] ?? null;
        $header = $_SERVER['HTTP_X_AJAXMAP'] ?? null;
        $httpMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';

        $response = $this->handle(
            is_string($httpMethod) ? $httpMethod : 'GET',
            $_GET,
            is_string($contentType) ? $contentType : null,
            is_string($header) ? $header : null,
            (string) file_get_contents('php://input'),
            self::getClientIPAddress()
        );

        if (!headers_sent()) {
            http_response_code($response['status']);
            header('Content-Type: ' . $response['type'] . '; charset=UTF-8');
        }
        echo $response['body'];

        return $response['outcome'];
    }

    /**
     * Begin a session on server. Override it: by default nobody can log in.
     *
     * @param string $username
     * @param string $password
     *
     * @return boolean
     */
    public function login(string $username, string $password): bool
    {
        return false;
    }

    /**
     * Close session
     */
    public function logout(): bool
    {
        return true;
    }

    /**
     * Verify authentication. Override it with your own check.
     *
     * @return boolean
     */
    public function verifyAuth(): bool
    {
        return false;
    }

    /**
     * Check if the user can call a method registered with $security = true.
     * Override it: by default such methods are denied.
     *
     * @param string $method
     * @param string $namespace
     *
     * @return boolean
     */
    public function checkMethodAccess(string $method, string $namespace = ''): bool
    {
        return false;
    }

    public function register(): bool
    {
        return true;
    }

    /**
     * Before hook
     *
     * @param string $method
     *
     * @return boolean
     */
    public function _before(string $method): bool
    {
        return true;
    }

    /**
     * After hook
     *
     * @param string $method
     *
     * @return boolean
     */
    public function _after(string $method): bool
    {
        return true;
    }

    /**
     * Get the IP address of client (REMOTE_ADDR; headers such as X-Forwarded-For are not trusted)
     *
     * @return string
     */
    final public static function getClientIPAddress(): string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';

        return is_string($ip) ? $ip : '127.0.0.1';
    }

    /**
     * Check that an IP is in a range, IPv4 or IPv6 (both ends and the IP of the same family)
     *
     * @param string $from
     * @param string $to
     * @param string $ip
     *
     * @return boolean
     */
    final public static function checkRangeIP(string $from, string $to, string $ip): bool
    {
        $from = @inet_pton($from);
        $to = @inet_pton($to);
        $ip = @inet_pton($ip);

        if ($from === false || $to === false || $ip === false
            || strlen($from) !== strlen($ip) || strlen($to) !== strlen($ip)) {
            return false;
        }

        return strcmp($ip, $from) >= 0 && strcmp($ip, $to) <= 0;
    }
}
