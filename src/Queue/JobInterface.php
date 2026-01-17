<?php

declare(strict_types=1);

namespace App\Queue;

/**
 * Job interface for queue workers.
 */
interface JobInterface
{
    /**
     * Execute the job.
     */
    public function handle(): void;
}
