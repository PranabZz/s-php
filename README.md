<p align="center">
  <img src="./logo.png" alt="S-PHP Logo" width="96" height="auto">
</p>

<h1 align="center">S-PHP</h1>

<p align="center">
  A lightweight, zero-bloat MVC PHP framework with routing, multi-DB models, queues &amp; workers, auth, reusable UI components, and a live CLI dev dashboard.
</p>

---

## Features

- **Live Dev Dashboard (`php do up`)** — Terminal UI running your PHP server, queue worker, live log tail (`error.log` & `debug.log`), and CPU/RAM usage together.
- **Router & Middleware** — `GET`, `POST`, `PUT`, `PATCH`, `DELETE` (with `_method` spoofing), dynamic `{id}` params, route `group()` prefixes, multi-middleware chains, and automatic CSRF protection on web routes.
- **Request & Validator** — Unified query/form/JSON input helpers and pipe-delimited validation (`required|email|min:6|confirmed|unique:users,email`).
- **Multi-Database Models** — Zero-config SQLite out of the box with seamless MySQL and PostgreSQL support, safe `WHERE` operators, `count()`, and `paginate()`.
- **DB-Backed Queues & Workers** — Atomic job locking (`BEGIN IMMEDIATE` on SQLite, `FOR UPDATE SKIP LOCKED` on MySQL/Postgres), retries with backoff, crash recovery, and `failed_jobs` CLI tooling.
- **Authentication & API Tokens** — Session auth (login, register, profile settings, forgot/reset password, HMAC-signed email verification) plus SHA-256 hashed Bearer tokens for `/api/*`.
- **Mail & DB Cache** — ESMTP mailer (`tls`/`ssl`/`none`) with a `MAIL_MAILER=log` mode for local dev, plus a portable DB `cache()` store.
- **Views & UI Components** — `@layout()` and `@component()` engine with reusable `button`, `input`, `badge`, `theme-toggle`, and bottom-right `toaster` components + shared `brand-*` theme tokens.

---

## Requirements

- PHP **8.1+** (`ext-pdo`, `ext-mbstring`)
- Composer

---

## Quick Start

```bash
git clone https://github.com/PranabZz/S-PHP.git
cd S-PHP
composer install
cp .env.example .env
php do migrate
php do up
```

Open `http://127.0.0.1:8000` — `php do up` starts the dev server, queue worker, live log tail, and usage monitor in one terminal (`1-5` switch panel, `r` restart, `c` clear, `q` quit).

---

## CLI (`php do`)

```bash
php do up                        # Live dev dashboard (server, queue, logs, usage)
php do up --port=8080 --plain    # Custom port or plain log streaming (CI/non-TTY)

php do work                      # Start queue worker (--queue=default --tries=3 --sleep=2 --once)
php do queue:failed              # List failed jobs
php do queue:retry all           # Retry a failed job by ID or 'all'
php do queue:flush               # Clear all failed jobs

php do migrate                   # Run pending SQL migrations
php do migrate:fresh             # Drop all tables and re-run migrations

php do controller UserController # Scaffold app/Controllers/UserController.php
php do model Posts               # Scaffold app/Models/Posts.php
php do middleware AdminOnly      # Scaffold app/Middleware/AdminOnly.php
php do job SendReport            # Scaffold app/Jobs/SendReport.php
php do views posts/index         # Scaffold app/views/posts/index.php
php do migration create_posts    # Scaffold timestamped SQL migration
php do resource Posts            # Scaffold migration, model, controller & view together
php do test                      # Run all test suites in tests/*_test.php
```

---

## AI-Ready Prototyping

S-PHP 3 is built to be an effortless target for AI coding agents (Claude Code, Cursor, Codex, Antigravity, Windsurf):

- **`AGENTS.md` / `CLAUDE.md`** — Ships in the repo root with exact APIs, prototype recipes, and anti-Laravel-hallucination rules.
- **Zero-config SQLite + `MAIL_MAILER=log`** — Agents can scaffold, migrate, test (`php do test`), and boot (`php do up --plain`) with zero external services.
- **LLM Docs** — Point any AI tool at `https://docs-delta-amber.vercel.app/llms.txt` or `/llms-full.txt`.

---

## Project Structure

```text
s-php/
├── Sphp/
│   ├── Auth/           # Session Auth & PersonalAccessToken (Bearer API auth)
│   ├── Cache/          # DB-backed Cache
│   ├── Cli/            # Live DevDashboard TUI
│   ├── Core/           # App container, Router, Request, Validator, Models, Database, View, ErrorHandler
│   ├── Queue/          # JobInterface, JobModel, Queue dispatcher, Worker
│   └── Services/       # SMTPMailer, Event
├── app/
│   ├── Controllers/    # Web & API controllers
│   ├── Database/       # Timestamped SQL migrations & init.php runner
│   ├── Jobs/           # Queued job classes (SendWelcomeMail, SendPasswordResetMail, ...)
│   ├── Middleware/     # AuthenticatedUser, GuestMiddleware, VerifiedUser, Api, ApiAuth
│   ├── Models/         # Application models
│   ├── config/         # config.php
│   ├── router/         # web.php & api.php
│   └── views/          # Views, layout/main.php, and reusable components/
├── bootstrap/          # Application container bootstrap
├── public/             # Web entry point (index.php), css/theme.css, js/, img/logo.png
├── tests/              # Runnable test suites & worker benchmark
├── Command.php         # CLI command handler
└── do                  # CLI executable entry point
```

---

## Usage Examples

### Routing (`app/router/web.php` & `app/router/api.php`)

```php
use App\Controllers\PostController;
use App\Middleware\AuthenticatedUser;
use Sphp\Core\Router;

$router = new Router();

$router->group(['prefix' => '/posts', 'middleware' => [AuthenticatedUser::class]], function (Router $r) {
    $r->get('/', PostController::class, 'index');
    $r->post('/', PostController::class, 'store');
    $r->put('/{id}', PostController::class, 'update');
    $r->delete('/{id}', PostController::class, 'destroy');
});

$router->dispatch();
```

### Request & Validation

```php
use Sphp\Core\Request;

$check = Request::validate([
    'name' => 'required|string|min:2|max:80',
    'email' => 'required|email|unique:users,email',
    'password' => 'required|min:6|confirmed',
]);

if (!$check['valid']) {
    return redirect('/register', ['error' => $check['first']]);
}
```

### Models

```php
use App\Models\Users;

$user = Users::findByID(1);
$admins = Users::select(['id', 'name', 'email'], [['role', '=', 'admin'], ['verified', '=', 1]]);
$total = Users::count([['verified', '=', 1]]);
$page = Users::paginate(page: 1, perPage: 15, orderBy: 'id DESC');
```

### Queues & Jobs

```php
namespace App\Jobs;

use Sphp\Queue\JobInterface;

class SendInvoice implements JobInterface
{
    public function __construct(
        private string $email,
        private int $invoiceId,
    ) {}

    public function handle(): void
    {
        // Executed asynchronously by `php do work`
    }
}
```

```php
dispatch(new \App\Jobs\SendInvoice('user@example.com', 42));
dispatch(new \App\Jobs\SendInvoice('user@example.com', 42), queue: 'billing', delay: 30);
```

### DB Cache

```php
cache()->put('stats', ['users' => 42], ttlSeconds: 300);
$stats = cache()->get('stats');
$value = cache()->remember('heavy_key', 600, fn () => computeValue());
```

### API Bearer Tokens (`/api/*`)

- `GET /api/health` — Health check
- `POST /api/login` — Exchange `{ "email", "password" }` for a Bearer token
- `GET /api/me` — Get authenticated user (`Authorization: Bearer <token>`)
- `POST /api/logout` — Revoke current Bearer token

### Views, Components & Toaster

```php
@layout('main', ['title' => 'My Page'])

@component('toaster')
@component('input', ['name' => 'email', 'type' => 'email', 'placeholder' => 'Email', 'icon' => 'mail', 'required' => true])
@component('button', ['label' => 'Save', 'type' => 'submit', 'variant' => 'primary'])
@component('badge', ['label' => 'BETA', 'variant' => 'brand'])
@component('theme-toggle')
```

Trigger a bottom-right toast from PHP via `redirect('/settings', ['success' => 'Saved!'])` or from JS via `toast.success('Saved!')` / `toast.error('Failed')`.

---

## Mail Configuration

For local development without sending real emails, set `MAIL_MAILER=log` in `.env` — rendered emails write to `public/storage/logs/debug.log` and stream live inside `php do up`.

For real SMTP (or local Mailpit on port `1025`):

```env
MAIL_MAILER=smtp
MAIL_HOST=127.0.0.1
MAIL_PORT=1025
MAIL_ENCRYPTION=none
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_FROM_ADDRESS=hello@sphp.local
```

---

## Docker

```bash
# Default (SQLite)
docker compose up --build

# With MySQL or PostgreSQL
COMPOSE_PROFILES=mysql docker compose up --build
COMPOSE_PROFILES=pgsql docker compose up --build
```

---

## Running Tests & Benchmarks

```bash
php do test                              # Run all tests/*_test.php suites
php do test queue                        # Run filtered test suite
php tests/benchmark_workers.php          # Real SendWelcomeMail throughput & concurrency benchmark
php tests/benchmark_workers.php --live 50 # Enqueue 50 jobs into app DB to watch live in `php do up`
```

---

## UI Guidelines

- Keep the UI clean and uncluttered — never add decorative or fake status pills/badges (such as `● active`, `● live`, or similar filler indicators).

---

## Contributions

Fork the repository, make your changes, run the tests in `tests/`, and open a pull request.
