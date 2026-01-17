<?php

declare(strict_types=1);

namespace App\Models;

use App\Database\Database;

final class Tag
{
    public int $id;
    public string $name;
    public string $created_at;
    public string $updated_at;

    public static function findById(Database $db, int $id): ?self
    {
        $stmt = $db->query('SELECT * FROM tags WHERE id = ?', [$id]);
        $row = $stmt->fetch();
        return $row ? self::fromArray($row) : null;
    }

    public static function findByName(Database $db, string $name): ?self
    {
        $stmt = $db->query('SELECT * FROM tags WHERE name = ?', [$name]);
        $row = $stmt->fetch();
        return $row ? self::fromArray($row) : null;
    }

    public static function firstOrCreate(Database $db, string $name): self
    {
        $tag = self::findByName($db, $name);
        if ($tag) {
            return $tag;
        }

        $db->query(
            'INSERT INTO tags (name, created_at, updated_at) VALUES (?, NOW(), NOW())',
            [$name]
        );
        return self::findById($db, (int)$db->lastInsertId());
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    public static function fromArray(array $data): self
    {
        $tag = new self();
        $tag->id = (int)$data['id'];
        $tag->name = $data['name'];
        $tag->created_at = $data['created_at'];
        $tag->updated_at = $data['updated_at'];
        return $tag;
    }
}
