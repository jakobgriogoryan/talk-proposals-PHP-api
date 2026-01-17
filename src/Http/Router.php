<?php

declare(strict_types=1);

namespace App\Http;

/**
 * Simple router with middleware support.
 */
final class Router
{
    private array $routes = [];
    private array $middleware = [];

    public function get(string $path, callable|string $handler, array $middleware = []): void
    {
        $this->addRoute('GET', $path, $handler, $middleware);
    }

    public function post(string $path, callable|string $handler, array $middleware = []): void
    {
        $this->addRoute('POST', $path, $handler, $middleware);
    }

    public function put(string $path, callable|string $handler, array $middleware = []): void
    {
        $this->addRoute('PUT', $path, $handler, $middleware);
    }

    public function patch(string $path, callable|string $handler, array $middleware = []): void
    {
        $this->addRoute('PATCH', $path, $handler, $middleware);
    }

    public function delete(string $path, callable|string $handler, array $middleware = []): void
    {
        $this->addRoute('DELETE', $path, $handler, $middleware);
    }

    private function addRoute(string $method, string $path, callable|string $handler, array $middleware): void
    {
        $pattern = $this->pathToRegex($path);
        $this->routes[] = [
            'method' => $method,
            'pattern' => $pattern,
            'path' => $path,
            'handler' => $handler,
            'middleware' => $middleware,
        ];
    }

    public function dispatch(Request $request): Response
    {
        $method = $request->getMethod();
        $path = $request->getPath();

        foreach ($this->routes as $route) {
            if ($route['method'] !== $method) {
                continue;
            }

            if (preg_match($route['pattern'], $path, $matches)) {
                array_shift($matches);
                $params = $this->extractParams($route['path'], $matches);
                $request->setRouteParams($params);

                $middleware = array_merge($this->middleware, $route['middleware']);
                return $this->runMiddleware($middleware, $request, function ($req) use ($route, $params) {
                    $handler = $route['handler'];
                    
                    if (is_string($handler)) {
                        [$class, $method] = explode('@', $handler);
                        $controller = new $class();
                        return $controller->$method($req);
                    }
                    
                    return $handler($req);
                });
            }
        }

        return Response::json(['status' => 'error', 'message' => 'Not Found'], 404);
    }

    private function pathToRegex(string $path): string
    {
        $pattern = preg_replace('/\{([^}]+)\}/', '([^/]+)', $path);
        return '#^' . $pattern . '$#';
    }

    private function extractParams(string $path, array $matches): array
    {
        preg_match_all('/\{([^}]+)\}/', $path, $paramNames);
        $params = [];
        
        foreach ($paramNames[1] as $index => $name) {
            $params[$name] = $matches[$index] ?? null;
        }
        
        return $params;
    }

    private function runMiddleware(array $middleware, Request $request, callable $handler): Response
    {
        if (empty($middleware)) {
            return $handler($request);
        }

        $current = array_shift($middleware);
        
        // Handle middleware instances (for RateLimiter with parameters)
        $middlewareInstance = is_object($current) ? $current : new $current();

        return $middlewareInstance->handle($request, function ($req) use ($middleware, $handler) {
            return $this->runMiddleware($middleware, $req, $handler);
        });
    }

    public function middleware(string $middleware): void
    {
        $this->middleware[] = $middleware;
    }
}
