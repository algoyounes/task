<?php

declare(strict_types=1);

return [
    'enabled' => true,
    'timezone' => 'UTC',
    'cache' => [
        'ttl' => (int) env('CIRCUIT_BREAKER_WINDOW', 300),
        'prefix' => 'circuit-breaker',
        'store' => 'default',
    ],
    'defaults' => [
        'failure_threshold' => (int) env('CIRCUIT_BREAKER_FAILURES', 5),
        'cooldown_period' => (int) env('CIRCUIT_BREAKER_COOLDOWN', 10),
        'success_threshold' => 1,
    ],
    'services' => [],
];
