<?php

declare(strict_types=1);

use Symfony\Component\Dotenv\Dotenv;
use Symfony\Component\Filesystem\Filesystem;

require dirname(__DIR__).'/vendor/autoload.php';

(new Dotenv())->bootEnv(dirname(__DIR__).'/.env');

// Each process has its own cache, share, media and content directories (.env.test, services.yaml):
// ParaTest numbers its processes in TEST_TOKEN, a plain phpunit has none. In /tmp, because the
// container's own disk is faster than the bind mount. In $_ENV too, for the tests' child processes.
// Emptied at start: a kernel with debug off never checks freshness, so createClient(['debug' => false])
// would otherwise run on whatever container, routes, catalogues and Twig cache it first built.
$directory = sys_get_temp_dir().'/app-tests'.($_SERVER['TEST_TOKEN'] ?? '');
(new Filesystem())->remove($directory);
$_SERVER['APP_CACHE_DIR'] = $_ENV['APP_CACHE_DIR'] = $directory;
$_SERVER['APP_SHARE_DIR'] = $_ENV['APP_SHARE_DIR'] = $directory;

if ($_SERVER['APP_DEBUG']) {
    umask(0000);
}
