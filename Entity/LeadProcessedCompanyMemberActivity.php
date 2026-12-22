<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity;

use Doctrine\ORM\Mapping as ORM;
use Mautic\CoreBundle\Doctrine\Mapping\ClassMetadataBuilder;
use Mautic\LeadBundle\Entity\Lead;

class LeadProcessedCompanyMemberActivity
{
    public const TABLE_NAME = 'lead_processed_company_member_activity';

    protected Lead $contact;

    protected \DateTimeInterface $processedLastActiveDate;

    public static function loadMetadata(ORM\ClassMetadata $metadata): void
    {
        $builder = new ClassMetadataBuilder($metadata);

        $builder->setTable(self::TABLE_NAME)
            ->setCustomRepositoryClass(LeadProcessedCompanyMemberActivityRepository::class)
            ->addIndex(['processed_last_active_date'], 'processed_last_active_date');

        $builder->createManyToOne('contact', Lead::class)
            ->isPrimaryKey()
            ->addJoinColumn('lead_id', 'id', false, false, 'CASCADE')
            ->build();

        $builder->createField('processedLastActiveDate', 'datetime')
            ->columnName('processed_last_active_date')
            ->build();
    }
}
