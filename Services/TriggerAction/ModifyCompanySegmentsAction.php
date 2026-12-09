<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Services\TriggerAction;

use Mautic\LeadBundle\Entity\Company;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Form\Type\CompanySegmentActionType;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Model\CompanySegmentModel;

final readonly class ModifyCompanySegmentsAction implements TriggerActionInterface
{
    public function __construct(
        private CompanySegmentModel $companySegmentModel,
    ) {
    }

    public function getKey(): string
    {
        return 'companypoints.modifycompanysegments';
    }

    public function getLabel(): string
    {
        return 'mautic.company_points.action.modify_company_segments';
    }

    public function getFormType(): string
    {
        return CompanySegmentActionType::class;
    }

    public function execute(Company $company, array $properties): void
    {
        $addTo      = array_map(intval(...), (array) ($properties['addToLists'] ?? []));
        $removeFrom = array_map(intval(...), (array) ($properties['removeFromLists'] ?? []));

        if ([] !== $addTo) {
            $this->companySegmentModel->addCompany($company, $addTo);
        }

        if ([] !== $removeFrom) {
            $this->companySegmentModel->removeCompany($company, $removeFrom);
        }
    }
}
