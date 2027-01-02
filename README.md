# Divengine PHP Ajax Mapping

Mapping PHP data, functions and methods in JavaScript

An open source library for JavaScript and PHP, that
allow mapping the PHP functions, static methods of classes and
arbitrary data when instance a JavaScript class.

With this class you can call a functions and methods via AJAX.

For example:

## Server side

```php
<?php

use divengine\ajaxmap;

function sum($x, $y){
  return $x + $y; 
}

class Enterprise{
  public static function getEmployees(){
      return [
        ["name" => "Thomas Hardy", "salary" => 1500],  
        ["name" => "Christina Berglund", "salary" => 1200] 
      ];  
    } 
}

// Server instance ...

$server = new ajaxmap(); 

// ... Add methods ...

$server->addMethod("sum"); 
$server->addClass("Enterprise"); 

// ... and go!
$server->go(); 
```

## Client side

```xhtml
<script type = "text/javascript" src="server.php?lib"></script>
<script type = "text/javascript">
    var map = new ajaxmap("server.php");
    var sum = map.sum(20, 10);
    var employees = map.Enterprise.getEmployees();
    var firstEmployeeName = employees[0]['name'];
</script>
```

## Security and protocol (2.0)

- **JSON both ways.** A call is a POST with a JSON body, `{"args": {...}}`, with the parameters by name. Nothing the client sends is unserialized or evaluated, and the JavaScript client reads the mapping and the answers with `JSON.parse`.
- **Only what you register runs**: the functions, public static methods and public methods of your server class that you add with `addMethod()` or `addClass()`.
- **No calls from other sites.** Every call, login and logout needs `Content-Type: application/json` and the `X-Ajaxmap` header. A form or a page of another site cannot send them without your consent (CORS), so calls cannot be forged with your users' cookies.
- **`security`: denied unless you allow it.** A method added with `$security = true` runs only when your server's `checkMethodAccess()` returns true; by default it returns false. `login()` returns false until you override it. The credentials travel in the body of a POST, not in the URL.
- **Hosts.** `$hosts` is a list of ranges, `['from' => ..., 'to' => ...]`, IPv4 or IPv6; a client must be in one of them. The IP is `REMOTE_ADDR`.

```php
class MyServer extends ajaxmap
{
    public function login(string $username, string $password): bool
    {
        // check your users, then remember the login, for example in $_SESSION
    }

    public function checkMethodAccess(string $method, string $namespace = ''): bool
    {
        return isset($_SESSION['user']);
    }
}
```

Calls are synchronous, as in 1.x. A call that the server refuses returns its constant: `DIV_AJAX_MAPPING_METHOD_NOT_EXISTS`, `DIV_AJAX_MAPPING_ACCESS_DENIED_USER`, `DIV_AJAX_MAPPING_ACCESS_DENIED_HOST` or `DIV_AJAX_MAPPING_BAD_REQUEST`.

Upgrading from 1.x: see [releases/v2.0.0.md](releases/v2.0.0.md).

## Development

Pull requests to `master` run the PHP unit tests (PHPUnit), the JavaScript client against the PHP server (`node --test`), and PHPStan (level 9) in GitHub Actions; the tests and PHPStan must pass to merge.

```bash
composer install
vendor/bin/phpunit
node --test tests/js/ajaxmap.test.js
vendor/bin/phpstan analyse -c phpstan.neon
```

## Releases

A release is a pull request that sets the new `version` in `composer.json` (and the version in `src/ajaxmap.php`) and adds its release note, `releases/v<version>.md`. When it is merged into `master`, GitHub Actions publishes the GitHub release `v<version>` with that note and the source archive. See [releases](releases/README.md).
