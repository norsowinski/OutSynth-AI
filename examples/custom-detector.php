<?php

declare(strict_types=1);
use OutSynth\Contracts\Detector;
use OutSynth\Contracts\Signal;
use OutSynth\Engine;

return static function (Engine $engine): void {
    // Replace the HTTP slot in a service where all POST requests require a user agent.
    $engine->registerDetector('http', new class () implements Detector {
        public function detect(array $context): Signal
        {
            $request = $context['request'];
            $missing = $request->method === 'POST' && $request->agent === '';

            return new Signal($missing ? 2 : 0, 'Missing user agent on POST', .6);
        }
    });
};
