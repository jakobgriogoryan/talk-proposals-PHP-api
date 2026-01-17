<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database\Database;
use App\Models\Tag;
use App\Constants\PaginationConstants;

final class TagRepository
{
    public function __construct(private Database $db)
    {
    }

    public function findById(int $id): ?Tag
    {
        return Tag::findById($this->db, $id);
    }

    public function findByName(string $name): ?Tag
    {
        return Tag::findByName($this->db, $name);
    }

    public function firstOrCreate(string $name): Tag
    {
        return Tag::firstOrCreate($this->db, $name);
    }

    public function search(string $search, int $perPage = 50, int $page = 1): array
    {
        $offset = ($page - 1) * $perPage;
        
        $where = '';
        $params = [];
        if ($search !== null && $search !== '') {
            $where = 'WHERE name LIKE ?';
            $params[] = '%' . $search . '%';
        }

        $sql = "SELECT * FROM tags $where ORDER BY name ASC LIMIT ? OFFSET ?";
        $params[] = $perPage;
        $params[] = $offset;

        $stmt = $this->db->query($sql, $params);
        $rows = $stmt->fetchAll();

        $tags = [];
        foreach ($rows as $row) {
            $tags[] = Tag::fromArray($row);
        }

        // Get total count
        $countSql = "SELECT COUNT(*) as total FROM tags $where";
        $countParams = $search ? ['%' . $search . '%'] : [];
        $countStmt = $this->db->query($countSql, $countParams);
        $total = (int)$countStmt->fetch()['total'];

        return [
            'data' => $tags,
            'total' => $total,
            'per_page' => $perPage,
            'current_page' => $page,
            'last_page' => (int)ceil($total / $perPage),
        ];
    }

    public function all(int $perPage = 50, int $page = 1): array
    {
        return $this->search('', $perPage, $page);
    }
}
