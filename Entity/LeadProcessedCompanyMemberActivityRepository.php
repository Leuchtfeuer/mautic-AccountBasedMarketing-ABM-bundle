<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity;

use Mautic\CoreBundle\Entity\CommonRepository;

/**
 * @extends CommonRepository<LeadProcessedCompanyMemberActivity>
 */
class LeadProcessedCompanyMemberActivityRepository extends CommonRepository
{
    private const CHECKPOINT_OVERLAP_HOURS = 1;

    public function getCheckpoint(): ?string
    {
        $checkpoint = $this->getEntityManager()->getConnection()->fetchOne(
            'SELECT MAX(processed_last_active_date) - INTERVAL '.self::CHECKPOINT_OVERLAP_HOURS.' HOUR FROM '.MAUTIC_TABLE_PREFIX.LeadProcessedCompanyMemberActivity::TABLE_NAME
        );

        return is_string($checkpoint) ? $checkpoint : null;
    }

    /**
     * @return array<int, array{id: string, last_active: string, processed_last_active_date: ?string, firstname: ?string, lastname: ?string, email: ?string}>
     */
    public function getUnprocessedActivity(?string $since, int $limit): array
    {
        $qb = $this->getEntityManager()->getConnection()->createQueryBuilder()
            ->select('l.id, l.last_active, a.processed_last_active_date, l.firstname, l.lastname, l.email')
            ->from(MAUTIC_TABLE_PREFIX.'leads', 'l')
            ->leftJoin('l', MAUTIC_TABLE_PREFIX.LeadProcessedCompanyMemberActivity::TABLE_NAME, 'a', 'a.lead_id = l.id')
            ->where('l.last_active IS NOT NULL')
            ->andWhere('a.processed_last_active_date IS NULL OR l.last_active > a.processed_last_active_date')
            ->orderBy('l.last_active')
            ->addOrderBy('l.id')
            ->setMaxResults($limit);

        if (null !== $since) {
            $qb->andWhere('l.last_active >= :since')
                ->setParameter('since', $since);
        }

        return $qb->executeQuery()->fetchAllAssociative();
    }

    public function markProcessed(int $contactId, string $lastActive): void
    {
        $this->getEntityManager()->getConnection()->executeStatement(
            'INSERT INTO '.MAUTIC_TABLE_PREFIX.LeadProcessedCompanyMemberActivity::TABLE_NAME.' (lead_id, processed_last_active_date) VALUES (?, ?)
            ON DUPLICATE KEY UPDATE processed_last_active_date = VALUES(processed_last_active_date)',
            [$contactId, $lastActive]
        );
    }
}
