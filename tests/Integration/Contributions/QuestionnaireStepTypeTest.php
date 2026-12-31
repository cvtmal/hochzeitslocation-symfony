<?php

declare(strict_types=1);

namespace App\Tests\Integration\Contributions;

use App\Contributions\Form\QuestionnaireStepType;
use App\Contributions\Questionnaire\ExpertReportQuestionnaire;
use App\Tests\Support\Contributions\QuestionnaireFiles;
use App\Tests\Support\Media\TestImages;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Form\FormError;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class QuestionnaireStepTypeTest extends KernelTestCase
{
    private const array ABOUT = ['full_name' => 'Anna Muster', 'email' => 'anna@example.ch', 'profession' => 'dj_music', 'portrait' => 'DJ seit 2010'];

    /** @var list<string> */
    private array $files = [];

    protected function tearDown(): void
    {
        array_map(unlink(...), $this->files);
        parent::tearDown();
    }

    public function test_missing_required_fields_are_named_at_their_fields(): void
    {
        self::assertSame([
            'full_name' => 'Bitte gib deinen Namen an.',
            'email' => 'Bitte gib eine gültige E-Mail-Adresse an.',
            'profession' => 'Bitte wähle deine Tätigkeit.',
            'portrait' => 'Bitte stell dich kurz vor.',
        ], $this->errors($this->submit(1, [])));
        self::assertSame(['location' => 'Bitte nenne die Location.'], $this->errors($this->submit(2, ['location' => ' '])));
        self::assertSame([
            'media_rights' => 'Bitte bestätige die Bild- und Videorechte.',
            'text_exclusivity' => 'Bitte bestätige diesen Punkt.',
        ], $this->errors($this->submit(7, [])));
        self::assertSame([], $this->errors($this->submit(1, self::ABOUT)));
        self::assertSame([], $this->errors($this->submit(7, ['media_rights' => '1', 'text_exclusivity' => '1'])));
    }

    public function test_the_own_words_are_required_only_for_another_profession_in_the_same_request(): void
    {
        self::assertSame(
            ['profession_other' => 'Bitte schreib, was du machst.'],
            $this->errors($this->submit(1, [...self::ABOUT, 'profession' => 'other'], ['profession' => 'dj_music'])),
        );
        self::assertSame([], $this->errors($this->submit(1, self::ABOUT, ['profession' => 'other'])));
    }

    public function test_an_address_the_mailer_would_refuse_is_refused(): void
    {
        self::assertSame(['email' => 'Bitte gib eine gültige E-Mail-Adresse an.'], $this->errors($this->submit(1, [...self::ABOUT, 'email' => 'a..b@x.ch'])));
    }

    public function test_a_nul_or_invalid_utf8_is_refused_and_does_not_throw(): void
    {
        self::assertSame(['full_name', 'email'], array_keys($this->errors($this->submit(1, [...self::ABOUT, 'full_name' => "An\0na", 'email' => "a\xff@x.ch"]))));
        self::assertSame(['links.0'], array_keys($this->errors($this->submit(6, ['links' => ["https://x.ch/\0a"]]))));
    }

    public function test_the_way_back_keeps_half_an_answer_but_not_too_long_a_text(): void
    {
        self::assertSame([], $this->errors($this->submit(2, ['back' => '1', 'why_special' => 'Die Aus'])));
        self::assertSame([], $this->errors($this->submit(6, ['back' => '1', 'links' => ['halb']])));
        self::assertSame(
            ['assignment_count' => 'Bitte höchstens 200 Zeichen eingeben.'],
            $this->errors($this->submit(2, ['back' => '1', 'assignment_count' => str_repeat('a', 201)])),
        );
    }

    public function test_a_link_gets_its_scheme_and_must_be_a_web_address(): void
    {
        $form = $this->submit(6, ['links' => ['www.youtube.com/x', '', 'http://vimeo.com/1']]);
        self::assertSame([], $this->errors($form));
        self::assertSame(['https://www.youtube.com/x', null, 'http://vimeo.com/1'], \array_slice($form->getData()['links'], 0, 3));

        $message = 'Bitte gib eine vollständige Adresse an, zum Beispiel https://www.youtube.com/…';
        self::assertSame(
            ['links.0' => $message, 'links.1' => $message, 'links.9' => $message],
            $this->errors($this->submit(6, ['links' => ['javascript:alert(1)', 'ftp://x.ch/a', 9 => 'halb']])),
        );
    }

    public function test_photos_of_a_camera_and_of_an_iphone_pass_together(): void
    {
        $form = $this->submit(6, ['photos' => [
            $this->upload('a.jpg', TestImages::jpeg()),
            $this->upload('b.png', self::picture('png', 20)),
            $this->upload('c.webp', self::picture('webp', 20)),
            $this->upload('IMG_1.HEIC', QuestionnaireFiles::heic()),
        ]]);

        self::assertSame([], $this->messages($form));
        self::assertCount(4, $form->getData()['photos']);
    }

    #[DataProvider('refusedPhotos')]
    public function test_a_refused_photo_is_named_in_one_sentence(string $name, string $bytes, string $message): void
    {
        self::assertSame(
            ['photos: '.$message],
            $this->messages($this->submit(6, ['photos' => [$this->upload('gut.jpg', TestImages::jpeg()), $this->upload($name, $bytes)]])),
        );
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function refusedPhotos(): iterable
    {
        $type = ' geht nicht. Möglich sind JPEG, PNG, WebP und HEIC.';

        yield 'PDF' => ['Preise.jpg', "%PDF-1.4\n%\xe2\xe3\xcf\xd3\n", '"Preise.jpg"'.$type];
        yield 'AVIF' => ['a.avif', pack('N', 24)."ftypavif\0\0\0\0avifmif1", '"a.avif"'.$type];
        yield 'empty' => ['leer.jpg', '', '"leer.jpg" ist leer.'];
        yield 'one byte above 10 MB' => ['gross.jpg', str_pad(TestImages::jpeg(), 10_000_001, "\0"), '"gross.jpg" ist grösser als 10 MB.'];
        yield 'a name with invalid UTF-8' => ["a\xff\0.pdf", "%PDF-1.4\n", '"a?.pdf"'.$type];
    }

    public function test_a_photo_of_exactly_10_mb_passes(): void
    {
        self::assertSame([], $this->messages($this->submit(6, ['photos' => [$this->upload('a.jpg', str_pad(TestImages::jpeg(), 10_000_000, "\0"))]])));
    }

    public function test_a_file_that_php_refused_gets_one_sentence(): void
    {
        $refused = new UploadedFile('', 'riesig.jpg', 'image/jpeg', \UPLOAD_ERR_INI_SIZE);

        self::assertSame(['photos: Eine Datei ist grösser als 10 MB.'], $this->messages($this->submit(6, ['photos' => [$refused]])));
        self::assertSame(['author_photo: Eine Datei ist grösser als 10 MB.'], $this->messages($this->submit(1, [...self::ABOUT, 'author_photo' => $refused])));
    }

    public function test_the_author_photo_must_be_readable_and_wide_enough(): void
    {
        foreach ([
            '' => $this->upload('ich.jpg', TestImages::jpeg(360, 400)),
            'author_photo: "ich.heic" geht nicht. Möglich sind JPEG, PNG und WebP.' => $this->upload('ich.heic', QuestionnaireFiles::heic()),
            'author_photo: Dein Autorenbild muss mindestens 360 Pixel breit sein.' => $this->upload('klein.jpg', TestImages::jpeg(300, 400)),
        ] as $message => $file) {
            self::assertSame('' === $message ? [] : [$message], $this->messages($this->submit(1, [...self::ABOUT, 'author_photo' => $file])));
        }
    }

    public function test_the_author_photo_has_a_pixel_limit_and_a_png_a_lower_one(): void
    {
        $png = 'author_photo: Ein PNG darf höchstens 25 Megapixel haben. Lade dein Autorenbild kleiner oder als JPEG hoch.';

        self::assertSame([], $this->authorPhotoMessages('ich.png', TestImages::pngHeaderOnly(5000, 5000)));
        self::assertSame([$png], $this->authorPhotoMessages('ich.png', TestImages::pngHeaderOnly(5001, 5000)));
        self::assertSame([], $this->authorPhotoMessages('ich.jpg', TestImages::jpegHeader(8000, 5000)));
        self::assertSame(['author_photo: Dein Autorenbild darf höchstens 40 Megapixel haben.'], $this->authorPhotoMessages('ich.jpg', TestImages::jpegHeader(8001, 5000)));
    }

    public function test_upload_and_remove_ask_for_no_required_field(): void
    {
        foreach (['upload', 'remove'] as $button) {
            self::assertSame([], $this->messages($this->submit(1, [$button => '1'])));
        }
        self::assertFalse($this->submit(2, [])->has('upload'));
    }

    /**
     * @return list<string>
     */
    private function authorPhotoMessages(string $name, string $bytes): array
    {
        return $this->messages($this->submit(1, [...self::ABOUT, 'author_photo' => $this->upload($name, $bytes)]));
    }

    private function upload(string $name, string $bytes): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'questionnaire-form-');
        self::assertIsString($path);
        file_put_contents($path, $bytes);
        $this->files[] = $path;

        return new UploadedFile($path, $name, test: true);
    }

    /**
     * @param 'png'|'webp' $format
     */
    private static function picture(string $format, int $side): string
    {
        $image = imagecreatetruecolor(max(1, $side), max(1, $side));
        ob_start();
        'png' === $format ? imagepng($image) : imagewebp($image);

        return (string) ob_get_clean();
    }

    /**
     * @param FormInterface<mixed> $form
     *
     * @return list<string> every message, `<field>: <message>`
     */
    private function messages(FormInterface $form): array
    {
        $messages = [];
        foreach ($form->getErrors(true) as $error) {
            self::assertInstanceOf(FormError::class, $error);
            $messages[] = $error->getOrigin()?->getName().': '.$error->getMessage();
        }

        return $messages;
    }

    /**
     * @param array<string, mixed> $fields
     * @param array<string, mixed> $answers
     *
     * @return FormInterface<mixed>
     */
    private function submit(int $step, array $fields, array $answers = ['profession' => 'dj_music']): FormInterface
    {
        $factory = self::getContainer()->get(FormFactoryInterface::class);
        self::assertInstanceOf(FormFactoryInterface::class, $factory);

        return $factory->create(QuestionnaireStepType::class, null, [
            'step' => new ExpertReportQuestionnaire()->steps($answers)[$step - 1],
            'answers' => $answers,
            'with_back' => $step > 1,
            'csrf_protection' => false,
        ])->submit($fields);
    }

    /**
     * @param FormInterface<mixed> $form
     *
     * @return array<string, string> the first message by field, `links.0` for a link, '' for the form
     */
    private function errors(FormInterface $form): array
    {
        $errors = [];
        foreach ($form->getErrors(true) as $error) {
            self::assertInstanceOf(FormError::class, $error);
            $path = [];
            for ($origin = $error->getOrigin(); null !== $origin && !$origin->isRoot(); $origin = $origin->getParent()) {
                array_unshift($path, $origin->getName());
            }
            $errors[implode('.', $path)] ??= $error->getMessage();
        }

        return $errors;
    }
}
