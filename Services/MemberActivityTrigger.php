<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Services;

use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Mautic\LeadBundle\Entity\Company;
use Mautic\LeadBundle\Entity\CompanyLeadRepository;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\CompanyTrigger;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\CompanyTriggerEvent;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\CompanyTriggerEventRepository;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\LeadProcessedCompanyMemberActivity;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\LeadProcessedCompanyMemberActivityRepository;

final readonly class MemberActivityTrigger
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private CompanyTriggerEventRepository $triggerEventRepository,
        private LeadProcessedCompanyMemberActivityRepository $processedActivityRepository,
        private CompanyTriggerExecutor $triggerExecutor,
        private CompanyLeadRepository $companyLeadRepository,
    ) {
    }

    /**
     * Executes the member activity triggers for contacts whose last active date changed since it was processed.
     *
     * @return int number of processed contacts
     */
    public function process(int $batchSize): int
    {
        $triggerEvents = $this->triggerEventRepository->getPublishedByTriggerType(CompanyTrigger::TYPE_MEMBER_ACTIVITY);
        $since         = $this->processedActivityRepository->getCheckpoint();
        $processed     = 0;

        do {
            $activities = $this->processedActivityRepository->getUnprocessedActivity($since, $batchSize);

            foreach ($activities as $activity) {
                if ([] !== $triggerEvents) {
                    $this->handle($activity, $triggerEvents);
                }

                $this->processedActivityRepository->markProcessed((int) $activity['id'], $activity['last_active']);
            }

            $processed += count($activities);

            $this->entityManager->clear();
        } while (count($activities) === $batchSize);

        return $processed;
    }

    /**
     * @param array{id: string, last_active: string, processed_last_active_date: ?string, firstname: ?string, lastname: ?string, email: ?string} $activity
     * @param CompanyTriggerEvent[]                                                                                                              $triggerEvents
     */
    private function handle(array $activity, array $triggerEvents): void
    {
        $contactId      = (int) $activity['id'];
        $primaryCompany = $this->companyLeadRepository->getCompaniesByLeadId($contactId, null, true)[0] ?? null;
        $company        = null !== $primaryCompany ? $this->entityManager->find(Company::class, (int) $primaryCompany['company_id']) : null;
        if (null === $company) {
            return;
        }

        $utc                = new \DateTimeZone('UTC');
        $lastActive         = new \DateTimeImmutable($activity['last_active'], $utc);
        $previousActivity   = null !== $activity['processed_last_active_date'] ? new \DateTimeImmutable($activity['processed_last_active_date'], $utc) : null;
        $dateAddedToCompany = $primaryCompany['date_associated'] ? new \DateTimeImmutable($primaryCompany['date_associated'], $utc) : null;
        $activeBefore       = null !== $previousActivity && (null === $dateAddedToCompany || $previousActivity >= $dateAddedToCompany);
        $thirtyDaysAgo      = $lastActive->modify('-30 days');

        $this->triggerExecutor->execute($company, $triggerEvents, fn (CompanyTrigger $trigger): bool => match ($trigger->getMemberActivity()) {
            CompanyTrigger::ACTIVITY_EVERY_OF_A_CONTACT     => true,
            CompanyTrigger::ACTIVITY_EVERY_OF_KNOWN_CONTACT => $activity['firstname'] || $activity['lastname'] || $activity['email'],
            CompanyTrigger::ACTIVITY_FIRST_OF_NEW_CONTACT   => null === $previousActivity,
            CompanyTrigger::ACTIVITY_FIRST_EVER             => !$activeBefore && !$this->hasOtherActiveMember($company, $contactId),
            CompanyTrigger::ACTIVITY_FIRST_WITHIN_30_DAYS   => (!$activeBefore || $previousActivity < $thirtyDaysAgo)
                && !$this->hasOtherActiveMember($company, $contactId, $thirtyDaysAgo),
            default => false,
        });
    }

    private function hasOtherActiveMember(Company $company, int $contactId, ?\DateTimeInterface $since = null): bool
    {
        $qb = $this->getConnection()->createQueryBuilder()
            ->select('1')
            ->from(MAUTIC_TABLE_PREFIX.'companies_leads', 'cl')
            ->join('cl', MAUTIC_TABLE_PREFIX.LeadProcessedCompanyMemberActivity::TABLE_NAME, 'a', 'a.lead_id = cl.lead_id')
            ->where('cl.company_id = :companyId')
            ->andWhere('cl.lead_id <> :contactId')
            ->andWhere('a.processed_last_active_date >= cl.date_added')
            ->setParameter('companyId', $company->getId())
            ->setParameter('contactId', $contactId)
            ->setMaxResults(1);

        if (null !== $since) {
            $qb->andWhere('a.processed_last_active_date >= :since')
                ->setParameter('since', $since->format('Y-m-d H:i:s'));
        }

        return false !== $qb->executeQuery()->fetchOne();
    }

    private function getConnection(): Connection
    {
        return $this->entityManager->getConnection();
    }
}
