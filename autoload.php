<?php

declare(strict_types=1);

// Minimal PSR-4 autoloader, for use without Composer:
// require __DIR__ . '/path/to/php-line-graph/autoload.php';
spl_autoload_register(static function (string $class): void {
    $prefix = 'PoorSwiss\\Charts\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) {
        require $file;
    }
});
