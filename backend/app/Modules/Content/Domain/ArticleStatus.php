<?php

declare(strict_types=1);

namespace App\Modules\Content\Domain;

enum ArticleStatus: string
{
    case Draft = 'draft';
    case InReview = 'in_review';
    case ChangesRequested = 'changes_requested';
    case Approved = 'approved';
    case Published = 'published';
    case Archived = 'archived';

    /** Only these may be edited; editing anything reviewed would bypass the review. */
    public function isEditable(): bool
    {
        return $this === self::Draft || $this === self::ChangesRequested;
    }
}
