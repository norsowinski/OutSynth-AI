<?php

declare(strict_types=1);

return [
    'version' => 1,
    'refresh_seconds' => 900,
    'evidence_seconds' => 120,
    'mode' => 'monitor', 'missing' => 'monitor', 'failure' => 'allow', 'challenge_pass' => 'monitor',
    'protected' => ['/'], 'excluded' => [], 'allow' => [], 'deny' => [], 'trusted_proxies' => [],
    'session_seconds' => 1800, 'challenge_seconds' => 90, 'limit' => 60, 'window' => 60, 'payload_bytes' => 16384, 'import_bytes' => 4194304,
    'block_message' => 'Request denied', 'challenge_message' => 'Verification required',
    'storage' => ['dsn' => 'sqlite:' . dirname(__DIR__) . '/storage/outsynth.sqlite', 'user' => '', 'password' => '', 'prefix' => 'outsynth_', 'logging' => true, 'raw' => false, 'ip' => 'omit', 'days' => 30, 'audit_days' => 90, 'sample_days' => 180, 'fields' => ['browser', 'gpu', 'cpu', 'behavior']],
    'privacy' => ['consent' => true, 'fields' => ['browser', 'canvas', 'gpu', 'cpu', 'behavior', 'audio'], 'browser_fields' => ['ua', 'platform', 'language', 'languages', 'timezone', 'width', 'height', 'availableWidth', 'availableHeight', 'ratio', 'depth', 'cores', 'memory', 'touch', 'pointer', 'features', 'plugins', 'mime', 'permissions', 'webdriver', 'hints']],
    'benchmark' => ['wasm' => true, 'workers' => true, 'budget' => 300],
    'ml' => ['enabled' => true, 'type' => 'neural_network'],
    'scoring' => ['rule' => 0.5, 'ai' => 0.5, 'medium' => 30, 'high' => 65, 'coverage' => 0.5, 'corroboration' => 1.0, 'groups' => ['automation' => 35, 'hardware' => 20, 'network' => 30]],
    'detection' => [
        'automation' => ['enabled' => true, 'weight' => 30, 'threshold' => 1, 'max' => 30, 'group' => 'automation'],
        'browser' => ['enabled' => true, 'weight' => 10, 'threshold' => 2, 'max' => 10, 'group' => 'automation'],
        'http' => ['enabled' => true, 'weight' => 10, 'threshold' => 2, 'max' => 10, 'group' => 'automation'],
        'network' => ['enabled' => true, 'weight' => 10, 'threshold' => 1, 'max' => 10, 'group' => 'network'],
        'frequency' => ['enabled' => true, 'weight' => 20, 'threshold' => 30, 'max' => 20, 'group' => 'network'],
        'canvas' => ['enabled' => true, 'weight' => 10, 'threshold' => 1, 'max' => 10, 'group' => 'rendering'],
        'gpu' => ['enabled' => true, 'weight' => 8, 'threshold' => 1, 'max' => 8, 'group' => 'hardware'],
        'cpu' => ['enabled' => true, 'weight' => 8, 'threshold' => 3, 'max' => 8, 'group' => 'hardware'],
        'behavior' => ['enabled' => true, 'weight' => 12, 'threshold' => 1, 'max' => 12, 'group' => 'interaction'],
        'fingerprint' => ['enabled' => true, 'weight' => 8, 'threshold' => 1, 'max' => 8, 'group' => 'rendering'],
        'audio' => ['enabled' => false, 'weight' => 5, 'threshold' => 1, 'max' => 5, 'group' => 'rendering']
    ]
];
