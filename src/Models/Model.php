<?php

declare(strict_types=1);

namespace App\Models;

use App\Database\Database;

/**
 * Base model class providing common query methods.
 */
abstract class Model
{
    protected static ?Database $db = null;

    /**
     * Set the database instance for model queries.
     */
    public static function setDatabase(Database $database): void
    {
        self::$db = $database;
    }

    /**
     * Get the database instance.
     */
    protected static function getDb(): Database
    {
        if (self::$db === null) {
            throw new \RuntimeException('Database not set on Model. Call Model::setDatabase() first.');
        }
        return self::$db;
    }

    /**
     * Get table name for the model.
     */
    abstract public static function getTableName(): string;

    /**
     * Find a model by ID.
     */
    abstract public static function findById(Database $db, int $id): ?static;

    /**
     * Create a model from array data.
     */
    abstract public static function fromArray(array $data): static;

    /**
     * Convert model to array.
     */
    abstract public function toArray(): array;
}
