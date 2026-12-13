<?php

declare(strict_types=1);

namespace App\Tests\Unit\Cms\Form;

use App\Cms\Exception\ContentTooLong;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * The form, the handler and `char-counter.js` count a text alike (#26, Rs Q4): code points of the trimmed
 * text, an emoji as one. One set of texts proves it on both sides: `admin-ui/tests/fixtures/length-count.json`
 * goes through the real rules here (the `Length` constraint `TextBlockLocaleType` puts on a body, and
 * `ContentTooLong::check()`) and through the real script in `vanilla-scripts.test.js`, so a text the counter
 * shows as "60 / 60" saves and one more character does not.
 */
final class LengthCountTest extends TestCase
{
    private const string VECTORS = __DIR__.'/../../../../admin-ui/tests/fixtures/length-count.json';

    public function test_sixty_code_points_with_a_crlf_and_an_emoji_fit_a_limit_of_sixty(): void
    {
        ['limit' => $limit, 'fits' => $text] = self::vectors();

        self::assertCount(0, self::validator()->validate($text, self::constraint($limit)));
        ContentTooLong::check($text, 'body', 'de', $limit);
    }

    public function test_sixty_one_code_points_are_refused_by_the_form_and_the_handler(): void
    {
        ['limit' => $limit, 'over' => $text] = self::vectors();

        $violations = self::validator()->validate($text, self::constraint($limit));
        self::assertCount(1, $violations);
        self::assertSame('cms.block.too_long', $violations->get(0)->getMessageTemplate());

        $this->expectException(ContentTooLong::class);
        ContentTooLong::check($text, 'body', 'de', $limit);
    }

    /**
     * @return array{limit: positive-int, fits: string, over: string}
     */
    private static function vectors(): array
    {
        /** @var array{limit: positive-int, fits: string, over: string} $vectors */
        $vectors = json_decode((string) file_get_contents(self::VECTORS), true, flags: \JSON_THROW_ON_ERROR);

        return $vectors;
    }

    /**
     * The constraint as `TextBlockLocaleType` builds it.
     *
     * @param positive-int $limit
     */
    private static function constraint(int $limit): Length
    {
        return new Length(max: $limit, maxMessage: 'cms.block.too_long', normalizer: 'trim');
    }

    private static function validator(): ValidatorInterface
    {
        return Validation::createValidatorBuilder()->getValidator();
    }
}
