<?php

declare(strict_types=1);

namespace App\Tests\Application\Crm;

use App\Admin\ValueObject\AdminRole;
use App\Crm\Entity\Deal;
use App\Factory\AdminUserFactory;
use App\Factory\CompanyFactory;
use App\Factory\DealFactory;
use App\Factory\VenueFactory;
use App\Shared\Uid\EntityId;
use App\Tests\Support\Admin\AdminSession;
use App\Venues\ValueObject\Package;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Zenstruck\Foundry\Test\Factories;

/**
 * The board's dialog «Gewonnen» (R-122), always as a Mitarbeiter: package, price and the move in one request.
 */
final class DealWinApiTest extends WebTestCase
{
    use AdminSession;
    use ClockSensitiveTrait;
    use Factories;

    private const array SALE = ['package' => 'premium', 'amount' => "2'400", 'expected' => 'offer'];

    public function test_an_editor_wins_a_deal_once(): void
    {
        self::mockTime('2026-12-01 09:30:00 UTC');
        $this->logInAs(AdminRole::Editor);
        $admin = AdminUserFactory::createOne(['role' => AdminRole::Admin]);
        $venue = VenueFactory::new()->withoutLocation(null)->package(Package::Free)->create();
        $deal = DealFactory::new()->inStage('offer')->create(['company' => CompanyFactory::new()->withVenue($venue)->create(), 'owner' => $admin, 'venue' => $venue, 'package' => Package::Standard, 'amountRappen' => 90000]);
        $sold = ['stage' => 'won', 'closedOn' => '2026-12-01', 'package' => ['code' => 'premium', 'label' => 'Premium'], 'amountRappen' => 240000];

        $this->win($deal->id(), self::SALE);

        self::assertResponseIsSuccessful();
        self::assertSame($sold, $this->answer());
        $tasks = [['kind' => 'invoice', 'due_on' => '2026-12-01', 'assignee_id' => $admin->id(), 'done_at' => null]];
        self::assertSame($tasks, $this->tasks($deal));
        self::assertSame('free', $this->connection->fetchOne('SELECT package FROM venues WHERE id = ?', [$venue->id()]));

        // The second card still says `offer` and another price: the answer is what the deal was sold for.
        $this->win($deal->id(), ['package' => 'standard', 'amount' => '5'] + self::SALE);

        self::assertResponseIsSuccessful();
        self::assertSame($sold, $this->answer());
        self::assertSame($tasks, $this->tasks($deal));
        self::assertSame(1, $this->auditRows($deal->id()));
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function refusedInput(): iterable
    {
        yield 'no package' => ['package', ['package' => null]];
        yield 'Gratis is no sale' => ['package', ['package' => 'free']];
        yield 'no amount' => ['amount', ['amount' => null]];
        yield 'an empty amount' => ['amount', ['amount' => ' ']];
        yield 'no number' => ['amount', ['amount' => 'abc']];
        yield 'a number and no text' => ['amount', ['amount' => 5]];
        yield 'an unknown stage' => ['expected', ['expected' => 'paused']];
    }

    /**
     * @param array<string, mixed> $change
     */
    #[DataProvider('refusedInput')]
    public function test_wrong_input_is_a_422_at_its_field(string $field, array $change): void
    {
        $this->logInAs(AdminRole::Editor);
        $deal = DealFactory::new()->inStage('offer')->create();

        $this->win($deal->id(), $change + self::SALE);

        self::assertResponseStatusCodeSame(422);
        self::assertSame([$field], array_keys($this->errors()));
        $this->assertNotWon($deal);
    }

    public function test_another_stage_than_the_expected_one_is_a_409(): void
    {
        $this->logInAs(AdminRole::Editor);
        $deal = DealFactory::new()->inStage('offer')->create();

        $this->win($deal->id(), ['expected' => 'new'] + self::SALE);

        self::assertResponseStatusCodeSame(409);
        $this->assertNotWon($deal);
    }

    public function test_an_unknown_deal_is_a_json_404(): void
    {
        $this->logInAs(AdminRole::Editor);

        $this->win(EntityId::generate(), self::SALE);

        self::assertResponseStatusCodeSame(404);
        self::assertResponseHeaderSame('Content-Type', 'application/json');
    }

    public function test_a_missing_token_is_refused(): void
    {
        $this->logInAs(AdminRole::Editor);
        $deal = DealFactory::new()->inStage('offer')->create();

        $this->client->request('POST', $this->url($deal->id()), server: ['CONTENT_TYPE' => 'application/json'], content: (string) json_encode(self::SALE, \JSON_THROW_ON_ERROR));

        self::assertResponseStatusCodeSame(403);
        $this->assertNotWon($deal);
    }

    private function assertNotWon(Deal $deal): void
    {
        self::assertSame('offer', $this->connection->fetchOne('SELECT stage_code FROM crm_deals WHERE id = ?', [$deal->id()]));
        self::assertSame([], $this->tasks($deal));
        self::assertSame(0, $this->auditRows($deal->id()));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function tasks(Deal $deal): array
    {
        return $this->connection->fetchAllAssociative('SELECT kind, due_on, assignee_id, done_at FROM crm_tasks WHERE deal_id = ?', [$deal->id()]);
    }

    private function url(string $id): string
    {
        return '/admin/api/crm/deals/'.$id.'/win';
    }

    private function token(): string
    {
        return (string) $this->client->request('GET', '/admin')->filter('meta[name="csrf-token"]')->attr('content');
    }

    /**
     * @param array<string, mixed> $body
     */
    private function win(string $id, array $body): void
    {
        $token = $this->token();
        $this->client->request('POST', $this->url($id), server: ['CONTENT_TYPE' => 'application/json', 'HTTP_X_CSRF_TOKEN' => $token], content: (string) json_encode($body, \JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    private function answer(): array
    {
        /** @var array<string, mixed> $answer */
        $answer = json_decode((string) $this->client->getResponse()->getContent(), true, flags: \JSON_THROW_ON_ERROR);

        return $answer;
    }

    /**
     * @return array<string, list<string>>
     */
    private function errors(): array
    {
        $errors = $this->answer()['errors'] ?? null;
        self::assertIsArray($errors);

        /* @var array<string, list<string>> $errors */
        return $errors;
    }

    private function auditRows(string $dealId): int
    {
        return (int) $this->connection->fetchOne('SELECT count(*) FROM admin_audit_log WHERE subject_type = ? AND subject_id = ?', ['deal', $dealId]);
    }
}
