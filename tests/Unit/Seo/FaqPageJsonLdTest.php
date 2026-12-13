<?php

declare(strict_types=1);

namespace App\Tests\Unit\Seo;

use App\Seo\FaqPageJsonLd;
use PHPUnit\Framework\TestCase;

final class FaqPageJsonLdTest extends TestCase
{
    public function test_each_item_becomes_a_question_with_its_answer_in_order(): void
    {
        $data = FaqPageJsonLd::build([
            ['question' => 'Wie viele Gäste passen in Schloss Seeblick?', 'answer' => 'Bis 120 Gäste.'],
            ['question' => 'Gibt es Parkplätze?', 'answer' => 'Ja, es gibt Parkplätze.'],
        ]);

        self::assertSame('https://schema.org', $data['@context']);
        self::assertSame('FAQPage', $data['@type']);
        self::assertSame([
            ['@type' => 'Question', 'name' => 'Wie viele Gäste passen in Schloss Seeblick?', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'Bis 120 Gäste.']],
            ['@type' => 'Question', 'name' => 'Gibt es Parkplätze?', 'acceptedAnswer' => ['@type' => 'Answer', 'text' => 'Ja, es gibt Parkplätze.']],
        ], $data['mainEntity']);
    }
}
