<?php

declare(strict_types=1);

namespace App\Tests\Unit\Crm;

use App\Crm\ValueObject\ListingPhotoJudgement;
use App\Crm\ValueObject\ListingPhotoSubject;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Which judgements let a picture through (O-6), and that an answer outside the schema is no judgement.
 */
final class ListingPhotoJudgementTest extends TestCase
{
    #[DataProvider('rules')]
    public function test_usable_and_first_choice(string $subject, bool $suitable, int $quality, bool $usable, bool $endsTheSearch): void
    {
        $judgement = ListingPhotoJudgement::fromArray(['subject' => $subject, 'suitable' => $suitable, 'quality' => $quality, 'reason' => 'x']);

        self::assertNotNull($judgement);
        self::assertSame([$usable, $endsTheSearch], [$judgement->usable(), $judgement->endsTheSearch()]);
    }

    /**
     * @return iterable<string, array{string, bool, int, bool, bool}>
     */
    public static function rules(): iterable
    {
        yield 'a good exterior ends the search' => ['exterior', true, 4, true, true];
        yield 'a good hall ends the search' => ['hall', true, 5, true, true];
        yield 'a ship counts like an exterior' => ['ship', true, 4, true, true];
        yield 'an acceptable exterior is usable, the search goes on' => ['exterior', true, 3, true, false];
        yield 'the grounds never end the search' => ['grounds', true, 5, true, false];
        yield 'a weak hall is not usable' => ['hall', true, 2, false, false];
        yield 'unsuitable is not usable whatever the quality' => ['exterior', false, 5, false, false];
        yield 'food never passes, even marked suitable' => ['food_drink', true, 5, false, false];
        yield 'people never pass' => ['people', true, 5, false, false];
        yield 'a sign never passes' => ['sign_or_document', true, 4, false, false];
    }

    #[DataProvider('malformed')]
    public function test_an_answer_outside_the_schema_is_no_judgement(mixed $answer): void
    {
        self::assertNull(ListingPhotoJudgement::fromArray($answer));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function malformed(): iterable
    {
        yield 'not an object' => ['exterior'];
        yield 'an unknown subject' => [['subject' => 'castle', 'suitable' => true, 'quality' => 4, 'reason' => 'x']];
        yield 'suitable as text' => [['subject' => 'hall', 'suitable' => 'yes', 'quality' => 4, 'reason' => 'x']];
        yield 'quality out of range' => [['subject' => 'hall', 'suitable' => true, 'quality' => 6, 'reason' => 'x']];
        yield 'quality as text' => [['subject' => 'hall', 'suitable' => true, 'quality' => '4', 'reason' => 'x']];
        yield 'no reason' => [['subject' => 'hall', 'suitable' => true, 'quality' => 4]];
    }

    public function test_every_subject_has_a_rank_and_only_four_show_the_location(): void
    {
        $shown = array_filter(ListingPhotoSubject::cases(), static fn (ListingPhotoSubject $subject): bool => $subject->showsTheLocation());

        self::assertSame(['exterior', 'hall', 'ship', 'grounds'], array_map(static fn (ListingPhotoSubject $subject): string => $subject->value, array_values($shown)));
        self::assertLessThan(ListingPhotoSubject::Hall->rank(), ListingPhotoSubject::Exterior->rank());
        self::assertLessThan(ListingPhotoSubject::Grounds->rank(), ListingPhotoSubject::Hall->rank());
    }
}
