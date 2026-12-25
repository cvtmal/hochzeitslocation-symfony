<?php

declare(strict_types=1);

namespace App\Tests\Integration\Crm;

use App\Crm\ListingPhotoJudge;
use App\Crm\ValueObject\ListingPhotoSubject;
use App\Tests\Support\Crm\ListingPhotoResponses;
use App\Tests\Support\Http\WixImageResponses;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * The picture check through the Anthropic SDK over the test transport: what it sends, and that only an
 * answer inside the schema is a judgement. No request leaves the container.
 */
final class ListingPhotoJudgeTest extends KernelTestCase
{
    private WixImageResponses $transport;
    private ListingPhotoJudge $judge;

    protected function setUp(): void
    {
        self::bootKernel();
        $transport = self::getContainer()->get(WixImageResponses::class);
        $judge = self::getContainer()->get(ListingPhotoJudge::class);
        \assert($transport instanceof WixImageResponses && $judge instanceof ListingPhotoJudge);
        $this->transport = $transport;
        $this->judge = $judge;
    }

    public function test_it_sends_the_picture_the_venue_and_the_schema_and_reads_the_answer(): void
    {
        $response = ListingPhotoResponses::judgement('hall', true, 4);
        $this->transport->url(ListingPhotoResponses::JUDGE_URL, $response);
        $jpeg = ListingPhotoResponses::jpeg(300, 200);

        $judgement = $this->judge->judge($jpeg, 'Schloss Erfunden', 'Schloss & Burg');

        self::assertNotNull($judgement);
        self::assertSame([ListingPhotoSubject::Hall, true, 4, 'Erfundene Begründung.'], [$judgement->subject, $judgement->suitable, $judgement->quality, $judgement->reason]);

        $options = $response->getRequestOptions();
        self::assertSame(['Authorization: Bearer test-model-key'], $options['normalized_headers']['authorization']);
        $body = json_decode((string) $options['body'], true, 512, \JSON_THROW_ON_ERROR);
        self::assertIsArray($body);
        self::assertSame(ListingPhotoJudge::MODEL, $body['model']);
        self::assertSame('default', $body['fallbacks']);
        self::assertSame(['type' => 'base64', 'media_type' => 'image/jpeg', 'data' => base64_encode($jpeg)], $body['messages'][0]['content'][0]['source']);
        self::assertSame("Venue: Schloss Erfunden\nKind: Schloss & Burg", $body['messages'][0]['content'][1]['text']);
        self::assertSame('json_schema', $body['output_config']['format']['type']);
        self::assertSame(['subject', 'suitable', 'quality', 'reason'], $body['output_config']['format']['schema']['required']);
        self::assertContains('food_drink', $body['output_config']['format']['schema']['properties']['subject']['enum']);
        self::assertStringContainsString('rather show no photo than a wrong one', $body['system']);
    }

    public function test_a_refusal_a_cut_off_a_malformed_or_a_failed_answer_is_no_judgement(): void
    {
        $answers = [
            'a refusal' => ListingPhotoResponses::judgement('hall', true, 4, 'refusal'),
            'cut off' => ListingPhotoResponses::judgement('hall', true, 4, 'max_tokens'),
            'schema not met' => ListingPhotoResponses::message('', 'schema_enforcement_failed'),
            'not JSON' => ListingPhotoResponses::message('The picture shows a hall.'),
            'outside the schema' => ListingPhotoResponses::message('{"subject":"castle","suitable":true,"quality":4,"reason":"x"}'),
            'a bad request' => new MockResponse('{"type":"error","error":{"type":"invalid_request_error","message":"x"}}', ['http_code' => 400]),
        ];

        foreach ($answers as $case => $answer) {
            $this->transport->url(ListingPhotoResponses::JUDGE_URL, $answer);

            self::assertNull($this->judge->judge(ListingPhotoResponses::jpeg(300, 200), 'Schloss Erfunden', 'Schloss & Burg'), $case);
        }
    }

    public function test_a_refused_key_stops_the_run(): void
    {
        $this->transport->url(ListingPhotoResponses::JUDGE_URL, new MockResponse('{"type":"error","error":{"type":"authentication_error","message":"invalid x-api-key"}}', ['http_code' => 401]));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('refused the key');

        $this->judge->judge(ListingPhotoResponses::jpeg(300, 200), 'Schloss Erfunden', 'Schloss & Burg');
    }
}
