<?php

declare(strict_types=1);

namespace App\Tests\Support\Contributions;

/**
 * A valid POST body for each step of a Location-Empfehlung (#98).
 */
final class QuestionnaireFields
{
    /**
     * @param array<string, mixed> $changes by field code
     *
     * @return array{questionnaire: array<string, mixed>}
     */
    public static function step(int $step, array $changes = []): array
    {
        $fields = match ($step) {
            1 => ['full_name' => 'Anna Muster', 'email' => 'anna@example.ch', 'profession' => 'dj_music', 'portrait' => 'DJ seit 2010.'],
            2 => ['location' => 'Unser Garten, Stäfa', 'why_special' => 'Die Aussicht.'],
            3 => ['rain_plan' => 'In die Scheune.'],
            4 => ['top_tips' => 'Früh aufbauen.'],
            5 => ['dj_noise_curfew' => 'Ab 2 Uhr leise.'],
            6 => ['links' => ['https://www.youtube.com/watch?v=abc'], 'photo_credit' => 'Anna Muster'],
            7 => ['media_rights' => '1', 'text_exclusivity' => '1'],
            default => throw new \LogicException("There is no step {$step}."),
        };

        return ['questionnaire' => ['_token' => 'csrf-token', ...$fields, ...$changes]];
    }
}
