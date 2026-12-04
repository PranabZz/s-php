<?php

session_start();
require_once __DIR__ . '/../vendor/autoload.php';

use App\Controllers\HomeController;
use App\Models\Users;
use Sphp\Core\App;
use Sphp\Core\Database;
use Sphp\Core\Router;
use Sphp\Core\View;

// 1. SQL Injection check on Models::findByID()
$db = new Database(['connection' => 'sqlite', 'database' => ':memory:']);
$db->connection->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, email TEXT UNIQUE, password TEXT, verified INT DEFAULT 0, role TEXT DEFAULT "user")');
$app = new App();
$app->instance('db', $db);

Users::save(['name' => 'Admin', 'email' => 'admin@example.com', 'password' => 'secret']);
assert(Users::findByID(1)['email'] === 'admin@example.com', 'Valid findByID failed');
assert(Users::findByID('1 OR 1=1') === null, 'SQL injection payload must return null');
assert(Users::findByID("0 UNION SELECT 1,'a','b','c',0,'u'") === null, 'UNION SQLi must return null');

// Test controllers & middlewares for Router checks
class SecTestController
{
    public static int $calls = 0;
    public static ?string $seenPassword = null;

    public function save(): void
    {
        self::$calls++;
        self::$seenPassword = $_POST['password'] ?? null;
    }

    public function secret(): void
    {
        self::$calls++;
    }
}

class SecRedirectMiddleware
{
    public function handle(): mixed
    {
        // Simulate GuestMiddleware redirect without exit
        return null;
    }
}

class SecDenyMiddleware
{
    public function handle(): bool
    {
        return false;
    }
}

class SecAllowMiddleware
{
    public function handle(): bool
    {
        return true;
    }
}

// 2. CSRF rejection + array token injection safety + password preservation on POST
$_SESSION['csrf_token'] = 'good-token-123';
$router = new Router();
$router->post('/submit', SecTestController::class, 'save');
$router->post('/api/hook', SecTestController::class, 'save');
$router->get('/guest-only', SecTestController::class, 'secret', SecRedirectMiddleware::class);
$router->get('/forbidden', SecTestController::class, 'secret', SecDenyMiddleware::class);
$router->get('/allowed', SecTestController::class, 'secret', SecAllowMiddleware::class);

// 2a. Missing CSRF blocks controller
SecTestController::$calls = 0;
$_SERVER['REQUEST_METHOD'] = 'POST';
$_SERVER['REQUEST_URI'] = '/submit';
$_POST = ['password' => '  <P@ss&word>  '];
ob_start();
@$router->dispatch();
ob_end_clean();
assert(SecTestController::$calls === 0, 'POST without CSRF must not reach controller');

// 2b. Array CSRF token injection doesn't crash and is rejected
$_POST = ['csrf_token' => ['evil'], 'password' => 'x'];
ob_start();
@$router->dispatch();
ob_end_clean();
assert(SecTestController::$calls === 0, 'Array CSRF token must be rejected');

// 2c. Valid CSRF allows POST AND preserves raw password chars/spaces
$_POST = ['csrf_token' => 'good-token-123', 'password' => '  <P@ss&word>  '];
@$router->dispatch();
assert(SecTestController::$calls === 1, 'Valid CSRF POST must reach controller');
assert(SecTestController::$seenPassword === '  <P@ss&word>  ', 'Router must not mangle passwords on POST');

// 2d. /api/* POST bypasses browser CSRF
SecTestController::$calls = 0;
$_SERVER['REQUEST_URI'] = '/api/hook';
$_POST = ['password' => '<raw>'];
@$router->dispatch();
assert(SecTestController::$calls === 1, 'API POST should not require browser session CSRF');

// 3. Middleware short-circuit checks
SecTestController::$calls = 0;
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/guest-only';
@$router->dispatch();
assert(SecTestController::$calls === 0, 'Redirect middleware returning null must stop controller');

$_SERVER['REQUEST_URI'] = '/forbidden';
ob_start();
@$router->dispatch();
ob_end_clean();
assert(SecTestController::$calls === 0, 'Middleware returning false must stop controller');

$_SERVER['REQUEST_URI'] = '/allowed';
@$router->dispatch();
assert(SecTestController::$calls === 1, 'Middleware returning true must invoke controller');

// 4. All web views with POST forms include csrf_token
foreach ([
    ['login.php', []],
    ['register.php', []],
    ['dashboard.php', ['user' => ['name' => 'Pranab', 'email' => 'p@example.com']]],
    ['dashboard.php', ['user' => ['name' => 'Pranab', 'email' => 'p@example.com'], 'section' => 'settings']],
    ['welcome.php', ['user' => ['name' => 'Pranab', 'email' => 'p@example.com']]],
] as [$view, $data]) {
    ob_start();
    View::render($view, $data);
    $html = ob_get_clean();
    assert(str_contains($html, 'name="csrf_token"'), "Missing csrf_token input in {$view}");
}

// 5. API health & welcome methods exist on HomeController and route starts with /api
assert(method_exists(HomeController::class, 'health'), 'HomeController::health() missing');
assert(method_exists(HomeController::class, 'welcome'), 'HomeController::welcome() missing');
$apiRoutes = file_get_contents(__DIR__ . '/../app/router/api.php');
assert(str_contains($apiRoutes, "'prefix' => '/api'") && str_contains($apiRoutes, "'/health'"), 'api.php must expose /api/health');

echo "OK: all 6 core security & bug fixes verified.\n";
