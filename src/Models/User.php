<?php

declare(strict_types=1);

namespace App\Models;

use App\Database\Database;

final class User
{
    public int $id;
    public string $name;
    public string $email;
    public string $password;
    public string $role;
    public string $created_at;
    public string $updated_at;

    public static function findById(Database $db, int $id): ?self
    {
        $stmt = $db->query('SELECT * FROM users WHERE id = ?', [$id]);
        $row = $stmt->fetch();
        return $row ? self::fromArray($row) : null;
    }

    public static function findByEmail(Database $db, string $email): ?self
    {
        $stmt = $db->query('SELECT * FROM users WHERE email = ?', [$email]);
        $row = $stmt->fetch();
        return $row ? self::fromArray($row) : null;
    }

    public static function create(Database $db, array $data): self
    {
        $db->query(
            'INSERT INTO users (name, email, password, role, created_at, updated_at)
             VALUES (?, ?, ?, ?, NOW(), NOW())',
            [$data['name'], $data['email'], $data['password'], $data['role']]
        );
        return self::findById($db, (int)$db->lastInsertId());
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isReviewer(): bool
    {
        return $this->role === 'reviewer' || $this->role === 'admin';
    }

    public function isSpeaker(): bool
    {
        return $this->role === 'speaker' || $this->role === 'admin';
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    public static function fromArray(array $data): self
    {
        $user = new self();
        $user->id = (int)$data['id'];
        $user->name = $data['name'];
        $user->email = $data['email'];
        $user->password = $data['password'];
        $user->role = $data['role'];
        $user->created_at = $data['created_at'];
        $user->updated_at = $data['updated_at'];
        return $user;
    }
}
