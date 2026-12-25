<?php

declare(strict_types=1);

namespace App\Crm;

use Anthropic\Beta\Messages\BetaTextBlock;
use Anthropic\Client;
use Anthropic\Core\Exceptions\AnthropicException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use App\Crm\ValueObject\ListingPhotoJudgement;
use App\Crm\ValueObject\ListingPhotoSubject;
use Symfony\Component\HttpClient\Psr18Client;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The picture check of `app:crm:download-listing-photos` (owner decision O-6): a vision model looks at
 * one candidate photo, cropped as the site would show it, and says what it shows, whether it may stand
 * for the venue and how good it is. The listing's photo must show the location; food, people, signs and
 * details never pass, and rather no photo than a wrong one.
 *
 * The answer comes in a fixed schema (structured outputs). Anything else is no judgement: a failed call,
 * a refusal, a cut-off or malformed answer all give null, and the caller then leaves the venue without a
 * photo. Only a rejected key stops the run. The key comes from the shell (ANTHROPIC_API_KEY), never from
 * a file, and never reaches a log.
 */
final class ListingPhotoJudge
{
    public const string MODEL = 'claude-opus-5-6';

    /** Opt-in server-side fallback: a request the model declines is retried on its default substitute. */
    private const string FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    /** Room for the model's thinking and the small answer. */
    private const int MAX_TOKENS = 8000;

    /** The answer comes in one piece after the model has thought, so the idle limit is generous. */
    private const float IDLE_TIMEOUT_SECONDS = 120.0;
    private const float MAX_DURATION_SECONDS = 240.0;

    private const string SYSTEM = <<<'PROMPT'
        You choose the one photo that represents a Swiss wedding venue on a listing site. You see one candidate photo, already cropped to the 3:2 frame the site shows, and the venue's name and kind. Couples must recognise the place from this photo.

        Name the subject:
        - exterior: the venue's building or its entrance seen from outside, the building clearly the subject.
        - hall: a hall, dining room or event room as a whole, ideally set for a celebration. The room is the subject, not a single table.
        - ship: the ship itself, only when the venue is a ship.
        - grounds: garden, terrace, courtyard or the view, with the venue or its own outdoor area clearly in the picture.
        - food_drink: food, drinks, a buffet, a menu card, a laid plate or glass in close-up.
        - people: people are the subject (portraits, staff, guests, a couple, a crowd), or faces are prominent.
        - detail: decoration, flowers, a single table, furniture, a corner; the room or building as a whole is not visible.
        - private_room: a bedroom, hotel room, bathroom, spa or wellness area.
        - sign_or_document: a logo, sign, flyer, poster, screenshot, map, floor plan, price list, or a picture dominated by text.
        - other: anything else, such as a car park, a street, a landscape without the venue, an animal, a vehicle.

        suitable is true only when all of this holds:
        - the subject is exterior, hall, ship or grounds;
        - the picture plausibly shows this venue: a picture that plainly shows another kind of place than the venue's kind (a ship for a mountain restaurant, a hotel bedroom for a barn) is not suitable;
        - the 3:2 crop works: the building or room is not cut off badly;
        - it is sharp, reasonably lit and level; not blurred, not very dark, not badly overexposed;
        - it has no watermark, no added text or logo, no frame, and is not a collage;
        - no person is recognisable in the foreground; small figures in the distance are fine;
        - it is a photograph, not a rendering, drawing or screenshot.
        When in doubt, suitable is false: the site would rather show no photo than a wrong one.

        quality, from 1 to 5, rates the photo as the venue's cover picture: 5 a professional, inviting picture of the whole building or hall; 4 a good, clear picture; 3 acceptable; 2 weak (dull, cluttered, awkward angle, construction site, empty or untidy room); 1 unusable.

        reason is one short sentence in English that says what the picture shows and why it is or is not suitable.
        PROMPT;

    private ?Client $anthropic = null;

    public function __construct(
        private readonly HttpClientInterface $client,
        #[\SensitiveParameter]
        private readonly string $apiKey,
    ) {
    }

    public function hasKey(): bool
    {
        return '' !== $this->apiKey;
    }

    /**
     * @param string $jpeg the candidate as JPEG bytes (`ListingPhotoLook::preview()`)
     *
     * @return ListingPhotoJudgement|null null when there is no usable answer
     *
     * @throws \RuntimeException when the key is refused: no later call can succeed
     */
    public function judge(string $jpeg, string $venueName, string $venueKind): ?ListingPhotoJudgement
    {
        try {
            $message = $this->anthropic()->beta->messages->create(
                maxTokens: self::MAX_TOKENS,
                messages: [[
                    'role' => 'user',
                    'content' => [
                        ['type' => 'image', 'source' => ['type' => 'base64', 'mediaType' => 'image/jpeg', 'data' => base64_encode($jpeg)]],
                        ['type' => 'text', 'text' => \sprintf("Venue: %s\nKind: %s", $venueName, $venueKind)],
                    ],
                ]],
                model: self::MODEL,
                system: self::SYSTEM,
                outputConfig: [
                    'effort' => 'medium',
                    'format' => ['type' => 'json_schema', 'schema' => self::schema()],
                ],
                fallbacks: 'default',
                betas: [self::FALLBACK_BETA],
            );
        } catch (AuthenticationException|PermissionDeniedException) {
            throw new \RuntimeException('The vision model refused the key in ANTHROPIC_API_KEY.');
        } catch (AnthropicException) {
            // A timeout, an overload, a bad request or an answer the SDK cannot read: no judgement, so no
            // photo; the next run asks again.
            return null;
        }

        // A refusal, a cut-off answer or one the schema could not hold is discarded whole.
        if ('end_turn' !== $message->stopReason) {
            return null;
        }
        foreach (array_reverse($message->content) as $block) {
            if ($block instanceof BetaTextBlock) {
                try {
                    return ListingPhotoJudgement::fromArray(json_decode($block->text, true, 16, \JSON_THROW_ON_ERROR));
                } catch (\JsonException) {
                    return null;
                }
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private static function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'subject' => ['type' => 'string', 'enum' => array_map(static fn (ListingPhotoSubject $subject): string => $subject->value, ListingPhotoSubject::cases())],
                'suitable' => ['type' => 'boolean'],
                'quality' => ['type' => 'integer', 'enum' => [1, 2, 3, 4, 5]],
                'reason' => ['type' => 'string'],
            ],
            'required' => ['subject', 'suitable', 'quality', 'reason'],
            'additionalProperties' => false,
        ];
    }

    private function anthropic(): Client
    {
        // Over Symfony's client, so the test environment's transport answers and no test reaches the API.
        return $this->anthropic ??= new Client(apiKey: $this->apiKey, requestOptions: [
            'transporter' => new Psr18Client($this->client->withOptions(['timeout' => self::IDLE_TIMEOUT_SECONDS, 'max_duration' => self::MAX_DURATION_SECONDS])),
        ]);
    }
}
