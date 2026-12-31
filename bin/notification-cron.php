<?php

declare(strict_types=1);

use App\Kernel;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\ConsoleOutput;
use Symfony\Component\Dotenv\Dotenv;

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit(1);
}

$projectDir = dirname(__DIR__);

chdir($projectDir);

require $projectDir.'/vendor/autoload.php';

$_SERVER['APP_ENV'] = $_ENV['APP_ENV'] = 'prod';
$_SERVER['APP_DEBUG'] = $_ENV['APP_DEBUG'] = '0';

(new Dotenv())->bootEnv($projectDir.'/.env');

$application = new Application(new Kernel('prod', false));
$application->setAutoExit(false);

$input = new ArrayInput([
    'command' => 'app:notifications:process',
    '--no-interaction' => true,
]);

exit($application->run($input, new ConsoleOutput()));
