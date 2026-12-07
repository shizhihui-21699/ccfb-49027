<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/AssertionFailed.php';
require __DIR__ . '/TestCase.php';
require __DIR__ . '/MarketFixture.php';

$classes = [
    'App\\Tests\\WaterChangePolicyTest',
    'App\\Tests\\RelocationTemperatureTest',
    'App\\Tests\\MortalityIsolationTest',
    'App\\Tests\\OutboundPriorityTest',
    'App\\Tests\\TruckSpeciesLimitTest',
    'App\\Tests\\PlannerVsForemanTest',
];

foreach ($classes as $class) {
    $file = __DIR__ . '/' . substr($class, strrpos($class, '\\') + 1) . '.php';
    require $file;
}

$anyFailure = false;
foreach ($classes as $class) {
    echo "\n=== {$class} ===\n";
    /** @var \App\Tests\TestCase $suite */
    $suite = new $class();
    $suite->run();
    echo $suite->summary();
    $anyFailure = $anyFailure || $suite->hasFailures();
}

exit($anyFailure ? 1 : 0);
