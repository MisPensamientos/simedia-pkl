<?php

namespace App\Services\ImageGeneration;

/** The classifier's answer about whether a story is about a named public figure. */
final readonly class ImageSubjectPlan
{
    public function __construct(
        public bool $hasPublicFigure,
        public ?string $subjectName,
        public string $reason,
        public string $subjectKind = 'none',
    ) {}
}
