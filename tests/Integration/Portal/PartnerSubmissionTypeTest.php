<?php

declare(strict_types=1);

namespace App\Tests\Integration\Portal;

use App\Portal\Form\PartnerSubmissionData;
use App\Portal\Form\PartnerSubmissionType;
use App\Portal\ValueObject\PartnerCategory;
use App\Tests\Support\Media\TestImages;
use App\Venues\ValueObject\VenueKind;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * The partner form of /backlink (#84): the logo rules, the website's normalisation and the mapping of the
 * category and region choices to SubmitPartner's fields.
 */
final class PartnerSubmissionTypeTest extends KernelTestCase
{
    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }
        parent::tearDown();
    }

    public function test_a_valid_submission_maps_a_service_and_a_hub(): void
    {
        $form = $this->submit(['category' => 'service:fotograf', 'region' => 'zuerich']);

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        $data = $form->getData();
        self::assertInstanceOf(PartnerSubmissionData::class, $data);

        $connection = self::getContainer()->get(Connection::class);
        self::assertInstanceOf(Connection::class, $connection);
        $hub = $connection->fetchOne("SELECT id FROM regions WHERE slug = 'zuerich'");
        self::assertIsString($hub);
        $command = $data->toCommand();
        self::assertSame(PartnerCategory::Fotograf, $command->category);
        self::assertNull($command->venueKind);
        self::assertSame($hub, $command->regionId);
        self::assertSame('Studio Licht', $command->name);
        self::assertSame('https://studio-licht.ch', $command->website);
        self::assertSame('info@studio-licht.ch', $command->email);
        self::assertSame('image/png', $command->logoMime);
    }

    public function test_a_location_maps_its_kind_and_the_whole_country_no_region(): void
    {
        $form = $this->submit(['category' => 'location:castle', 'region' => 'schweiz']);

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        $data = $form->getData();
        self::assertInstanceOf(PartnerSubmissionData::class, $data);
        $command = $data->toCommand();
        self::assertSame(PartnerCategory::Location, $command->category);
        self::assertSame(VenueKind::Castle, $command->venueKind);
        self::assertNull($command->regionId);
    }

    public function test_an_svg_logo_is_refused(): void
    {
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="800" height="200"><rect width="800" height="200"/></svg>';

        $form = $this->submit([], $this->upload($svg, 'logo.svg', 'image/svg+xml'));

        self::assertSame(['partner_submission.logo.type'], $this->errors($form, 'logo'));
    }

    public function test_a_logo_narrower_than_360_pixels_is_refused(): void
    {
        $form = $this->submit([], $this->upload(TestImages::transparentPng(300, 100), 'logo.png', 'image/png'));

        self::assertSame(['partner_submission.logo.too_narrow'], $this->errors($form, 'logo'));
    }

    public function test_a_bad_website_is_refused(): void
    {
        foreach (['nicht eine adresse', 'ftp://example.ch', 'https://localhost'] as $site) {
            $form = $this->submit(['site' => $site]);

            self::assertSame(['partner_submission.site.invalid'], $this->errors($form, 'site'), $site);
        }
    }

    public function test_a_website_without_a_scheme_gets_https(): void
    {
        $form = $this->submit(['site' => '  example.ch ']);

        self::assertTrue($form->isValid(), (string) $form->getErrors(true));
        $data = $form->getData();
        self::assertInstanceOf(PartnerSubmissionData::class, $data);
        self::assertSame('https://example.ch', $data->site);
        self::assertSame('http://example.ch/seite', PartnerSubmissionType::normaliseSite('http://example.ch/seite'));
    }

    public function test_the_category_select_groups_locations_and_services_and_the_region_lists_hubs_by_slug(): void
    {
        $view = $this->form()->createView();

        $groups = $view['category']->vars['choices'];
        self::assertSame(['backlink.form.category.group_location', 'backlink.form.category.group_service'], array_keys($groups));
        self::assertCount(\count(VenueKind::cases()), $groups['backlink.form.category.group_location']->choices);
        self::assertCount(\count(PartnerCategory::services()), $groups['backlink.form.category.group_service']->choices);

        $regions = array_map(static fn ($choice): string => $choice->value, $view['region']->vars['choices']);
        self::assertSame('schweiz', reset($regions));
        self::assertContains('zuerich', $regions);
        self::assertSame('Ganze Schweiz', $view['region']->vars['choices'][0]->label);
    }

    public function test_an_unknown_choice_is_refused(): void
    {
        $form = $this->submit(['category' => 'service:location', 'region' => 'atlantis']);

        self::assertFalse($form->isValid());
        self::assertFalse($form->get('category')->isValid());
        self::assertFalse($form->get('region')->isValid());
    }

    /**
     * @param array<string, string> $fields
     */
    private function submit(array $fields, ?UploadedFile $logo = null): FormInterface
    {
        $form = $this->form();
        $form->submit([
            'logo' => $logo ?? $this->upload(TestImages::transparentPng(800, 400), 'logo.png', 'image/png'),
            'name' => 'Studio Licht',
            'site' => 'studio-licht.ch',
            'email' => 'info@studio-licht.ch',
            'category' => 'service:fotograf',
            'region' => 'zuerich',
            'website' => '',
            ...$fields,
        ]);

        return $form;
    }

    private function form(): FormInterface
    {
        $forms = self::getContainer()->get(FormFactoryInterface::class);
        self::assertInstanceOf(FormFactoryInterface::class, $forms);

        return $forms->create(PartnerSubmissionType::class, new PartnerSubmissionData(), ['csrf_protection' => false]);
    }

    private function upload(string $bytes, string $name, string $clientMime): UploadedFile
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'partner-form-');
        file_put_contents($path, $bytes);
        $this->files[] = $path;

        return new UploadedFile($path, $name, $clientMime, null, true);
    }

    /**
     * @return list<string> the message templates of the field's errors
     */
    private function errors(FormInterface $form, string $field): array
    {
        $templates = [];
        foreach ($form->get($field)->getErrors() as $error) {
            self::assertInstanceOf(FormError::class, $error);
            $templates[] = $error->getMessageTemplate();
        }

        return $templates;
    }
}
