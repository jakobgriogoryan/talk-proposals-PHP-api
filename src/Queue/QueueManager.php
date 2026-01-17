<?php

declare(strict_types=1);

namespace App\Queue;

use App\Config\Config;
use App\Database\Database;

/**
 * Queue manager for database-backed jobs.
 */
final class QueueManager
{
    public function __construct(
        private Config $config,
        private Database $db
    ) {
    }

    /**
     * Push a job to the queue.
     */
    public function push(string $queue, JobInterface $job): void
    {
        $payload = serialize($job);
        
        $this->db->query(
            'INSERT INTO jobs (queue, payload, attempts, available_at, created_at) 
             VALUES (?, ?, 0, ?, ?)',
            [
                $queue,
                $payload,
                time(),
                time(),
            ]
        );
    }

    /**
     * Process a single job from the queue.
     */
    public function process(string $queue = 'default', int $maxTries = 3): ?JobInterface
    {
        $this->db->beginTransaction();
        
        try {
            // Lock and get a job
            $stmt = $this->db->query(
                'SELECT * FROM jobs 
                 WHERE queue = ? AND available_at <= ? AND reserved_at IS NULL 
                 ORDER BY id ASC 
                 LIMIT 1 
                 FOR UPDATE',
                [$queue, time()]
            );
            
            $row = $stmt->fetch();
            
            if (!$row) {
                $this->db->commit();
                return null;
            }
            
            // Mark as reserved
            $this->db->query(
                'UPDATE jobs SET reserved_at = ? WHERE id = ?',
                [time(), $row['id']]
            );
            
            $this->db->commit();
            
            // Unserialize and execute job
            $job = unserialize($row['payload']);
            
            if (!$job instanceof JobInterface) {
                throw new \RuntimeException('Invalid job payload');
            }
            
            try {
                $job->handle();
                
                // Delete job on success
                $this->db->query('DELETE FROM jobs WHERE id = ?', [$row['id']]);
            } catch (\Throwable $e) {
                // Increment attempts
                $attempts = (int)$row['attempts'] + 1;
                
                if ($attempts >= $maxTries) {
                    // Move to failed_jobs
                    $this->db->query(
                        'INSERT INTO failed_jobs (queue, payload, exception, failed_at) 
                         VALUES (?, ?, ?, NOW())',
                        [$queue, $row['payload'], (string)$e]
                    );
                    $this->db->query('DELETE FROM jobs WHERE id = ?', [$row['id']]);
                } else {
                    // Retry later (exponential backoff)
                    $delay = min(60 * pow(2, $attempts - 1), 3600);
                    $this->db->query(
                        'UPDATE jobs SET attempts = ?, reserved_at = NULL, available_at = ? WHERE id = ?',
                        [$attempts, time() + $delay, $row['id']]
                    );
                }
                
                throw $e;
            }
            
            return $job;
        } catch (\Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }

    /**
     * Get database instance (for worker script).
     */
    public function getDatabase(): Database
    {
        return $this->db;
    }
}
