<?php

declare(strict_types=1);

namespace App\Geo\Entity;

use App\Geo\ValueObject\TransportKind;
use App\Shared\Uid\EntityId;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * A station, motorway exit or airport (#85). The table is written by
 * ImportTransportPointsHandler and read by TransportPointLocator, both through DBAL; this
 * mapping exists so that doctrine:schema:validate knows the table and does not want to drop it.
 *
 * The expression index idx_transport_points_earth (GiST on ll_to_earth(lat, lng)) exists in
 * the database only: DBAL cannot introspect expression indexes, so it is deliberately not
 * mapped here (as idx_towns_earth on Town).
 */
#[ORM\Entity]
#[ORM\Table(name: 'transport_points')]
#[ORM\UniqueConstraint(name: 'uk_transport_points_kind_ref', columns: ['kind', 'ref'])]
class TransportPoint
{
    #[ORM\Id]
    #[ORM\Column(type: Types::GUID)]
    private ?string $id = null;

    #[ORM\Column(type: Types::STRING, length: 20, enumType: TransportKind::class)]
    private TransportKind $kind;

    #[ORM\Column(type: Types::STRING, length: 80)]
    private string $ref;

    #[ORM\Column(type: Types::STRING, length: 150)]
    private string $name;

    #[ORM\Column(type: Types::FLOAT)]
    private float $lat;

    #[ORM\Column(type: Types::FLOAT)]
    private float $lng;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: Types::DATETIMETZ_IMMUTABLE, options: ['default' => 'CURRENT_TIMESTAMP'])]
    private \DateTimeImmutable $updatedAt;

    public function __construct(TransportKind $kind, string $ref, string $name, float $lat, float $lng)
    {
        $this->id = EntityId::generate();
        $this->kind = $kind;
        $this->ref = $ref;
        $this->name = $name;
        $this->lat = $lat;
        $this->lng = $lng;
        $this->createdAt = new \DateTimeImmutable();
        $this->updatedAt = new \DateTimeImmutable();
    }

    public function id(): string
    {
        \assert(null !== $this->id);

        return $this->id;
    }

    public function kind(): TransportKind
    {
        return $this->kind;
    }

    public function ref(): string
    {
        return $this->ref;
    }

    public function name(): string
    {
        return $this->name;
    }

    public function lat(): float
    {
        return $this->lat;
    }

    public function lng(): float
    {
        return $this->lng;
    }

    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
