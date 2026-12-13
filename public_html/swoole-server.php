<?php

/**
 * High-concurrency multi-worker Swoole HTTP server for Kirb Gebeya (Laravel 9).
 * Boots Laravel once per worker process and enforces strict per-request state isolation.
 */

use Carbon\Carbon;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request as IlluminateRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ViewErrorBag;
use Swoole\Http\Request as SwooleRequest;
use Swoole\Http\Response as SwooleResponse;
use Swoole\Http\Server as SwooleServer;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request as SymfonyRequest;
use Symfony\Component\HttpFoundation\StreamedResponse;

require __DIR__ . '/vendor/autoload.php';

$host = getenv('SWOOLE_HOST') ?: (getenv('HOST') ?: '127.0.0.1');
$port = (int) (getenv('SWOOLE_PORT') ?: (getenv('PORT') ?: 8001));
$cpuCount = function_exists('swoole_cpu_num') ? swoole_cpu_num() : 4;
$workerNum = (int) (getenv('SWOOLE_WORKERS') ?: max(16, $cpuCount * 4));
$maxRequest = (int) (getenv('SWOOLE_MAX_REQUEST') ?: 5000);
$fdLimit = (int) trim((string) @shell_exec('ulimit -n'));
$maxConn = $fdLimit > 512 ? min(10000, $fdLimit - 256) : 1024;

$publicDir = realpath(__DIR__ . '/public');
$mimeTypes = [
    'css' => 'text/css; charset=UTF-8',
    'js' => 'application/javascript; charset=UTF-8',
    'json' => 'application/json; charset=UTF-8',
    'svg' => 'image/svg+xml',
    'png' => 'image/png',
    'jpg' => 'image/jpeg',
    'jpeg' => 'image/jpeg',
    'gif' => 'image/gif',
    'webp' => 'image/webp',
    'ico' => 'image/x-icon',
    'woff' => 'font/woff',
    'woff2' => 'font/woff2',
    'ttf' => 'font/ttf',
    'eot' => 'application/vnd.ms-fontobject',
    'map' => 'application/json',
    'txt' => 'text/plain; charset=UTF-8',
    'pdf' => 'application/pdf',
];

$server = new SwooleServer($host, $port, SWOOLE_PROCESS);
$server->set([
    'reactor_num' => min(max(2, $cpuCount), $workerNum),
    'worker_num' => $workerNum,
    'backlog' => 4096,
    'max_conn' => $maxConn,
    'max_request' => $maxRequest,
    'enable_coroutine' => false,
    'package_max_length' => 20 * 1024 * 1024,
    'buffer_output_size' => 16 * 1024 * 1024,
    'open_tcp_nodelay' => true,
    'http_compression' => true,
    'http_compression_level' => 3,
]);

/** @var \Illuminate\Foundation\Application|null $app */
$app = null;
/** @var Kernel|null $kernel */
$kernel = null;
$defaultLocale = 'en';
$baseServer = $_SERVER;

$server->on('WorkerStart', function () use (&$app, &$kernel, &$defaultLocale, &$baseServer) {
    $baseServer = $_SERVER;
    $app = require __DIR__ . '/bootstrap/app.php';
    $kernel = $app->make(Kernel::class);

    $seedRequest = IlluminateRequest::create('/', 'GET');
    $app->instance('request', $seedRequest);
    $kernel->bootstrap();
    $defaultLocale = (string) $app['config']->get('app.locale', 'en');
});

$server->on('Request', function (SwooleRequest $swReq, SwooleResponse $swRes) use (&$app, &$kernel, &$defaultLocale, &$baseServer, $publicDir, $mimeTypes) {
    $uriPath = rawurldecode((string) ($swReq->server['request_uri'] ?? '/'));
    $uriPath = $uriPath === '' ? '/' : $uriPath;

    // 1. Block direct PHP/hidden-file access under public/ and serve static assets safely.
    if ($uriPath !== '/' && $publicDir !== false) {
        if (preg_match('/\.(php[0-9]?|phtml|phar|htaccess|env|ini|log|sql|bak)$/i', $uriPath) || strpos($uriPath, '/.') !== false) {
            $swRes->status(404);
            $swRes->end('Not Found');
            return;
        }

        $assetPaths = [ltrim($uriPath, '/')];
        if (strpos($uriPath, '/public/') === 0) {
            $assetPaths[] = ltrim(substr($uriPath, strlen('/public/')), '/');
        }
        $candidate = false;
        foreach ($assetPaths as $relativePath) {
            if ($relativePath === '') {
                continue;
            }
            $resolved = realpath($publicDir . DIRECTORY_SEPARATOR . $relativePath);
            if ($resolved !== false && strpos($resolved, $publicDir . DIRECTORY_SEPARATOR) === 0 && is_file($resolved)) {
                $candidate = $resolved;
                break;
            }
        }
        if ($candidate !== false) {
            $ext = strtolower(pathinfo($candidate, PATHINFO_EXTENSION));
            $swRes->header('Content-Type', $mimeTypes[$ext] ?? 'application/octet-stream');
            $swRes->header('Cache-Control', 'public, max-age=604800');
            $swRes->sendfile($candidate);
            return;
        }
    }

    // 2. Build isolated Symfony / Illuminate request from Swoole request.
    $get = $swReq->get ?? [];
    $post = $swReq->post ?? [];
    $cookies = $swReq->cookie ?? [];
    $files = $swReq->files ?? [];
    $headers = $swReq->header ?? [];
    $rawServer = $swReq->server ?? [];

    $serverVars = [];
    foreach ($rawServer as $k => $v) {
        $serverVars[strtoupper($k)] = $v;
    }
    foreach ($headers as $k => $v) {
        $upper = 'HTTP_' . strtoupper(str_replace('-', '_', $k));
        $serverVars[$upper] = $v;
        if (in_array(strtolower($k), ['content-type', 'content-length'], true)) {
            $serverVars[strtoupper(str_replace('-', '_', $k))] = $v;
        }
    }
    $serverVars['SCRIPT_FILENAME'] = $publicDir . '/index.php';
    $serverVars['SCRIPT_NAME'] = '/index.php';
    $serverVars['PHP_SELF'] = '/index.php';
    // Web servers set this from the Host header; vendor code reads it directly.
    $serverVars['SERVER_NAME'] = preg_replace('/:\d+$/', '', $headers['host'] ?? 'localhost');
    if (!isset($serverVars['REMOTE_ADDR']) && isset($swReq->server['remote_addr'])) {
        $serverVars['REMOTE_ADDR'] = $swReq->server['remote_addr'];
    }

    $_GET = $get;
    $_POST = $post;
    $_COOKIE = $cookies;
    $_FILES = $files;
    $_SERVER = array_merge($baseServer, $serverVars);

    $symfonyRequest = new SymfonyRequest($get, $post, [], $cookies, $files, $serverVars, $swReq->rawContent());
    $illuminateRequest = IlluminateRequest::createFromBase($symfonyRequest);

    // 3. Reset per-request container/session/auth/locale state before handling.
    $app->forgetScopedInstances();
    $app->instance('request', $illuminateRequest);
    $app['url']->setRequest($illuminateRequest);
    $app->setLocale($defaultLocale);
    Carbon::setLocale($defaultLocale);

    // A guard must not keep a session store or user resolved for an earlier request.
    $app->forgetInstance('session.store');
    $app->forgetInstance('auth.driver');
    if ($app->resolved('auth')) {
        $app['auth']->forgetGuards();
    }
    if ($app->resolved('session')) {
        $sessionStore = $app['session']->driver();
        $sessionStore->setId('');
        $sessionStore->replace([]);
    }
    if ($app->resolved('cookie')) {
        $app['cookie']->flushQueuedCookies();
    }
    if ($app->resolved('view')) {
        $app['view']->share('errors', new ViewErrorBag());
    }

    // Reconnect MySQL/MariaDB if an idle worker connection dropped, and clean up any dangling tx.
    try {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        DB::connection()->getPdo();
    } catch (\Throwable $e) {
        DB::purge();
        DB::reconnect();
    }

    $illuminateResponse = null;
    try {
        $illuminateResponse = $kernel->handle($illuminateRequest);

        // 4. Emit HTTP status, headers, cookies, and body.
        $swRes->status($illuminateResponse->getStatusCode());

        foreach ($illuminateResponse->headers->allPreserveCaseWithoutCookies() as $name => $values) {
            $swRes->header($name, count($values) === 1 ? $values[0] : $values);
        }
        foreach ($illuminateResponse->headers->getCookies() as $cookie) {
            $swRes->cookie(
                $cookie->getName(),
                (string) $cookie->getValue(),
                $cookie->getExpiresTime(),
                $cookie->getPath(),
                (string) $cookie->getDomain(),
                $cookie->isSecure(),
                $cookie->isHttpOnly(),
                (string) ($cookie->getSameSite() ?? '')
            );
        }

        if ($illuminateResponse instanceof BinaryFileResponse) {
            $file = $illuminateResponse->getFile();
            $swRes->sendfile($file->getPathname());
        } elseif ($illuminateResponse instanceof StreamedResponse) {
            ob_start();
            $illuminateResponse->sendContent();
            $swRes->end((string) ob_get_clean());
        } else {
            $swRes->end((string) $illuminateResponse->getContent());
        }

        $kernel->terminate($illuminateRequest, $illuminateResponse);
    } catch (\Throwable $e) {
        $swRes->status(500);
        $swRes->header('Content-Type', 'text/plain; charset=UTF-8');
        $swRes->end('Internal Server Error');
    } finally {
        if ($app->resolved('cookie')) {
            $app['cookie']->flushQueuedCookies();
        }
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        $app->forgetScopedInstances();
    }
});

echo "Kirb Gebeya Swoole HTTP server listening on http://{$host}:{$port} (workers={$workerNum}, max_conn={$maxConn})\n";
$server->start();
