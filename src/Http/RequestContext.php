<?php

declare(strict_types=1);

namespace OutSynth\Http;

final readonly class RequestContext
{
    public function __construct(
        public string $ip,
        public string $path = '/',
        public string $agent = '',
        public string $language = '',
        public string $forwarded = '',
        public string $session = '',
        public string $method = 'GET',
        public string $platform = '',
    ) {
    }

    public static function fromGlobals(): self
    {
        return new self($_SERVER['REMOTE_ADDR'] ?? '', explode('?', $_SERVER['REQUEST_URI'] ?? '/', 2)[0], substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 512), substr($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '', 0, 128), $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '', is_string($_COOKIE['outsynth'] ?? null) ? $_COOKIE['outsynth'] : '', $_SERVER['REQUEST_METHOD'] ?? 'GET', trim($_SERVER['HTTP_SEC_CH_UA_PLATFORM'] ?? '', '"'));
    }
}
