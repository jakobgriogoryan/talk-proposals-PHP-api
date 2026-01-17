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
        return User::findById($this->db, $id);
    }

    public function findByEmail(string $email): ?User
    {
        return User::findByEmail($this->db, $email);
    }

    public function create(array $data): User
    {
        return User::create($this->db, $data);
    }
}
