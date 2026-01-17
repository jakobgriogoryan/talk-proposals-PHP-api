<?php

declare(strict_types=1);

namespace App\Models;

use App\Database\Database;

final class Review
{
    public int $id;
    public int $proposal_id;
    public int $reviewer_id;
    public int $rating;
    public ?string $comment = null;
    public string $created_at;
    public string $updated_at;
    public ?User $reviewer = null;

    public static function findById(Database $db, int $id): ?self
    {
        $stmt = $db->query(
            'SELECT r.*, u.id as reviewer_id, u.name as reviewer_name, u.email as reviewer_email, u.role as reviewer_role
             FROM reviews r
             LEFT JOIN users u ON r.reviewer_id = u.id
             WHERE r.id = ?',
            [$id]
        );
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        
        $review = self::fromArray($row);
        if ($row['reviewer_id']) {
            $review->reviewer = User::fromArray([
                'id' => $row['reviewer_id'],
                'name' => $row['reviewer_name'],
                'email' => $row['reviewer_email'],
                'role' => $row['reviewer_role'],
                'password' => '',
                'created_at' => '',
                'updated_at' => '',
            ]);
        }
        
        return $review;
    }

    public static function findByProposalAndReviewer(Database $db, int $proposalId, int $reviewerId): ?self
    {
        $stmt = $db->query(
            'SELECT * FROM reviews WHERE proposal_id = ? AND reviewer_id = ?',
            [$proposalId, $reviewerId]
        );
        $row = $stmt->fetch();
        return $row ? self::fromArray($row) : null;
    }

    public static function create(Database $db, array $data): self
    {
        $db->query(
            'INSERT INTO reviews (proposal_id, reviewer_id, rating, comment, created_at, updated_at)
             VALUES (?, ?, ?, ?, NOW(), NOW())',
            [$data['proposal_id'], $data['reviewer_id'], $data['rating'], $data['comment'] ?? null]
        );
        return self::findById($db, (int)$db->lastInsertId());
    }

    public function update(Database $db, array $data): self
    {
        $db->query(
            'UPDATE reviews SET rating = ?, comment = ?, updated_at = NOW() WHERE id = ?',
            [$data['rating'], $data['comment'] ?? null, $this->id]
        );
        return self::findById($db, $this->id);
    }

    public function toArray(): array
    {
        $data = [
            'id' => $this->id,
            'proposal_id' => $this->proposal_id,
            'reviewer_id' => $this->reviewer_id,
            'rating' => $this->rating,
            'comment' => $this->comment,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];

        if ($this->reviewer !== null) {
            $data['reviewer'] = $this->reviewer->toArray();
        }

        return $data;
    }

    public static function fromArray(array $data): self
    {
        $review = new self();
        $review->id = (int)$data['id'];
        $review->proposal_id = (int)$data['proposal_id'];
        $review->reviewer_id = (int)$data['reviewer_id'];
        $review->rating = (int)$data['rating'];
        $review->comment = $data['comment'] ?? null;
        $review->created_at = $data['created_at'];
        $review->updated_at = $data['updated_at'];
        return $review;
    }
}
