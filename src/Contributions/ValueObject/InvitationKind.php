<?php

declare(strict_types=1);

namespace App\Contributions\ValueObject;

/**
 * The piece an invited person contributes to (S30): an expert report about one venue or a guide.
 */
enum InvitationKind: string
{
    case ExpertReport = 'expert_report';
    case Guide = 'guide';
}
