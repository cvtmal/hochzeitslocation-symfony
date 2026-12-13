<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Guides (#80): `authors` and `guides`, the editorial «Ratgeber». A guide belongs to one
 * author (fk_guides_author_id, RESTRICT: an author with guides cannot be deleted). A guide's
 * optional venue list is a stored search of `/locations` (`criteria`, `{}` for none); the
 * FAQ is a list. An author's photo is the S9 variants of one upload (`photo`) plus the
 * original's extension; the two are set together (chk_authors_photo).
 *
 * A guide's slug is never `autor`, which /ratgeber/autor/{slug} takes (chk_guides_slug).
 */
final class Version20261213121632 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Guides and their authors (#80)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE authors (
                id UUID NOT NULL,
                slug VARCHAR(64) NOT NULL,
                name VARCHAR(120) NOT NULL,
                role VARCHAR(120) DEFAULT NULL,
                bio TEXT DEFAULT NULL,
                link_url VARCHAR(255) DEFAULT NULL,
                photo JSONB DEFAULT NULL,
                photo_extension VARCHAR(4) DEFAULT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                updated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                CONSTRAINT pk_authors PRIMARY KEY (id),
                CONSTRAINT uk_authors_slug UNIQUE (slug),
                CONSTRAINT chk_authors_slug CHECK (slug ~ '^[a-z0-9]+(-[a-z0-9]+)*$'),
                CONSTRAINT chk_authors_photo_extension CHECK (photo_extension IS NULL OR photo_extension IN ('jpg', 'png', 'webp')),
                CONSTRAINT chk_authors_photo CHECK ((photo IS NULL) = (photo_extension IS NULL))
            )
            SQL);

        $this->addSql(<<<'SQL'
            CREATE TABLE guides (
                id UUID NOT NULL,
                slug VARCHAR(64) NOT NULL,
                title VARCHAR(120) DEFAULT NULL,
                meta_description VARCHAR(320) DEFAULT NULL,
                h1 VARCHAR(120) NOT NULL,
                intro TEXT DEFAULT NULL,
                body TEXT DEFAULT '' NOT NULL,
                criteria JSONB DEFAULT '{}' NOT NULL,
                list_heading VARCHAR(120) DEFAULT NULL,
                faq JSONB DEFAULT '[]' NOT NULL,
                author_id UUID NOT NULL,
                published_on DATE DEFAULT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                updated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                CONSTRAINT pk_guides PRIMARY KEY (id),
                CONSTRAINT uk_guides_slug UNIQUE (slug),
                CONSTRAINT chk_guides_slug CHECK (slug ~ '^[a-z0-9]+(-[a-z0-9]+)*$' AND slug <> 'autor'),
                CONSTRAINT chk_guides_criteria CHECK (jsonb_typeof(criteria) = 'object'),
                CONSTRAINT chk_guides_faq CHECK (jsonb_typeof(faq) = 'array'),
                CONSTRAINT fk_guides_author_id FOREIGN KEY (author_id) REFERENCES authors (id) ON DELETE RESTRICT
            )
            SQL);
        $this->addSql('CREATE INDEX idx_guides_author_id ON guides (author_id)');
    }

    public function down(Schema $schema): void
    {
        $this->addSql('DROP TABLE guides');
        $this->addSql('DROP TABLE authors');
    }
}
