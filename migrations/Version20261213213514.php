<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Transport reference data (#85): train stations (BAV), motorway exits (ASTRA) and airports
 * (BAZL), filled by app:geo:import-transport-points from data/geo/transport_points.csv.
 *
 * The coordinate box is wider than the Swiss one on towns and venues because EuroAirport
 * Basel-Mulhouse (LFSB) lies in France. idx_transport_points_earth lets earth_box() prefilter
 * the nearest-point lookup, as idx_towns_earth does for towns. No entity maps the table: it is
 * written and read through DBAL only.
 */
final class Version20261213213514 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Transport reference data: transport_points (stations, motorway exits, airports)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE transport_points (
                id UUID NOT NULL,
                kind VARCHAR(20) NOT NULL,
                ref VARCHAR(80) NOT NULL,
                name VARCHAR(150) NOT NULL,
                lat DOUBLE PRECISION NOT NULL,
                lng DOUBLE PRECISION NOT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                updated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                CONSTRAINT pk_transport_points PRIMARY KEY (id),
                CONSTRAINT uk_transport_points_kind_ref UNIQUE (kind, ref),
                CONSTRAINT chk_transport_points_kind CHECK (kind IN ('station', 'motorway_exit', 'airport')),
                CONSTRAINT chk_transport_points_lat CHECK (lat BETWEEN 45.0 AND 48.5),
                CONSTRAINT chk_transport_points_lng CHECK (lng BETWEEN 5.0 AND 11.0)
            )
            SQL);
        $this->addSql('CREATE INDEX idx_transport_points_earth ON transport_points USING gist (ll_to_earth(lat, lng))');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE transport_points');
    }
}
