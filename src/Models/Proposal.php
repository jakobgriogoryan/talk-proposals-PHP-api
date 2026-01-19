<?php

declare(strict_types=1);

namespace App\Models;

use App\Database\Database;

final class Proposal
{
    public int $id;
    public int $user_id;
    public string $title;
    public string $description;
    public ?string $file_path = null;
    public string $status;
    public string $created_at;
    public string $updated_at;
    public ?User $user = null;
    public array $tags = [];
    public ?float $avg_rating = null;
    public ?int $reviews_count = null;

    public static function getTableName(): string
    {
        return 'proposals';
    }

    public static function findById(Database $db, int $id): ?self
    {
        $stmt = $db->query(
            'SELECT p.*, u.id as user_id, u.name as user_name, u.email as user_email, u.role as user_role,
                    (SELECT COUNT(*) FROM reviews WHERE proposal_id = p.id) as reviews_count
             FROM proposals p
             LEFT JOIN users u ON p.user_id = u.id
             WHERE p.id = ?',
            [$id]
        );
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }

        $proposal = self::fromArray([
            'id' => $row['id'],
            'user_id' => $row['user_id'],
            'title' => $row['title'],
            'description' => $row['description'],
            'file_path' => $row['file_path'] ?? null,
            'status' => $row['status'],
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at'],
        ]);
        
        // Set reviews_count if available
        if (isset($row['reviews_count'])) {
            $proposal->reviews_count = (int)$row['reviews_count'];
        }

        if ($row['user_id'] ?? null) {
            $proposal->user = User::fromArray([
                'id' => $row['user_id'],
                'name' => $row['user_name'],
                'email' => $row['user_email'],
                'role' => $row['user_role'],
                'password' => '',
                'created_at' => '',
                'updated_at' => '',
            ]);
        }

        // Load tags
        $tagStmt = $db->query(
            'SELECT t.* FROM tags t
             INNER JOIN proposal_tag pt ON t.id = pt.tag_id
             WHERE pt.proposal_id = ?',
            [$id]
        );
        $tagRows = $tagStmt->fetchAll();
        $proposal->tags = [];
        foreach ($tagRows as $tagRow) {
            $proposal->tags[] = Tag::fromArray($tagRow);
        }

        return $proposal;
    }

    public static function create(Database $db, array $data): self
    {
        $db->query(
            'INSERT INTO proposals (user_id, title, description, file_path, status, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, NOW(), NOW())',
            [$data['user_id'], $data['title'], $data['description'], $data['file_path'] ?? null, $data['status'] ?? 'pending']
        );
        return self::findById($db, (int)$db->lastInsertId());
    }

    public function update(Database $db, array $data): self
    {
        $updates = [];
        $params = [];

        if (isset($data['title'])) {
            $updates[] = 'title = ?';
            $params[] = $data['title'];
        }
        if (isset($data['description'])) {
            $updates[] = 'description = ?';
            $params[] = $data['description'];
        }
        if (isset($data['file_path'])) {
            $updates[] = 'file_path = ?';
            $params[] = $data['file_path'];
        }
        if (isset($data['status'])) {
            $updates[] = 'status = ?';
            $params[] = $data['status'];
        }

        if (!empty($updates)) {
            $updates[] = 'updated_at = NOW()';
            $params[] = $this->id;
            $sql = 'UPDATE proposals SET ' . implode(', ', $updates) . ' WHERE id = ?';
            $db->query($sql, $params);
        }

        if (isset($data['tags'])) {
            self::syncTags($db, $this->id, $data['tags']);
        }

        return self::findById($db, $this->id);
    }

    public function delete(Database $db): void
    {
        $db->query('DELETE FROM proposals WHERE id = ?', [$this->id]);
    }

    public static function syncTags(Database $db, int $proposalId, array $tagNames): void
    {
        $db->query('DELETE FROM proposal_tag WHERE proposal_id = ?', [$proposalId]);

        foreach ($tagNames as $tagName) {
            $tag = Tag::firstOrCreate($db, (string)$tagName);
            $db->query(
                'INSERT IGNORE INTO proposal_tag (proposal_id, tag_id) VALUES (?, ?)',
                [$proposalId, $tag->id]
            );
        }
    }

    public function toArray(): array
    {
        $data = [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'title' => $this->title,
            'description' => $this->description,
            // Match Laravel's ProposalResource format: return download URL path instead of raw filename
            'file_path' => $this->file_path ? '/proposals/' . $this->id . '/download' : null,
            'status' => $this->status,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];

        if ($this->user !== null) {
            $data['user'] = $this->user->toArray();
        }

        if (!empty($this->tags)) {
            $data['tags'] = array_map(fn($tag) => is_object($tag) ? $tag->toArray() : $tag, $this->tags);
        }

        if ($this->avg_rating !== null) {
            $data['avg_rating'] = $this->avg_rating;
        }

        if ($this->reviews_count !== null) {
            $data['reviews_count'] = $this->reviews_count;
        }

        return $data;
    }

    public static function fromArray(array $data): self
    {
        $proposal = new self();
        $proposal->id = (int)$data['id'];
        $proposal->user_id = (int)$data['user_id'];
        $proposal->title = $data['title'];
        $proposal->description = $data['description'];
        $proposal->file_path = $data['file_path'] ?? null;
        $proposal->status = $data['status'];
        $proposal->created_at = $data['created_at'];
        $proposal->updated_at = $data['updated_at'];
        return $proposal;
    }
}
