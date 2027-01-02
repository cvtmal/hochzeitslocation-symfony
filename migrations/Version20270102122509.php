<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Where an account came from and which package its link was for, and the day a location was first sent in, which sets
 * the price of its first year. Additive: the old code keeps working on it during a deploy's sync.
 *
 * Older rows know only their latest submission, so that day stands in for the first one. A package that waits for its
 * review was only asked for, without a price, so it gets no day: accepting it orders nothing.
 *
 * «Paket» moved from the end of the entry to the start of chapter 2. A draft without a package that stands behind it goes
 * back to it, so that nobody gets Gratis without having been asked. The old code knows the screen too.
 *
 * The two CHECKs on `current_screen` get the same values again, in the new order of `EntryScreen`.
 */
final class Version20270102122509 extends AbstractMigration
{
    private const string SCREENS = "'art', 'lage', 'adresse', 'gaeste', 'paket', 'trauung', 'ausstattung', 'essen', 'fotos', 'stil', 'text', 'kontakt', 'uebersicht'";
    private const string OLD_SCREENS = "'art', 'lage', 'adresse', 'gaeste', 'trauung', 'ausstattung', 'essen', 'fotos', 'stil', 'text', 'kontakt', 'paket', 'uebersicht'";

    public function getDescription(): string
    {
        return 'self-signup: portal_users.signup_source and signup_package, portal_submissions.first_submitted_at';
    }

    public function up(Schema $schema): void
    {
        $this->addSql('ALTER TABLE portal_users ADD signup_source VARCHAR(40) DEFAULT NULL, ADD signup_package VARCHAR(10) DEFAULT NULL');
        $this->addSql("ALTER TABLE portal_users ADD CONSTRAINT chk_portal_users_signup_package CHECK (signup_package IN ('standard', 'premium'))");
        $this->addSql('ALTER TABLE portal_submissions ADD first_submitted_at TIMESTAMP(0) WITH TIME ZONE DEFAULT NULL');
        $this->listScreens(self::SCREENS);
        $this->addSql("UPDATE portal_submissions SET first_submitted_at = submitted_at WHERE NOT (status = 'submitted' AND requested_package IS NOT NULL)");
        $this->addSql("UPDATE portal_submissions SET current_screen = 'paket' WHERE status = 'draft' AND requested_package IS NULL AND current_screen NOT IN ('art', 'lage', 'adresse', 'gaeste')");
    }

    public function down(Schema $schema): void
    {
        $this->listScreens(self::OLD_SCREENS);
        $this->addSql('ALTER TABLE portal_submissions DROP first_submitted_at');
        $this->addSql('ALTER TABLE portal_users DROP CONSTRAINT chk_portal_users_signup_package');
        $this->addSql('ALTER TABLE portal_users DROP signup_source, DROP signup_package');
    }

    private function listScreens(string $screens): void
    {
        foreach (['portal_submissions', 'portal_entry_drafts'] as $table) {
            $this->addSql("ALTER TABLE {$table} DROP CONSTRAINT chk_{$table}_current_screen");
            $this->addSql("ALTER TABLE {$table} ADD CONSTRAINT chk_{$table}_current_screen CHECK (current_screen IN ({$screens}))");
        }
    }
}
