<?php

declare(strict_types=1);

namespace App\Contributions\ReadModel;

/**
 * The invitation a post was made from, for the panel in its editor (#92).
 */
final readonly class PostOrigin
{
    public function __construct(
        public string $invitationId,
        public string $name,
        public ?string $topicId,
        public ?string $topic,
    ) {
    }
}
