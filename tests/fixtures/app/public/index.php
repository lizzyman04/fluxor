<?php

require __DIR__ . '/../../../../vendor/autoload.php';

$app = new Fluxor\Core\App(\dirname(__DIR__));
$app->cors()->allowOrigins(['https://one.example', 'https://two.example']);
$app->run();
