<?php

// Memuat autoloader aplikasi tanpa langsung menjalankan bootstrap web.
define('ROOT', dirname(__DIR__));

spl_autoload_register(function (string $class): void {
    $directories = [
        ROOT . '/app/Core/',
        ROOT . '/app/Models/',
        ROOT . '/app/Controllers/',
        ROOT . '/app/Boundaries/',
    ];

    foreach ($directories as $directory) {
        $file = $directory . $class . '.php';

        if (is_file($file)) {
            require_once $file;
            return;
        }
    }
});

require_once ROOT . '/app/Controllers/LamaranController.php';