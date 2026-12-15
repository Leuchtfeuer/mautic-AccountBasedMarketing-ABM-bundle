<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity;

use Doctrine\ORM\Mapping as ORM;
use Mautic\CoreBundle\Doctrine\Mapping\ClassMetadataBuilder;
use Mautic\LeadBundle\Entity\Lead;

class CompanyTriggerProcessedActivity
{
    public const TABLE_NAME = 'company_point_trigger_processed_activity';

    protected Lead $contact;

    protected \DateTimeInterface $processedLastActive;

    public static function loadMetadata(ORM\ClassMetadata $metadata): void
    {
        $builder = new ClassMetadataBuilder($metadata);

        $builder->setTable(self::TABLE_NAME)
            ->setCustomRepositoryClass(CompanyTriggerProcessedActivityRepository::class)
            ->addIndex(['processed_last_active'], 'processed_last_active');

        $builder->createManyToOne('contact', Lead::class)
            ->isPrimaryKey()
            ->addJoinColumn('lead_id', 'id', false, false, 'CASCADE')
            ->build();

        $builder->createField('processedLastActive', 'datetime')
            ->columnName('processed_last_active')
            ->build();
    }
}
