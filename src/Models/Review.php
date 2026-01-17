<?php

declare(strict_types=1);

namespace App\Models;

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
