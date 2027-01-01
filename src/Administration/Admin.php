<?php

declare(strict_types=1);

namespace OutSynth\Administration;

use OutSynth\Contracts\Storage;

final readonly class Admin
{
    public function __construct(private Storage $db)
    {
    }

    public function create(string $name, string $password): void
    {
        if (!preg_match('/^[a-zA-Z0-9._-]{3,64}$/D', $name) || strlen($password) < 14 || strlen($password) > 72 || str_contains($password, "\0")) {
            throw new \InvalidArgumentException('Invalid account');
        }
        $this->db->execute('INSERT INTO @admins VALUES (?,?)', [$name, password_hash($password, PASSWORD_DEFAULT)]);
        $this->db->audit('admin.create', $name);
    }

    public function login(string $name, string $password, string $ip): bool
    {
        if ($this->db->limit('admin:' . $ip, 300, time()) > 8 || strlen($password) > 72 || str_contains($password, "\0") || !preg_match('/^[a-zA-Z0-9._-]{3,64}$/D', $name)) {
            return false;
        }
        $hash = $this->db->query('SELECT password_hash FROM @admins WHERE name=?', [$name])[0]['password_hash'] ?? null;
        $valid = $hash && password_verify($password, $hash);
        $this->db->audit($valid ? 'admin.login' : 'admin.failed', $valid ? $name : '');

        return (bool) $valid;
    }
}
