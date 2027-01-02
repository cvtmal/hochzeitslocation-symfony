<?php

declare(strict_types=1);

namespace App\Portal\Extension;

use App\Portal\ValueObject\PackagePrice;
use App\Shared\Extension\ContentBlockDefinition;
use App\Shared\Extension\ContentBlockPageDefault;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * The questions and answers at the end of `/fuer-locations` (#67). Until staff write a text, the
 * template shows the catalogue's five pairs, which is why there is no fallback here: a declared
 * fallback is a single paragraph. `site/offer/show.html.twig` and the block editor both read
 * DEFAULT_QUESTIONS, so the editor's hint cannot drift from the page.
 */
final class OfferFaqBlock implements ContentBlockDefinition, ContentBlockPageDefault
{
    public const string KEY = 'fuer_locations.faq';

    /** The page leaves this pair out once the offer is over. */
    public const string FOUNDING_QUESTION = 'offer.faq.default.founding.question';

    /** Keys in the `portal` catalogue, one pair per question. */
    public const array DEFAULT_QUESTIONS = [
        ['question' => 'offer.faq.default.free_cost.question', 'answer' => 'offer.faq.default.free_cost.answer'],
        ['question' => self::FOUNDING_QUESTION, 'answer' => 'offer.faq.default.founding.answer'],
        ['question' => 'offer.faq.default.contract.question', 'answer' => 'offer.faq.default.contract.answer'],
        ['question' => 'offer.faq.default.trial.question', 'answer' => 'offer.faq.default.trial.answer'],
        ['question' => 'offer.faq.default.invoice.question', 'answer' => 'offer.faq.default.invoice.answer'],
        ['question' => 'offer.faq.default.existing.question', 'answer' => 'offer.faq.default.existing.answer'],
    ];

    public function key(): string
    {
        return self::KEY;
    }

    public function label(): TranslatableInterface
    {
        return new TranslatableMessage('offer.blocks.faq.label', [], 'portal');
    }

    public function placement(): TranslatableInterface
    {
        return new TranslatableMessage('offer.blocks.faq.placement', [], 'portal');
    }

    public function maxLength(): int
    {
        return 3000;
    }

    public function fallback(): ?TranslatableInterface
    {
        return null;
    }

    /**
     * Question, answer, question, answer: the editor lists them as the page's paragraphs.
     */
    public function pageDefault(): array
    {
        $paragraphs = [];
        foreach (self::DEFAULT_QUESTIONS as $pair) {
            $paragraphs[] = new TranslatableMessage($pair['question'], ['until' => PackagePrice::foundingLastDay()], 'portal');
            $paragraphs[] = new TranslatableMessage($pair['answer'], ['until' => PackagePrice::foundingLastDay()], 'portal');
        }

        return $paragraphs;
    }
}
