<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Photos and a video in guides (issue #24, point 6). `article_images` holds one upload each: the S9 variants
 * (`image`, GeneratedImage::toArray()) under a fresh `basename`, which a guide's Markdown names as
 * `![Beschreibung](bild:<basename>)`. `guides.video_url` is one YouTube or Vimeo link in the form of
 * `venues.video_url` (chk_venues_video_url). Additive: the old code runs on the new schema.
 */
final class Version20261229202037 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Photos and a video in guides (issue #24)';
    }

    public function up(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            CREATE TABLE article_images (
                id UUID NOT NULL,
                basename VARCHAR(36) NOT NULL,
                extension VARCHAR(4) NOT NULL,
                image JSONB NOT NULL,
                created_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                updated_at TIMESTAMP(0) WITH TIME ZONE DEFAULT CURRENT_TIMESTAMP NOT NULL,
                CONSTRAINT pk_article_images PRIMARY KEY (id),
                CONSTRAINT uk_article_images_basename UNIQUE (basename),
                CONSTRAINT chk_article_images_extension CHECK (extension IN ('jpg', 'png', 'webp'))
            )
            SQL);

        $this->addSql(<<<'SQL'
            ALTER TABLE guides
                ADD COLUMN video_url VARCHAR(255) DEFAULT NULL,
                ADD CONSTRAINT chk_guides_video_url CHECK (video_url ~ '^https://(www\.youtube\.com/watch\?v=[A-Za-z0-9_-]{11}|vimeo\.com/[0-9]+)$')
            SQL);
    }

    public function down(Schema $schema): void
    {
        $this->addSql(<<<'SQL'
            ALTER TABLE guides
                DROP CONSTRAINT chk_guides_video_url,
                DROP COLUMN video_url
            SQL);
        $this->addSql('DROP TABLE article_images');
    }
}
