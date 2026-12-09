<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\EventListener;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\LeadBundle\Entity\Lead;
use Mautic\LeadBundle\Event\LeadChangeCompanyEvent;
use Mautic\LeadBundle\Event\LeadEvent;
use Mautic\LeadBundle\LeadEvents;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Event\ContactActivityEvent;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Integration\Config;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Services\MemberActivityTrigger;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

final readonly class MemberActivitySubscriber implements EventSubscriberInterface
{
    /**
     * A contact that joins a company within this time of its last activity counts as new activity in that company.
     */
    private const JOIN_THRESHOLD_SECONDS = 5;

    public function __construct(
        private MemberActivityTrigger $memberActivityTrigger,
        private EntityManagerInterface $entityManager,
        private Config $config,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            ContactActivityEvent::class      => 'onContactActivity',
            LeadEvents::LEAD_POST_SAVE       => 'onContactSave',
            LeadEvents::LEAD_COMPANY_CHANGE  => 'onCompanyChange',
        ];
    }

    /**
     * Page hits, email opens and tracking requests. The database still has the previous last active date,
     * but the entity can already have the new one.
     */
    public function onContactActivity(ContactActivityEvent $event): void
    {
        if (!$this->config->isPublished()) {
            return;
        }

        $contact =$this->entityManager->find(Lead::class, $event->getContactId());
        if (!$contact instanceof Lead) {
            return;
        }

        $previous = $this->entityManager->getConnection()->fetchOne(
            'SELECT last_active FROM '.MAUTIC_TABLE_PREFIX.'leads WHERE id = ?',
            [$event->getContactId()]
        );

        $this->memberActivityTrigger->handle($contact, $previous ? new \DateTimeImmutable($previous, new \DateTimeZone('UTC')) : null);
    }

    /**
     * Form submissions, merges, API and imports set the last active date on the entity.
     */
    public function onContactSave(LeadEvent $event): void
    {
        $change = $event->getChanges()['dateLastActive'] ?? null;
        if (!is_array($change) || null === $change[1] || $change[0] == $change[1] || !$change[0] instanceof \DateTimeInterface && null !== $change[0]) {
            return;
        }

        $this->memberActivityTrigger->handle($event->getLead(), $change[0]);
    }

    public function onCompanyChange(LeadChangeCompanyEvent $event): void
    {
        $contact    = $event->getLead();
        $lastActive = $contact->getLastActive();
        if (!$event->wasAdded() || null === $lastActive || !$this->config->isPublished()) {
            return;
        }

        $joined = $this->memberActivityTrigger->getJoinDate($contact, $event->getCompany());
        if (null !== $joined && abs($lastActive->getTimestamp() - $joined->getTimestamp()) <= self::JOIN_THRESHOLD_SECONDS) {
            $this->memberActivityTrigger->handle($contact, null, $event->getCompany());
        }
    }
}
