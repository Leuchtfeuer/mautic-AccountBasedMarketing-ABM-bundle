<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Services;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Mautic\LeadBundle\Entity\Company;
use Mautic\LeadBundle\Entity\Lead;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\CompanyTrigger;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\CompanyTriggerEventRepository;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Integration\Config;

final readonly class MemberActivityTrigger
{
    public function __construct(
        private Config $config,
        private EntityManagerInterface $entityManager,
        private CompanyTriggerEventRepository $triggerEventRepository,
        private CompanyTriggerExecutor $triggerExecutor,
    ) {
    }

    public function handle(Lead $contact, ?\DateTimeInterface $previousActivity, ?Company $company = null): void
    {
        if (!$contact->getId() || !$this->config->isPublished()) {
            return;
        }

        $triggerEvents = $this->triggerEventRepository->getPublishedByTriggerType(CompanyTrigger::TYPE_MEMBER_ACTIVITY);
        if ([] === $triggerEvents) {
            return;
        }

        $company ??= $this->getPrimaryCompany($contact);
        if (null === $company) {
            return;
        }

        $joined        = $this->getJoinDate($contact, $company);
        $activeBefore  = null !== $previousActivity && (null === $joined || $previousActivity >= $joined);
        $thirtyDaysAgo = new \DateTimeImmutable('-30 days', new \DateTimeZone('UTC'));

        $this->triggerExecutor->execute($company, $triggerEvents, fn (CompanyTrigger $trigger): bool => match ($trigger->getMemberActivity()) {
            CompanyTrigger::ACTIVITY_EVERY_OF_A_CONTACT     => true,
            CompanyTrigger::ACTIVITY_EVERY_OF_KNOWN_CONTACT => $contact->getFirstname() || $contact->getLastname() || $contact->getEmail(),
            CompanyTrigger::ACTIVITY_FIRST_OF_NEW_CONTACT   => null === $previousActivity,
            CompanyTrigger::ACTIVITY_FIRST_EVER             => !$activeBefore && !$this->hasOtherActiveMember($company, $contact),
            CompanyTrigger::ACTIVITY_FIRST_WITHIN_30_DAYS   => (!$activeBefore || $previousActivity < $thirtyDaysAgo)
                && !$this->hasOtherActiveMember($company, $contact, $thirtyDaysAgo),
            default => false,
        });
    }

    private function hasOtherActiveMember(Company $company, Lead $contact, ?\DateTimeInterface $since = null): bool
    {
        $qb = $this->getConnection()->createQueryBuilder()
            ->select('1')
            ->from(MAUTIC_TABLE_PREFIX.'companies_leads', 'cl')
            ->join('cl', MAUTIC_TABLE_PREFIX.'leads', 'l', 'l.id = cl.lead_id')
            ->where('cl.company_id = :companyId')
            ->andWhere('cl.lead_id <> :contactId')
            ->andWhere('l.last_active >= cl.date_added')
            ->setParameter('companyId', $company->getId())
            ->setParameter('contactId', $contact->getId())
            ->setMaxResults(1);

        if (null !== $since) {
            $qb->andWhere('l.last_active >= :since')
                ->setParameter('since', $since->format('Y-m-d H:i:s'));
        }

        return false !== $qb->executeQuery()->fetchOne();
    }

    private function getPrimaryCompany(Lead $contact): ?Company
    {
        $companyId = $this->getConnection()->createQueryBuilder()
            ->select('company_id')
            ->from(MAUTIC_TABLE_PREFIX.'companies_leads')
            ->where('lead_id = :contactId')
            ->andWhere('is_primary = 1')
            ->setParameter('contactId', $contact->getId())
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne();

        return $companyId ? $this->entityManager->find(Company::class, (int) $companyId) : null;
    }

    public function getJoinDate(Lead $contact, Company $company): ?\DateTimeImmutable
    {
        $dateAdded = $this->getConnection()->createQueryBuilder()
            ->select('date_added')
            ->from(MAUTIC_TABLE_PREFIX.'companies_leads')
            ->where('lead_id = :contactId')
            ->andWhere('company_id = :companyId')
            ->setParameter('contactId', $contact->getId())
            ->setParameter('companyId', $company->getId())
            ->executeQuery()
            ->fetchOne();

        return $dateAdded ? new \DateTimeImmutable($dateAdded, new \DateTimeZone('UTC')) : null;
    }

    private function getConnection(): Connection
    {
        return $this->entityManager->getConnection();
    }
}
