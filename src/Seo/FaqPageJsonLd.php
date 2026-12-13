<?php

declare(strict_types=1);

namespace App\Seo;

/**
 * SEO-2: an FAQPage (#69). The caller passes only answered questions, in the order the page shows them.
 */
final class FaqPageJsonLd
{
    /**
     * @param list<array{question: string, answer: string}> $items
     *
     * @return array<string, mixed>
     */
    public static function build(array $items): array
    {
        $questions = [];
        foreach ($items as $item) {
            $questions[] = [
                '@type' => 'Question',
                'name' => $item['question'],
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $item['answer']],
            ];
        }

        return ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => $questions];
    }
}
