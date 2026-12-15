<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\Tools\SchemaTool;
use Mautic\IntegrationsBundle\Migration\AbstractMigration;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\LeadProcessedCompanyMemberActivity;

/**
 * Marks the existing activity as processed, so the first points update does not execute the member activity triggers for it.
 * Also runs on a fresh install, where the core created the empty table.
 */
class Version_7_1_0_4 extends AbstractMigration
{
    protected function isApplicable(Schema $schema): bool
    {
        $table = $this->concatPrefix(LeadProcessedCompanyMemberActivity::TABLE_NAME);

        return !$schema->hasTable($table)
            || false === $this->entityManager->getConnection()->fetchOne("SELECT 1 FROM {$table} LIMIT 1");
    }

    protected function up(): void
    {
        $table = $this->concatPrefix(LeadProcessedCompanyMemberActivity::TABLE_NAME);

        if (!$this->entityManager->getConnection()->createSchemaManager()->tablesExist([$table])) {
            $metadata = $this->entityManager->getClassMetadata(LeadProcessedCompanyMemberActivity::class);
            $schema   = (new SchemaTool($this->entityManager))->getSchemaFromMetadata([$metadata]);

            foreach ($this->entityManager->getConnection()->getDatabasePlatform()->getCreateTablesSQL([$schema->getTable($metadata->getTableName())]) as $sql) {
                $this->addSql($sql);
            }
        }

        $this->addSql("INSERT INTO {$table} (lead_id, processed_last_active_date) SELECT id, last_active FROM {$this->concatPrefix('leads')} WHERE last_active IS NOT NULL");
    }
}
