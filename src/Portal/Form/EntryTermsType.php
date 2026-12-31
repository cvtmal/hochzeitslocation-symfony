<?php

declare(strict_types=1);

namespace App\Portal\Form;

use App\Cms\Form\TermChoices;
use App\Cms\ReadModel\TermOptionsQuery;
use App\Venues\ValueObject\TermGroup;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Count;

/**
 * The chips of one screen: one field per term group of the option `groups`.
 */
final class EntryTermsType extends AbstractType
{
    /** R-75; a rule of this screen only, the editor takes more. */
    public const int MAX_STYLES = 3;

    public function __construct(
        private readonly TermOptionsQuery $termOptions,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        /** @var list<TermGroup> $groups */
        $groups = $options['groups'];
        $byGroup = $this->termOptions->byGroup();
        foreach ($groups as $group) {
            // Without the block prefix a group of more than 8 options would fold away; here the chips are the question.
            $overrides = ['block_prefix' => null];
            if (TermGroup::Style === $group) {
                $overrides['constraints'] = [new Count(max: self::MAX_STYLES, maxMessage: 'portal.entry.too_many_styles')];
            }
            TermChoices::add($builder, $group, $byGroup[$group->value] ?? [], $overrides);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(['data_class' => EntryTermsData::class, 'translation_domain' => 'portal']);
        $resolver->setRequired('groups');
        $resolver->setAllowedTypes('groups', TermGroup::class.'[]');
    }
}
