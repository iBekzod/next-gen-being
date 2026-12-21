<?php

namespace App\Domain\Profile\Cv;

use RuntimeException;

/** Extraction failed for a reason the user can act on. `errorCode`: file_unreadable|pdf_encrypted|too_many_pages|no_text_found. */
class CvExtractionException extends RuntimeException
{
    public function __construct(public readonly string $errorCode)
    {
        parent::__construct($errorCode); // never carries file content
    }
}
