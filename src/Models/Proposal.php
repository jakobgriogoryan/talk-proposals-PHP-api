<?php

declare(strict_types=1);

namespace App\Models;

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

    public function toArray(): array
    {
        $data = [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'title' => $this->title,
            'description' => $this->description,
            'file_path' => $this->file_path,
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
