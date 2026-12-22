<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity;

use Mautic\CoreBundle\Entity\CommonRepository;

/**
 * @extends CommonRepository<CompanyTriggerEvent>
 */
class CompanyTriggerEventRepository extends CommonRepository
{
    /**
     * @return CompanyTriggerEvent[]
     */
    public function getPublishedByTriggerType(string $triggerType): array
    {
        $q = $this->createQueryBuilder('e')
            ->select('e, t')
            ->join('e.trigger', 't')
            ->orderBy('e.order');

        return $q->where($this->getPublishedByDateExpression($q, 't'))
            ->andWhere('t.type = :type')
            ->setParameter('type', $triggerType)
            ->getQuery()
            ->getResult();
    }
}
