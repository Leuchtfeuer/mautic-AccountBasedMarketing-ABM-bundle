<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity;

use Mautic\CoreBundle\Entity\CommonRepository;

/**
 * @extends CommonRepository<CompanyTriggerLog>
 */
class CompanyTriggerLogRepository extends CommonRepository
{
    /**
     * @return int[]
     */
    public function getEventIdsForCompany(int $companyId): array
    {
        return array_map(intval(...), $this->getEntityManager()->getConnection()->createQueryBuilder()
            ->select('event_id')
            ->from(MAUTIC_TABLE_PREFIX.CompanyTriggerLog::TABLE_NAME)
            ->where('company_id = :companyId')
            ->setParameter('companyId', $companyId)
            ->executeQuery()
            ->fetchFirstColumn());
    }

    /**
     * Writes the log row before the action runs, so concurrent requests execute a trigger event only once per company.
     */
    public function claim(int $eventId, int $companyId): bool
    {
        return 1 === $this->getEntityManager()->getConnection()->executeStatement(
            'INSERT IGNORE INTO '.MAUTIC_TABLE_PREFIX.CompanyTriggerLog::TABLE_NAME.' (event_id, company_id, date_fired) VALUES (?, ?, UTC_TIMESTAMP())',
            [$eventId, $companyId]
        );
    }

    /**
     * Removes a claim whose action failed, so the trigger event runs again on the next occasion.
     */
    public function release(int $eventId, int $companyId): void
    {
        $this->getEntityManager()->getConnection()->delete(
            MAUTIC_TABLE_PREFIX.CompanyTriggerLog::TABLE_NAME,
            ['event_id' => $eventId, 'company_id' => $companyId]
        );
    }
}
