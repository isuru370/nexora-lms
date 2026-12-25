<?php

namespace App\Services\Staff;

/**
 * What we may copy from the same person's profile on another site.
 */
final class ExistingProfile
{
    public function __construct(
        public readonly string $siteSlug,
        public readonly string $siteName,
        public readonly bool $ownSite,
        public readonly ?string $subjectLine,
        public readonly ?string $bio,
        public readonly ?string $photoPath,
    ) {}
}
