<?php

/*
 * Router for PHP's built-in development server.
 *
 * This project has a flattened layout (no public/ folder), so `php spark serve`
 * cannot be used: it passes public/ as the document root. Run instead:
 *
 *     php -S 127.0.0.1:8099 dev-router.php
 *
 * Existing files (assets, favicon, etc.) are served directly; everything else
 * is handed to CodeIgniter's front controller so pretty routes work.
 */

$uri      = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$baseDir  = realpath(__DIR__);
$realFile = realpath(__DIR__ . '/' . ltrim($uri, '/\\'));

// nosemgrep: php.lang.security.injection.tainted-filename.tainted-filename
if ($uri !== '/' && $realFile !== false && $baseDir !== false && strpos($realFile, $baseDir) === 0 && is_file($realFile)) {
    return false;
}

require __DIR__ . '/index.php';
