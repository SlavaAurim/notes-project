<?php

declare(strict_types=1);

$documentRoot = __DIR__ . '/www';
$requestPath = rawurldecode(explode('?', $_SERVER['REQUEST_URI'], 2)[0]);
$file = str_contains($requestPath, "\0") ? false : realpath($documentRoot . $requestPath);

if ($file !== false && str_starts_with($file, $documentRoot . '/') && is_file($file)) {
    return false;
}

require $documentRoot . '/index.php';
