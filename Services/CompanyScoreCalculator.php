<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Services;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mautic\LeadBundle\Entity\Company;
use Mautic\LeadBundle\Model\CompanyModel;

final readonly class CompanyScoreCalculator
{
    public const FIELD_ALIAS = 'companyscore_calculated';

    public function __construct(
        private Connection $connection,
        private CompanyModel $companyModel,
    ) {
    }

    /**
     * @param Company[] $companies
     *
     * @return array<int, int> score per company ID
     */
    public function recalculate(array $companies): array
    {
        if ([] === $companies) {
            return [];
        }

        $averages = $this->connection->createQueryBuilder()
            ->select('cl.company_id, CEIL(AVG(l.points))')
            ->from(MAUTIC_TABLE_PREFIX.'companies_leads', 'cl')
            ->join('cl', MAUTIC_TABLE_PREFIX.'leads', 'l', 'l.id = cl.lead_id')
            ->where('cl.company_id IN (:ids)')
            ->andWhere('l.points <> 0')
            ->groupBy('cl.company_id')
            ->setParameter('ids', array_map(static fn (Company $company): int => (int) $company->getId(), $companies), ArrayParameterType::INTEGER)
            ->executeQuery()
            ->fetchAllKeyValue();

        $scores = [];
        foreach ($companies as $company) {
            $id    = (int) $company->getId();
            $score = (int) $company->getScore() + (int) ($averages[$id] ?? 0);

            if ($score !== (int) $company->getFieldValue(self::FIELD_ALIAS)) {
                $this->companyModel->setFieldValues($company, [self::FIELD_ALIAS => $score]);
                $this->companyModel->saveEntity($company);
            }

            $scores[$id] = $score;
        }

        return $scores;
    }
}
