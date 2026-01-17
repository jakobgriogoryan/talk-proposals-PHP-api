<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Database\Database;
use App\Models\Proposal;
use App\Models\User;
use App\Models\Tag;
use App\Constants\PaginationConstants;

final class ProposalRepository
{
    public function __construct(private Database $db)
    {
    }

    public function findById(int $id): ?Proposal
    {
        return Proposal::findById($this->db, $id);
    }

    public function findByUser(int $userId, array $filters = [], int $perPage = 15, int $page = 1): array
    {
        return $this->search(['user_id' => $userId] + $filters, $perPage, $page);
    }

    public function search(array $filters = [], int $perPage = 15, int $page = 1): array
    {
        $offset = ($page - 1) * $perPage;
        $where = ['1=1'];
        $params = [];

        if (isset($filters['user_id'])) {
            $where[] = 'p.user_id = ?';
            $params[] = $filters['user_id'];
        }

        if (isset($filters['status'])) {
            $where[] = 'p.status = ?';
            $params[] = $filters['status'];
        }

        if (isset($filters['search'])) {
            $where[] = 'p.title LIKE ?';
            $params[] = '%' . $filters['search'] . '%';
        }

        if (isset($filters['tags']) && is_array($filters['tags']) && count($filters['tags']) > 0) {
            $tagIds = array_map('intval', array_filter($filters['tags']));
            $placeholders = implode(',', array_fill(0, count($tagIds), '?'));
            $where[] = "p.id IN (
                SELECT pt.proposal_id FROM proposal_tag pt WHERE pt.tag_id IN ($placeholders)
            )";
            $params = array_merge($params, $tagIds);
        }

        $sql = "SELECT DISTINCT p.*, u.id as user_id, u.name as user_name, u.email as user_email, u.role as user_role
                FROM proposals p
                LEFT JOIN users u ON p.user_id = u.id
                WHERE " . implode(' AND ', $where) . "
                ORDER BY p.created_at DESC
                LIMIT ? OFFSET ?";
        $params[] = $perPage;
        $params[] = $offset;

        $stmt = $this->db->query($sql, $params);
        $rows = $stmt->fetchAll();

        $proposals = [];
        foreach ($rows as $row) {
            $proposal = Proposal::fromArray([
                'id' => $row['id'],
                'user_id' => $row['user_id'],
                'title' => $row['title'],
                'description' => $row['description'],
                'file_path' => $row['file_path'] ?? null,
                'status' => $row['status'],
                'created_at' => $row['created_at'],
                'updated_at' => $row['updated_at'],
            ]);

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
            $tagStmt = $this->db->query(
                'SELECT t.* FROM tags t
                 INNER JOIN proposal_tag pt ON t.id = pt.tag_id
                 WHERE pt.proposal_id = ?',
                [$proposal->id]
            );
            $tagRows = $tagStmt->fetchAll();
            $proposal->tags = [];
            foreach ($tagRows as $tagRow) {
                $proposal->tags[] = Tag::fromArray($tagRow);
            }

            $proposals[] = $proposal;
        }

        // Build count query
        $countWhere = [];
        $countParams = [];
        
        if (isset($filters['user_id'])) {
            $countWhere[] = 'p.user_id = ?';
            $countParams[] = $filters['user_id'];
        }
        if (isset($filters['status'])) {
            $countWhere[] = 'p.status = ?';
            $countParams[] = $filters['status'];
        }
        if (isset($filters['search'])) {
            $countWhere[] = 'p.title LIKE ?';
            $countParams[] = '%' . $filters['search'] . '%';
        }
        
        $countWhereStr = count($countWhere) > 0 ? 'WHERE ' . implode(' AND ', $countWhere) : '';
        
        if (isset($filters['tags']) && is_array($filters['tags']) && count($filters['tags']) > 0) {
            $tagIds = array_map('intval', array_filter($filters['tags']));
            $placeholders = implode(',', array_fill(0, count($tagIds), '?'));
            $countSql = "SELECT COUNT(DISTINCT p.id) as total 
                         FROM proposals p 
                         INNER JOIN proposal_tag pt ON p.id = pt.proposal_id
                         $countWhereStr 
                         AND pt.tag_id IN ($placeholders)";
            $countParams = array_merge($countParams, $tagIds);
        } else {
            $countSql = "SELECT COUNT(*) as total FROM proposals p $countWhereStr";
        }
        
        $countStmt = $this->db->query($countSql, $countParams);
        $total = (int)$countStmt->fetch()['total'];

        return [
            'data' => $proposals,
            'total' => $total,
            'per_page' => $perPage,
            'current_page' => $page,
            'last_page' => (int)ceil($total / $perPage),
        ];
    }

    public function create(array $data): Proposal
    {
        $proposal = Proposal::create($this->db, $data);
        
        if (isset($data['tags']) && is_array($data['tags']) && count($data['tags']) > 0) {
            Proposal::syncTags($this->db, $proposal->id, $data['tags']);
            return $this->findById($proposal->id);
        }
        
        return $proposal;
    }

    public function update(int $id, array $data): Proposal
    {
        $proposal = $this->findById($id);
        if (!$proposal) {
            throw new \RuntimeException("Proposal with ID $id not found");
        }
        return $proposal->update($this->db, $data);
    }

    public function delete(int $id): void
    {
        $proposal = $this->findById($id);
        if (!$proposal) {
            throw new \RuntimeException("Proposal with ID $id not found");
        }
        $proposal->delete($this->db);
    }

    public function getTopRated(int $limit = 10): array
    {
        $stmt = $this->db->query(
            'SELECT p.*, u.id as user_id, u.name as user_name, u.email as user_email, u.role as user_role,
                    AVG(r.rating) as avg_rating, COUNT(r.id) as reviews_count
             FROM proposals p
             LEFT JOIN users u ON p.user_id = u.id
             LEFT JOIN reviews r ON p.id = r.proposal_id
             WHERE p.status = ?
             GROUP BY p.id, u.id, u.name, u.email, u.role
             HAVING AVG(r.rating) >= ? AND COUNT(r.id) > 0
             ORDER BY avg_rating DESC, reviews_count DESC
             LIMIT ?',
            ['approved', PaginationConstants::MIN_TOP_RATED_RATING, $limit]
        );

        $rows = $stmt->fetchAll();
        $proposals = [];

        foreach ($rows as $row) {
            $proposal = Proposal::fromArray([
                'id' => $row['id'],
                'user_id' => $row['user_id'],
                'title' => $row['title'],
                'description' => $row['description'],
                'file_path' => $row['file_path'] ?? null,
                'status' => $row['status'],
                'created_at' => $row['created_at'],
                'updated_at' => $row['updated_at'],
            ]);

            $proposal->avg_rating = (float)$row['avg_rating'];
            $proposal->reviews_count = (int)$row['reviews_count'];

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
            $tagStmt = $this->db->query(
                'SELECT t.* FROM tags t
                 INNER JOIN proposal_tag pt ON t.id = pt.tag_id
                 WHERE pt.proposal_id = ?',
                [$proposal->id]
            );
            $tagRows = $tagStmt->fetchAll();
            $proposal->tags = [];
            foreach ($tagRows as $tagRow) {
                $proposal->tags[] = Tag::fromArray($tagRow);
            }

            $proposals[] = $proposal;
        }

        return $proposals;
    }
}
