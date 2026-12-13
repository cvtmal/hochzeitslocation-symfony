<?php

declare(strict_types=1);

namespace App\Cms\Form;

use App\Cms\ReadModel\VenueEdit;
use Symfony\Component\Form\Extension\Core\Type\FormType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * The Hochzeitspakete card (#70): named children `rows[0…k-1]`, not a `CollectionType` (research D7), so the
 * card works without JS and a row is added by saving. The view carries the venue's `package` for the notice and
 * the "im Profil verborgen" marks.
 */
final class VenueWeddingPackagesType extends VenueCardType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        parent::buildForm($builder, $options);

        $venue = $options['venue'];
        \assert($venue instanceof VenueEdit);

        $rows = $builder->create('rows', FormType::class, ['label' => false]);
        for ($index = 0, $count = VenueWeddingPackagesData::rowCount($venue); $index < $count; ++$index) {
            $rows->add((string) $index, VenueWeddingPackageRowType::class, ['label' => false]);
        }
        $builder->add($rows);
    }

    public function buildView(FormView $view, FormInterface $form, array $options): void
    {
        $venue = $options['venue'];
        \assert($venue instanceof VenueEdit);

        $view->vars['package'] = $venue->header->package;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        parent::configureOptions($resolver);
        $resolver->setDefault('data_class', VenueWeddingPackagesData::class);
    }
}
