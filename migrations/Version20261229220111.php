<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * The Erfahrungsberichte of «Profi-Empfehlungen» (issue #22): a professional presents exactly one venue. `video_url`
 * has the form of `venues.video_url`; `cover` is GeneratedImage::toArray() plus `basename`, as `authors.photo`. A
 * deleted venue takes its reports along, an author with reports cannot be deleted. Additive: the old code runs on
 * the new schema.
 */
final class Version20261229220111 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Erfahrungsberichte of professionals about a venue (issue #22)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE expert_reports (
                id UUID NOT NULL,
                slug VARCHAR(64) NOT NULL,
                title VARCHAR(120) DEFAULT NULL,
                meta_description VARCHAR(320) DEFAULT NULL,
                h1 VARCHAR(120) NOT NULL,
                intro TEXT DEFAULT NULL,
                body TEXT DEFAULT '' NOT NULL,
                quote VARCHAR(300) DEFAULT NULL,
                video_url VARCHAR(255) DEFAULT NULL,
                cover JSONB DEFAULT NULL,
                cover_extension VARCHAR(4) DEFAULT NULL,
                venue_id UUID NOT NULL,
                author_id UUID NOT NULL,
                published_on DATE DEFAULT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                updated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                CONSTRAINT pk_expert_reports PRIMARY KEY (id),
                CONSTRAINT uk_expert_reports_slug UNIQUE (slug),
                CONSTRAINT chk_expert_reports_slug CHECK (slug ~ '^[a-z0-9]+(-[a-z0-9]+)*$'),
                CONSTRAINT chk_expert_reports_video_url CHECK (video_url ~ '^https://(www\.youtube\.com/watch\?v=[A-Za-z0-9_-]{11}|vimeo\.com/[0-9]+)$'),
                CONSTRAINT chk_expert_reports_cover_extension CHECK (cover_extension IS NULL OR cover_extension IN ('jpg', 'png', 'webp')),
                CONSTRAINT chk_expert_reports_cover CHECK ((cover IS NULL) = (cover_extension IS NULL)),
                CONSTRAINT fk_expert_reports_venue_id FOREIGN KEY (venue_id) REFERENCES venues (id) ON DELETE CASCADE,
                CONSTRAINT fk_expert_reports_author_id FOREIGN KEY (author_id) REFERENCES authors (id) ON DELETE RESTRICT
            )
            SQL);
        $this->addSql('CREATE INDEX idx_expert_reports_venue_id ON expert_reports (venue_id)');
        $this->addSql('CREATE INDEX idx_expert_reports_author_id ON expert_reports (author_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE expert_reports');
    }
}
