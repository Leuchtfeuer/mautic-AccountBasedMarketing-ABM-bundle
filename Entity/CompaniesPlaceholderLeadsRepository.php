<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity;

use Mautic\CoreBundle\Entity\CommonRepository;
use Mautic\LeadBundle\Entity\Lead;

/**
 * @extends CommonRepository<CompaniesPlaceholderLeads>
 */
class CompaniesPlaceholderLeadsRepository extends CommonRepository
{
    public function getPlaceholderLeadOfCompany(int $id): ?Lead
    {
        $result = $this->findOneBy([
            'company'  => $id,
        ]);

        if ($result instanceof CompaniesPlaceholderLeads) {
            return $result->getLead();
        }

        return null;
    }
}
