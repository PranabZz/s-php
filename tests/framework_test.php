<?php

session_start();
require_once __DIR__ . '/../vendor/autoload.php';

use App\Controllers\Authentication\PasswordResetController;
use App\Controllers\Authentication\VerificationController;
use App\Jobs\SendPasswordResetMail;
use App\Middleware\VerifiedUser;
use App\Models\Users;
use Sphp\Auth\PersonalAccessToken;
use Sphp\Cache\Cache;
use Sphp\Core\App;
use Sphp\Core\Database;
use Sphp\Core\Request;
use Sphp\Core\Router;
use Sphp\Core\Validator;
use Sphp\Core\View;
use Sphp\Queue\JobModel;
use Utopia\Auth\Hashes\Bcrypt;
use Utopia\Auth\Proofs\Password;

// Setup isolated in-memory SQLite DB with all framework tables
$db = new Database(['connection' => 'sqlite', 'database' => ':memory:']);
$pdo = $db->connection;
$pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT, email TEXT UNIQUE, password TEXT, verified INT DEFAULT 0, role TEXT DEFAULT "user", created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)');
$pdo->exec('CREATE TABLE jobs (id INTEGER PRIMARY KEY AUTOINCREMENT, queue TEXT DEFAULT "default", payload TEXT, attempts INT DEFAULT 0, reserved_at INT NULL, available_at INT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)');
$pdo->exec('CREATE TABLE failed_jobs (id INTEGER PRIMARY KEY AUTOINCREMENT, connection TEXT, queue TEXT DEFAULT "default", payload TEXT, exception TEXT, failed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)');
$pdo->exec('CREATE TABLE password_resets (email TEXT, token TEXT, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)');
$pdo->exec('CREATE TABLE personal_access_tokens (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INT, name TEXT, token TEXT UNIQUE, abilities TEXT, last_used_at TIMESTAMP NULL, expires_at TIMESTAMP NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)');
$pdo->exec('CREATE TABLE cache ("key" TEXT PRIMARY KEY, "value" TEXT NOT NULL, "expiration" INT NOT NULL)');

$app = new App();
$app->instance('db', $db);

// ---------------------------------------------------------------------------
// 1. Request & Validator
// ---------------------------------------------------------------------------
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['_method' => 'PATCH', 'name' => 'Pranab', 'email' => 'pranab@example.com', 'password' => 'secret123', 'password_confirmation' => 'secret123', 'role' => 'admin'];
$_GET = ['page' => '2'];
$_SERVER['HTTP_AUTHORIZATION'] = 'Bearer 1|abc123';

assert(Request::method() === 'PATCH', 'Method spoofing failed');
assert(Request::query('page') === '2', 'Query helper failed');
assert(Request::input('name') === 'Pranab', 'Input helper failed');
assert(Request::only(['name', 'role']) === ['name' => 'Pranab', 'role' => 'admin'], 'Only helper failed');
assert(Request::bearerToken() === '1|abc123', 'Bearer token extraction failed');

$okVal = Validator::make($_POST, [
    'name' => 'required|string|min:2|max:50',
    'email' => 'required|email|unique:users,email',
    'password' => 'required|min:6|confirmed',
    'role' => 'in:user,admin',
], $db);
assert($okVal['valid'] === true, 'Valid input failed validation: ' . ($okVal['first'] ?? ''));

$badVal = Validator::make(['email' => 'nope', 'password' => '123', 'password_confirmation' => '456'], [
    'name' => 'required',
    'email' => 'required|email',
    'password' => 'required|min:6|confirmed',
], $db);
assert($badVal['valid'] === false && isset($badVal['errors']['name'], $badVal['errors']['email'], $badVal['errors']['password']), 'Invalid input should report field errors');

// ---------------------------------------------------------------------------
// 2. Router: PUT / PATCH / DELETE, groups, multi-middleware
// ---------------------------------------------------------------------------
class FwTestController
{
    public static array $hits = [];
    public function action(string $id = ''): void { self::$hits[] = Request::method() . ':' . $id; }
}
class FwMwA { public static int $runs = 0; public function handle(): bool { self::$runs++; return true; } }
class FwMwB { public static int $runs = 0; public function handle(): bool { self::$runs++; return true; } }

$_SESSION['csrf_token'] = 'tok';
$router = new Router();
$router->group(['prefix' => '/v1', 'middleware' => [FwMwA::class]], function (Router $r) {
    $r->put('/items/{id}', FwTestController::class, 'action', FwMwB::class);
    $r->patch('/items/{id}', FwTestController::class, 'action');
    $r->delete('/items/{id}', FwTestController::class, 'action');
});

foreach (['PUT', 'PATCH', 'DELETE'] as $verb) {
    $_SERVER['REQUEST_METHOD'] = 'POST';
    $_SERVER['REQUEST_URI'] = '/v1/items/42';
    $_POST = ['_method' => $verb, 'csrf_token' => 'tok'];
    $router->dispatch();
}
assert(FwTestController::$hits === ['PUT:42', 'PATCH:42', 'DELETE:42'], 'PUT/PATCH/DELETE routing failed');
assert(FwMwA::$runs === 3 && FwMwB::$runs === 1, 'Group + route multi-middleware failed');

// ---------------------------------------------------------------------------
// 3. Models: operators, count, paginate
// ---------------------------------------------------------------------------
for ($i = 1; $i <= 5; $i++) {
    Users::save([
        'name' => "User {$i}",
        'email' => "u{$i}@example.com",
        'password' => 'pass1234',
        'verified' => $i <= 2 ? 1 : 0,
        'role' => $i === 1 ? 'admin' : 'user',
    ]);
}
assert(Users::count() === 5, 'Users::count() mismatch');
assert(Users::count([['id', '>=', 3], ['role', '=', 'user']]) === 3, 'Operator where count mismatch');
$likeRows = Users::select(['email'], [['email', 'LIKE', 'u%@example.com'], ['id', 'IN', [1, 4]]]);
assert(count($likeRows) === 2, 'LIKE + IN select mismatch');
$page2 = Users::paginate(page: 2, perPage: 2, orderBy: 'id ASC');
assert($page2['total'] === 5 && $page2['last_page'] === 3 && count($page2['data']) === 2 && $page2['data'][0]['id'] == 3, 'Pagination mismatch');

// ---------------------------------------------------------------------------
// 4. DB Cache
// ---------------------------------------------------------------------------
$cache = new Cache($db);
$cache->put('greeting', ['msg' => 'namaste'], 60);
assert($cache->has('greeting') === true, 'Cache::has should be true');
assert($cache->get('greeting') === ['msg' => 'namaste'], 'Cache::get mismatch');

$calls = 0;
$val1 = $cache->remember('computed', 60, function () use (&$calls) { $calls++; return 99; });
$val2 = $cache->remember('computed', 60, function () use (&$calls) { $calls++; return 100; });
assert($val1 === 99 && $val2 === 99 && $calls === 1, 'Cache::remember should compute once');

// Expired entry evicted automatically
$pdo->prepare('INSERT INTO cache ("key", "value", "expiration") VALUES (?, ?, ?)')->execute(['old', '"x"', 1]);
assert($cache->get('old', 'fallback') === 'fallback', 'Expired cache must return default');
$cache->forget('greeting');
assert($cache->has('greeting') === false, 'Cache::forget failed');

// ---------------------------------------------------------------------------
// 5. Personal Access Tokens (API Auth)
// ---------------------------------------------------------------------------
$pat = new PersonalAccessToken($db);
$issued = $pat->create(1, 'cli-client', ['read', 'write'], 3600);
$verified = $pat->verify($issued['token']);
assert($verified !== null && (int) $verified['user']['id'] === 1 && !isset($verified['user']['password']), 'Valid PAT must verify and strip password');
assert($pat->verify('1|wrong-token') === null, 'Tampered PAT must fail');
assert(count($pat->listForUser(1)) === 1, 'PAT listForUser mismatch');
$pat->revoke($issued['id'], 1);
assert($pat->verify($issued['token']) === null, 'Revoked PAT must fail');

// ---------------------------------------------------------------------------
// 6. Forgot Password flow (token hashing + reset + cleanup)
// ---------------------------------------------------------------------------
$prCtrl = new PasswordResetController();
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST = ['email' => 'u1@example.com'];
$_GET = [];
@$prCtrl->sendResetLink();

$resetRow = $pdo->query("SELECT * FROM password_resets WHERE email = 'u1@example.com'")->fetch(PDO::FETCH_ASSOC);
assert($resetRow !== false && strlen($resetRow['token']) === 64, 'Hashed reset token must be stored');

$jobRow = $pdo->query('SELECT payload FROM jobs ORDER BY id DESC LIMIT 1')->fetchColumn();
$jobPayload = json_decode((string) $jobRow, true);
assert($jobPayload['job'] === SendPasswordResetMail::class, 'SendPasswordResetMail job should be queued');
parse_str((string) parse_url($jobPayload['data']['resetUrl'], PHP_URL_QUERY), $q);
$plainResetToken = $q['token'] ?? '';
assert($plainResetToken !== '', 'Reset URL missing token');

$_POST = [
    'email' => 'u1@example.com',
    'token' => $plainResetToken,
    'password' => 'brandnewpass',
    'password_confirmation' => 'brandnewpass',
];
@$prCtrl->resetPassword();

$verifier = new Password([Password::BCRYPT => new Bcrypt()]);
assert($verifier->verify('brandnewpass', Users::findByEmail('u1@example.com')['password']), 'Password reset failed to update hash');
assert((int) $pdo->query("SELECT COUNT(*) FROM password_resets WHERE email = 'u1@example.com'")->fetchColumn() === 0, 'Used reset token must be deleted');

// ---------------------------------------------------------------------------
// 7. Email Verification + VerifiedUser middleware
// ---------------------------------------------------------------------------
$u3 = Users::findByEmail('u3@example.com');
assert((int) $u3['verified'] === 0, 'u3 should start unverified');

$_SESSION['auth_user_id'] = $u3['id'];
$_SESSION['user'] = $u3;
// Clear cached user by testing fresh VerifiedUser check
$signed = VerificationController::buildSignedUrl((int) $u3['id'], $u3['email']);
parse_str((string) parse_url($signed, PHP_URL_QUERY), $vq);
assert(VerificationController::verifySignature((int) $vq['id'], $u3['email'], (int) $vq['expires'], $vq['signature']) === true, 'Valid signed URL must verify');
assert(VerificationController::verifySignature((int) $vq['id'], $u3['email'], (int) $vq['expires'], 'tampered') === false, 'Tampered signature must fail');

$_SERVER['REQUEST_METHOD'] = 'GET';
$_GET = $vq;
$_POST = [];
$vCtrl = new VerificationController();
@$vCtrl->verify();
assert((int) Users::findByID($u3['id'])['verified'] === 1, 'VerificationController::verify must mark user verified');

// ---------------------------------------------------------------------------
// 8. Queue failed / retry / flush
// ---------------------------------------------------------------------------
$jm = new JobModel($db);
$pdo->exec("INSERT INTO failed_jobs (connection, queue, payload, exception) VALUES ('sqlite', 'default', '{\"job\":\"X\"}', 'RuntimeException: fail')");
assert(count($jm->listFailed()) === 1, 'listFailed should return 1 row');
assert($jm->retryFailed() === 1, 'retryFailed should re-queue 1 row');
assert(count($jm->listFailed()) === 0, 'failed_jobs should be empty after retry');
$pdo->exec("INSERT INTO failed_jobs (connection, queue, payload, exception) VALUES ('sqlite', 'default', '{\"job\":\"Y\"}', 'err')");
assert($jm->flushFailed() === 1 && count($jm->listFailed()) === 0, 'flushFailed should clear failed_jobs');

// ---------------------------------------------------------------------------
// 9. Views render cleanly (forgot-password, reset-password, settings with Verify Email)
// ---------------------------------------------------------------------------
foreach ([
    ['forgot-password.php', []],
    ['reset-password.php', ['token' => 'abc', 'email' => 'u1@example.com']],
    ['dashboard.php', ['user' => ['id' => 3, 'name' => 'User 3', 'email' => 'u3@example.com', 'verified' => 0], 'section' => 'settings']],
] as [$view, $data]) {
    ob_start();
    View::render($view, $data);
    $html = ob_get_clean();
    assert(!str_contains($html, '@component('), "Unparsed component in {$view}");
    assert(str_contains($html, 'name="csrf_token"'), "Missing CSRF in {$view}");
}

echo "OK: all framework features verified end-to-end.\n";
