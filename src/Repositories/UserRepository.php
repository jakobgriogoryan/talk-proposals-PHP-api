<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database\Database;
use App\Models\User;

final class UserRepository
{
    public function __construct(private Database $db)
    {
    }

    public function findById(int $id): ?User
    {
        $stmt = $this->db->query('SELECT * FROM users WHERE id = ?', [$id]);
        $row = $stmt->fetch();
        return $row ? User::fromArray($row) : null;
    }

    public function findByEmail(string $email): ?User
    {
        $stmt = $this->db->query('SELECT * FROM users WHERE email = ?', [$email]);
        $row = $stmt->fetch();
        return $row ? User::fromArray($row) : null;
    }

    public function create(array $data): User
    {
        $this->db->query(
            'INSERT INTO users (name, email, password, role, created_at, updated_at) 
             VALUES (?, ?, ?, ?, NOW(), NOW())',
            [$data['name'], $data['email'], $data['password'], $data['role']]
        );
        return $this->findById((int)$this->db->lastInsertId());
    }
}
