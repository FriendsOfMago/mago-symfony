<?php

/**
 * Worker entrypoint for projects. This TOML block adds the extension:
 *
 *     [extension-hosts.symfony]
 *     command = ["php", "-d", "xdebug.mode=off", "-d", "pcov.enabled=0", "vendor/alfredbez/mago-symfony/resources/worker.php"]
 *
 * `-d xdebug.mode=off` turns off Xdebug, and `-d pcov.enabled=0` turns off
 * the pcov coverage driver. PHP ignores each option when its extension is absent.
 */

declare(strict_types=1);

use AlfredBez\MagoSymfony\SymfonyExtension;
use Mago\Sdk\Worker;

// stdout is Mago's protocol stream. Redirect PHP errors and stray autoloader
// output to stderr before Composer loads any project files.
ini_set('display_errors', 'stderr');

ob_start(static function (string $output): string {
    if ($output !== '') {
        fwrite(STDERR, $output);
    }

    return '';
}, 1);

(static function (): void {
    $cwd = getcwd();
    $candidates = [];
    if (isset($GLOBALS['_composer_autoload_path']) && is_string($GLOBALS['_composer_autoload_path'])) {
        $candidates[] = $GLOBALS['_composer_autoload_path'];
    }
    $script = $_SERVER['SCRIPT_FILENAME'];
    $candidates[] = dirname(__DIR__, 3) . '/autoload.php';
    $candidates[] = dirname($script, 2) . '/autoload.php';
    $candidates[] = dirname($script, 4) . '/autoload.php';
    $candidates[] = ($cwd === false ? '.' : $cwd) . '/vendor/autoload.php';
    $candidates[] = dirname(__DIR__) . '/vendor/autoload.php';

    // Only accept an autoloader whose PSR-4 map resolves this copy of the
    // package so a symlinked path-repo worker never loads a stale copy.
    $own = realpath(dirname(__DIR__) . '/src');
    $supplies = static function (string $autoloader) use ($own): bool {
        if ($own === false) {
            return false;
        }
        $psr4 = dirname($autoloader) . '/composer/autoload_psr4.php';
        if (!is_file($psr4)) {
            return false;
        }
        /** @var array<string, list<string>> $map */
        $map = require $psr4;
        foreach ($map['AlfredBez\\MagoSymfony\\'] ?? [] as $dir) {
            if (realpath($dir) === $own) {
                return true;
            }
        }

        return false;
    };

    foreach ($candidates as $autoloader) {
        if (!is_file($autoloader) || !$supplies($autoloader)) {
            continue;
        }

        try {
            require $autoloader;

            if (!class_exists(Worker::class) || !class_exists(SymfonyExtension::class)) {
                continue;
            }

            (new Worker(SymfonyExtension::create()))->run();
        } catch (Throwable $exception) {
            fwrite(STDERR, $exception->getMessage() . "\n");
            fflush(STDERR);
            exit(1);
        }

        return;
    }

    fwrite(
        STDERR,
        "mago-symfony-worker: could not locate Composer vendor/autoload.php. Run composer install first.\n",
    );
    fflush(STDERR);
    exit(1);
})();
