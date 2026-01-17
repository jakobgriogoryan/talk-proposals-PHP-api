<?php

declare(strict_types=1);

namespace App\Models;

final class Tag
{
    public int $id;
    public string $name;
    public string $created_at;
    public string $updated_at;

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
