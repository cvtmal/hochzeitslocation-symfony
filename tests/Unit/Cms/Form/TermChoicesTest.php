<?php

declare(strict_types=1);

namespace App\Tests\Unit\Cms\Form;

use App\Cms\Form\TermChoices;
use App\Cms\ReadModel\TermOption;
use App\Venues\ValueObject\TermGroup;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\Forms;

final class TermChoicesTest extends TestCase
{
    public function test_a_group_with_more_than_eight_options_is_collapsible(): void
    {
        $builder = Forms::createFormFactory()->createBuilder(FormType::class, new class {
            /** @var array<string, list<string>> */
            public array $terms = [];
        });

        TermChoices::add($builder, TermGroup::Style, self::options(TermChoices::COLLAPSE_ABOVE + 1));
        TermChoices::add($builder, TermGroup::Setting, self::options(TermChoices::COLLAPSE_ABOVE));

        self::assertSame('collapsible_choice', $builder->get('style')->getOption('block_prefix'));
        self::assertNull($builder->get('setting')->getOption('block_prefix'));
        $view = $builder->getForm()->createView();
        self::assertContains('collapsible_choice', $view['style']->vars['block_prefixes']);
        self::assertNotContains('collapsible_choice', $view['setting']->vars['block_prefixes']);
    }

    /**
     * @return list<TermOption>
     */
    private static function options(int $count): array
    {
        return array_map(static fn (int $i): TermOption => new TermOption('code_'.$i), range(1, $count));
    }
}
