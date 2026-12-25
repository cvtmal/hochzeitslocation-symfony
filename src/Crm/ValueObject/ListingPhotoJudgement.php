<?php

declare(strict_types=1);

namespace App\Crm\ValueObject;

/**
 * The picture check's answer for one candidate: what it shows, whether it may stand for the venue, how
 * good it is (1 to 5) and a short reason for the private report.
 */
final readonly class ListingPhotoJudgement
{
    public const int FIRST_CHOICE_QUALITY = 4;
    public const int MIN_QUALITY = 3;

    public function __construct(
        public ListingPhotoSubject $subject,
        public bool $suitable,
        public int $quality,
        public string $reason,
    ) {
    }

    /** Suitable, of a subject that shows the location, and good enough to use at all. */
    public function usable(): bool
    {
        return $this->suitable && $this->subject->showsTheLocation() && $this->quality >= self::MIN_QUALITY;
    }

    /** An exterior, hall or ship of quality 4 or more: no further candidate is looked at. */
    public function endsTheSearch(): bool
    {
        return $this->usable() && $this->subject->isFirstChoice() && $this->quality >= self::FIRST_CHOICE_QUALITY;
    }

    /**
     * @return array{subject: string, suitable: bool, quality: int, reason: string}
     */
    public function toArray(): array
    {
        return ['subject' => $this->subject->value, 'suitable' => $this->suitable, 'quality' => $this->quality, 'reason' => $this->reason];
    }

    /**
     * Null for anything outside the schema: a malformed answer is no judgement.
     */
    public static function fromArray(mixed $data): ?self
    {
        if (!\is_array($data)) {
            return null;
        }
        $subject = \is_string($data['subject'] ?? null) ? ListingPhotoSubject::tryFrom($data['subject']) : null;
        $quality = $data['quality'] ?? null;
        if (null === $subject || !\is_bool($data['suitable'] ?? null) || !\is_int($quality) || $quality < 1 || $quality > 5 || !\is_string($data['reason'] ?? null)) {
            return null;
        }

        return new self($subject, $data['suitable'], $quality, mb_substr(trim($data['reason']), 0, 300));
    }
}
