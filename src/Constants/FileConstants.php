<?php

declare(strict_types=1);

namespace App\Constants;

final class FileConstants
{
    public const MAX_FILE_SIZE_KB = 4096;
    public const MAX_FILE_SIZE_BYTES = 4_194_304;
    public const ALLOWED_MIME_TYPES = ['application/pdf'];
    public const ALLOWED_EXTENSIONS = ['pdf'];
    public const PROPOSAL_STORAGE_DISK = 'public';
    public const PROPOSAL_STORAGE_PATH = 'proposals';
}
