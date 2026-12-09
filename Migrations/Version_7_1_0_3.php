<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Migrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Tools\SchemaTool;
use Mautic\IntegrationsBundle\Migration\AbstractMigration;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\CompanyTrigger;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\CompanyTriggerEvent;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\CompanyTriggerLog;

class Version_7_1_0_3 extends AbstractMigration
{
    /**
     * Unused tables of the legacy plugin.
     */
    private const LEGACY_TABLES = ['company_point_company_action_log', 'company_points'];

    protected function isApplicable(Schema $schema): bool
    {
        if (!$schema->hasTable($this->concatPrefix(CompanyTrigger::TABLE_NAME))) {
            return true;
        }

        foreach (self::LEGACY_TABLES as $table) {
            if ($schema->hasTable($this->concatPrefix($table))) {
                return true;
            }
        }

        return false;
    }

    protected function up(): void
    {
        $schemaManager = $this->entityManager->getConnection()->createSchemaManager();

        if (!$schemaManager->tablesExist([$this->concatPrefix(CompanyTrigger::TABLE_NAME)])) {
            $metadata = array_map($this->entityManager->getClassMetadata(...), [CompanyTrigger::class, CompanyTriggerEvent::class, CompanyTriggerLog::class]);
            $schema   = (new SchemaTool($this->entityManager))->getSchemaFromMetadata($metadata);
            $tables   = array_map(static fn (ClassMetadata $classMetadata) => $schema->getTable($classMetadata->getTableName()), $metadata);

            foreach ($this->entityManager->getConnection()->getDatabasePlatform()->getCreateTablesSQL($tables) as $sql) {
                $this->addSql($sql);
            }
        }

        foreach (self::LEGACY_TABLES as $table) {
            $this->addSql('DROP TABLE IF EXISTS '.$this->concatPrefix($table));
        }
    }
}
