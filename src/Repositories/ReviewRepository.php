<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database\Database;
use App\Models\Review;
use App\Models\User;

final class ReviewRepository
{
    public function __construct(private Database $db)
    {
    }

    public function findById(int $id): ?Review
    {
        return Review::findById($this->db, $id);
    }

    public function findByProposalAndReviewer(int $proposalId, int $reviewerId): ?Review
    {
        return Review::findByProposalAndReviewer($this->db, $proposalId, $reviewerId);
    }

    public function create(array $data): Review
    {
        return Review::create($this->db, $data);
    }

    public function update(int $id, array $data): Review
    {
        $review = $this->findById($id);
        if (!$review) {
            throw new \RuntimeException("Review with ID $id not found");
        }
        return $review->update($this->db, $data);
    }

    public function findByProposal(int $proposalId, int $perPage = 10, int $page = 1): array
    {
        $offset = ($page - 1) * $perPage;

        $stmt = $this->db->query(
            'SELECT r.*, u.id as reviewer_id, u.name as reviewer_name, u.email as reviewer_email, u.role as reviewer_role
             FROM reviews r
             LEFT JOIN users u ON r.reviewer_id = u.id
             WHERE r.proposal_id = ?
             ORDER BY r.created_at DESC
             LIMIT ? OFFSET ?',
            [$proposalId, $perPage, $offset]
        );
        
        $rows = $stmt->fetchAll();
        $reviews = [];
        
        foreach ($rows as $row) {
            $review = Review::fromArray($row);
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
            $reviews[] = $review;
        }

        $countStmt = $this->db->query('SELECT COUNT(*) as total FROM reviews WHERE proposal_id = ?', [$proposalId]);
        $total = (int)$countStmt->fetch()['total'];

        return [
            'data' => $reviews,
            'total' => $total,
            'per_page' => $perPage,
            'current_page' => $page,
            'last_page' => (int)ceil($total / $perPage),
        ];
    }
}
