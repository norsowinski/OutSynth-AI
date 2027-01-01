<?php

declare(strict_types=1);

namespace OutSynth\Contracts;

interface Storage
{
    public function query(string $sql, array $args = []): array;

    public function execute(string $sql, array $args = []): int;

    public function transaction(callable $work): mixed;

    public function limit(string $key, int $window, int $now): int;

    public function limitCount(string $key, int $window, int $now): int;

    public function audit(string $event, string $subject = ''): void;

    public function cleanup(int $now): int;
}
