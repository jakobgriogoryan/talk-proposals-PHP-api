<?php

declare(strict_types=1);

namespace Tests;

use App\Bootstrap\App;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;

class TestHttpClient
{
    private App $app;
    private array $cookies = [];
    private array $headers = [];

    public function __construct(App $app)
    {
        $this->app = $app;
    }

    public function get(string $path, array $headers = []): TestResponse
    {
        return $this->request('GET', $path, [], $headers);
    }

    public function post(string $path, array $data = [], array $headers = []): TestResponse
    {
        return $this->request('POST', $path, $data, $headers);
    }

    public function put(string $path, array $data = [], array $headers = []): TestResponse
    {
        return $this->request('PUT', $path, $data, $headers);
    }

    public function patch(string $path, array $data = [], array $headers = []): TestResponse
    {
        return $this->request('PATCH', $path, $data, $headers);
    }

    public function delete(string $path, array $headers = []): TestResponse
    {
        return $this->request('DELETE', $path, [], $headers);
    }

    private function request(string $method, string $path, array $data = [], array $headers = []): TestResponse
    {
        // Handle CSRF cookie endpoint separately (matches public/index.php)
        if ($path === '/sanctum/csrf-cookie') {
            return $this->handleCsrfCookie();
        }

        // CRITICAL: Set cookies in $_COOKIE BEFORE creating Request object
        // Session constructor reads cookie ID from $_COOKIE in App::__construct()
        // But App is a singleton, so we need to ensure the Session instance uses the updated cookie
        foreach ($this->cookies as $name => $value) {
            $_COOKIE[$name] = $value;
        }
        
        // If session cookie was updated, we need to update the Session instance's ID
        // because Session reads cookie ID in constructor, not in start()
        $cookieName = $this->app->getConfig()->get('session.cookie', 'talk-proposals-session');
        if (isset($this->cookies[$cookieName])) {
            $session = $this->app->getSession();
            $currentId = $session->getId();
            $newId = $this->cookies[$cookieName];
            
            // If cookie ID changed (e.g., after regenerate()), update Session instance
            if ($currentId !== $newId) {
                try {
                    $reflection = new \ReflectionClass($session);
                    
                    // Update session ID
                    $idProperty = $reflection->getProperty('id');
                    $idProperty->setAccessible(true);
                    $idProperty->setValue($session, $newId);
                    
                    // Reset started flag so session reloads from database with new ID
                    $startedProperty = $reflection->getProperty('started');
                    $startedProperty->setAccessible(true);
                    $wasStarted = $startedProperty->getValue($session);
                    $startedProperty->setValue($session, false);
                    
                    // Clear session data so it reloads from database with new ID
                    $dataProperty = $reflection->getProperty('data');
                    $dataProperty->setAccessible(true);
                    $dataProperty->setValue($session, []);
                    
                    // Don't restart session here - let StartSession middleware handle it
                    // The middleware will call start() which will reload from database with new ID
                } catch (\ReflectionException $e) {
                    // If reflection fails, continue - the cookie is set for next request
                }
            }
        }

        // Parse X-XSRF-TOKEN header if provided
        foreach ($headers as $header) {
            if (preg_match('/^X-XSRF-TOKEN:\s*(.+)$/i', $header, $matches)) {
                $_COOKIE['XSRF-TOKEN'] = trim($matches[1]);
            }
        }

        $_SERVER['REQUEST_METHOD'] = $method;
        $_SERVER['REQUEST_URI'] = $path;
        $_SERVER['HTTP_HOST'] = 'localhost';
        $_SERVER['SERVER_PORT'] = '8000';
        $_SERVER['HTTPS'] = 'off';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';

        $_GET = [];
        $_POST = [];
        $_FILES = [];

        if ($method === 'GET' && str_contains($path, '?')) {
            [$path, $query] = explode('?', $path, 2);
            parse_str($query, $_GET);
        } elseif (in_array($method, ['POST', 'PUT', 'PATCH'], true)) {
            $_POST = $data;
        }

        $request = new Request();
        $router = new Router();
        require BASE_PATH . '/routes/api.php';

        ob_start();
        $response = $router->dispatch($request);
        $output = ob_get_clean();

        // Capture cookies from headers_list (session save happens in middleware)
        $responseHeaders = [];
        $capturedCookies = [];
        
        // Get session ID directly after request (session is saved by middleware)
        // This must happen BEFORE headers_list() is checked, as regenerate() may have created a new ID
        $session = $this->app->getSession();
        if ($session) {
            $sessionId = $session->getId();
            if ($sessionId) {
                $cookieName = $this->app->getConfig()->get('session.cookie', 'talk-proposals-session');
                $capturedCookies[$cookieName] = $sessionId;
                $this->cookies[$cookieName] = $sessionId;
                // CRITICAL: Update $_COOKIE for next request
                // This ensures Session constructor reads the correct cookie ID
                $_COOKIE[$cookieName] = $sessionId;
            }
        }
        
        // Also capture from headers_list for XSRF-TOKEN and other cookies
        foreach (headers_list() as $header) {
            $responseHeaders[] = $header;
            if (preg_match('/^Set-Cookie:\s*(.+)$/i', $header, $matches)) {
                $cookieString = $matches[1];
                if (preg_match('/([^=\s]+)=([^;]+)/', $cookieString, $cookieMatches)) {
                    $cookieName = trim($cookieMatches[1]);
                    $cookieValue = trim($cookieMatches[2]);
                    $capturedCookies[$cookieName] = $cookieValue;
                    $this->cookies[$cookieName] = $cookieValue;
                    // Also ensure $_COOKIE is updated for next request
                    $_COOKIE[$cookieName] = $cookieValue;
                }
            }
        }

        // Get response body
        $reflection = new \ReflectionClass($response);
        $bodyProperty = $reflection->getProperty('body');
        $bodyProperty->setAccessible(true);
        $body = $bodyProperty->getValue($response);
        
        $responseBody = $body !== null ? json_decode($body, true) !== null ? $body : $output : $output;

        return new TestResponse($response->getStatus(), $responseBody, $responseHeaders, $this->cookies);
    }

    private function handleCsrfCookie(): TestResponse
    {
        $session = $this->app->getSession();
        $session->start();
        
        $token = bin2hex(random_bytes(32));
        $session->set('_token', $token);
        $session->save();
        
        $cookieName = 'XSRF-TOKEN';
        $cookieValue = urlencode($token);
        $this->cookies[$cookieName] = $cookieValue;

        return new TestResponse(204, '', [], $this->cookies);
    }

    public function withCookie(string $name, string $value): self
    {
        $this->cookies[$name] = $value;
        return $this;
    }

    public function getCookie(string $name): ?string
    {
        return $this->cookies[$name] ?? null;
    }

    public function clearCookies(): void
    {
        $this->cookies = [];
    }
}
