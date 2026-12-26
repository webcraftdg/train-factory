<?php
declare(strict_types=1);

$root = dirname(__DIR__, 2);
require_once $root.'/vendor/autoload.php';

if (is_file($root.'/.env') && class_exists(\Symfony\Component\Dotenv\Dotenv::class)) {
    (new \Symfony\Component\Dotenv\Dotenv())->bootEnv($root.'/.env', 'test');
}
require_once __DIR__.'/Support/Fixtures.php';
require_once __DIR__.'/Support/DatabaseTestCase.php';
