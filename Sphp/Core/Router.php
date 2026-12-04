<?php

namespace Sphp\Core;

class Router
{
    /** @var array<string, array<string, array{controller: string, method: string, middleware: array}>> */
    private array $routes = [
        'GET' => [],
        'POST' => [],
        'PUT' => [],
        'PATCH' => [],
        'DELETE' => [],
    ];

    private string $groupPrefix = '';
    private array $groupMiddleware = [];

    public function get(string $route, string $controller, string $method, string|array|null $middleware = null): void
    {
        $this->addRoute('GET', $route, $controller, $method, $middleware);
    }

    public function post(string $route, string $controller, string $method, string|array|null $middleware = null): void
    {
        $this->addRoute('POST', $route, $controller, $method, $middleware);
    }

    public function put(string $route, string $controller, string $method, string|array|null $middleware = null): void
    {
        $this->addRoute('PUT', $route, $controller, $method, $middleware);
    }

    public function patch(string $route, string $controller, string $method, string|array|null $middleware = null): void
    {
        $this->addRoute('PATCH', $route, $controller, $method, $middleware);
    }

    public function delete(string $route, string $controller, string $method, string|array|null $middleware = null): void
    {
        $this->addRoute('DELETE', $route, $controller, $method, $middleware);
    }

    public function group(array $attributes, callable $callback): void
    {
        $prevPrefix = $this->groupPrefix;
        $prevMiddleware = $this->groupMiddleware;

        $prefix = '/' . trim((string) ($attributes['prefix'] ?? ''), '/');
        if ($prefix !== '/') {
            $this->groupPrefix = rtrim($prevPrefix, '/') . $prefix;
        }

        $mw = $attributes['middleware'] ?? [];
        if (is_string($mw)) {
            $mw = [$mw];
        }
        $this->groupMiddleware = array_merge($prevMiddleware, $mw);

        try {
            $callback($this);
        } finally {
            $this->groupPrefix = $prevPrefix;
            $this->groupMiddleware = $prevMiddleware;
        }
    }

    private function addRoute(string $httpMethod, string $route, string $controller, string $method, string|array|null $middleware): void
    {
        $fullPath = $this->groupPrefix !== ''
            ? rtrim($this->groupPrefix, '/') . '/' . ltrim($route, '/')
            : $route;
        $fullPath = '/' . trim($fullPath, '/');
        if ($fullPath === '') {
            $fullPath = '/';
        }

        $mwList = $this->groupMiddleware;
        if (is_string($middleware) && $middleware !== '') {
            $mwList[] = $middleware;
        } elseif (is_array($middleware)) {
            $mwList = array_merge($mwList, $middleware);
        }

        $this->routes[$httpMethod][$fullPath] = [
            'controller' => $controller,
            'method' => $method,
            'middleware' => $mwList,
        ];
    }

    public function dispatch(): void
    {
        $method = Request::method();
        $route = Request::path();
        $params = [];

        if ($method === 'OPTIONS' && str_starts_with($route, '/api')) {
            header('Access-Control-Allow-Origin: *');
            header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
            header('Access-Control-Allow-Headers: Content-Type, Authorization');
            http_response_code(204);
            return;
        }

        $table = $this->routes[$method] ?? [];
        foreach ($table as $definedRoute => $config) {
            if ($this->matchDynamicRoute($definedRoute, $route, $params)) {
                if ($method === 'GET') {
                    $scheme = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? 'https' : 'http';
                    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
                    $currentUrl = "{$scheme}://{$host}" . ($_SERVER['REQUEST_URI'] ?? '/');

                    $_SESSION['previous_url'] = $_SESSION['current_url'] ?? '/';
                    $_SESSION['current_url'] = $currentUrl;
                } elseif (in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true) && !str_starts_with($route, '/api')) {
                    $token = $_POST['csrf_token'] ?? Request::header('X-CSRF-Token', '');
                    if (!validateCsrfToken($token)) {
                        http_response_code(419);
                        if (ErrorHandler::isJsonRequest()) {
                            Response::response(419, 'Invalid CSRF token', 'error');
                        } else {
                            $back = $_SERVER['HTTP_REFERER'] ?? $_SESSION['previous_url'] ?? '/';
                            redirect($back, ['error' => 'Session expired or invalid CSRF token. Please try again.']);
                        }
                        return;
                    }
                }

                $this->handle_request($config, $params);
                return;
            }
        }

        http_response_code(404);
        if (str_starts_with($route, '/api') || ErrorHandler::isJsonRequest()) {
            Response::response(404, 'Not Found', 'error');
            return;
        }
        View::render('404.html');
    }

    private function matchDynamicRoute(string $definedRoute, string $currentRoute, array &$params): bool
    {
        $definedRoutePattern = preg_replace('/\{[a-zA-Z0-9_]+\}/', '([^/]+)', $definedRoute);
        $definedRoutePattern = str_replace('/', '\/', $definedRoutePattern);

        if (preg_match('/^' . $definedRoutePattern . '$/', $currentRoute, $matches)) {
            array_shift($matches);
            $params = $matches;
            return true;
        }

        return false;
    }

    private function handle_request(array $route, array $params = []): void
    {
        foreach ($route['middleware'] ?? [] as $middleware) {
            $result = $this->handleMiddleware($middleware);
            if ($result === false) {
                http_response_code(403);
                if (ErrorHandler::isJsonRequest()) {
                    Response::response(403, 'Forbidden', 'error');
                } else {
                    View::render('403.html');
                }
                return;
            }
            if ($result !== true) {
                return;
            }
        }

        $this->callController($route, $params);
    }

    private function handleMiddleware(string $middleware): mixed
    {
        if (class_exists($middleware)) {
            $middlewareObject = new $middleware();
            if (method_exists($middlewareObject, 'handle')) {
                return $middlewareObject->handle();
            }
            Response::response(500, 'Internal Server Error: Middleware handle() method does not exist');
            return null;
        }

        Response::response(500, 'Internal Server Error: Middleware class does not exist');
        return null;
    }

    private function callController(array $route, array $params = []): void
    {
        $controllerName = $route['controller'];
        $methodName = $route['method'];

        if (class_exists($controllerName)) {
            $controller = new $controllerName();
            if (method_exists($controller, $methodName)) {
                call_user_func_array([$controller, $methodName], $params);
            } else {
                http_response_code(500);
                echo "Method {$methodName} not found in {$controllerName}.";
            }
        } else {
            http_response_code(500);
            echo "Controller {$controllerName} not found.";
        }
    }
}
