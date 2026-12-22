<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity;

use Doctrine\ORM\Mapping as ORM;
use Mautic\CoreBundle\Doctrine\Mapping\ClassMetadataBuilder;
use Mautic\CoreBundle\Entity\IpAddress;
use Mautic\LeadBundle\Entity\Company;

/**
 * Marks a trigger event as executed for a company. Rows are written by CompanyTriggerLogRepository::claim().
 */
class CompanyTriggerLog
{
    public const TABLE_NAME = 'company_point_company_event_log';

    protected CompanyTriggerEvent $event;

    protected Company $company;

    protected ?IpAddress $ipAddress = null;

    protected \DateTimeInterface $dateFired;

    public static function loadMetadata(ORM\ClassMetadata $metadata): void
    {
        $builder = new ClassMetadataBuilder($metadata);

        $builder->setTable(self::TABLE_NAME)
            ->setCustomRepositoryClass(CompanyTriggerLogRepository::class);

        $builder->createManyToOne('event', CompanyTriggerEvent::class)
            ->isPrimaryKey()
            ->addJoinColumn('event_id', 'id', false, false, 'CASCADE')
            ->build();

        $builder->createManyToOne('company', Company::class)
            ->isPrimaryKey()
            ->addJoinColumn('company_id', 'id', false, false, 'CASCADE')
            ->build();

        $builder->addIpAddress(true);

        $builder->createField('dateFired', 'datetime')
            ->columnName('date_fired')
            ->build();
    }
}
