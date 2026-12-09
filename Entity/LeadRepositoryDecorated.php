<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity;

use Doctrine\Persistence\ManagerRegistry;
use Mautic\LeadBundle\Entity\Lead;
use Mautic\LeadBundle\Entity\LeadRepository;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Event\ContactActivityEvent;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

final class LeadRepositoryDecorated extends LeadRepository
{
    public function __construct(
        ManagerRegistry $registry,
        private readonly EventDispatcherInterface $eventDispatcher,
    ) {
        parent::__construct($registry, Lead::class);
    }

    public function updateLastActive($leadId, ?\DateTimeInterface $lastActiveDate = null): void
    {
        if ($leadId) {
            $this->eventDispatcher->dispatch(new ContactActivityEvent((int) $leadId));
        }

        parent::updateLastActive($leadId, $lastActiveDate);
    }
}
