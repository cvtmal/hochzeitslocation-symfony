<?php

declare(strict_types=1);

namespace App\Contributions\ValueObject;

/**
 * What staff do next with a Hochzeitstipp or a Location-Empfehlung.
 */
enum NextStep: string
{
    case Invite = 'invite';
    case CopyLink = 'copy_link';
    case OpenInvitation = 'open_invitation';
    case ViewAnswers = 'view_answers';
    case EditText = 'edit_text';
    case ViewPage = 'view_page';
}
