<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Services;

use Mautic\LeadBundle\Entity\Company;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\CompanyTrigger;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\CompanyTriggerEvent;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\CompanyTriggerLogRepository;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\SegmentCompanyRepository;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Model\CompanyTriggerModel;
use Psr\Log\LoggerInterface;

final readonly class CompanyTriggerExecutor
{
    public function __construct(
        private CompanyTriggerModel $triggerModel,
        private CompanyTriggerLogRepository $logRepository,
        private SegmentCompanyRepository $segmentCompanyRepository,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * @param CompanyTriggerEvent[]          $triggerEvents published events of one trigger type
     * @param callable(CompanyTrigger): bool $matches       the condition of the trigger type
     */
    public function execute(Company $company, array $triggerEvents, callable $matches): void
    {
        $companyId = (int) $company->getId();
        $actions   = $this->triggerModel->getActions();
        $executed  = $this->logRepository->getEventIdsForCompany($companyId);
        $results   = [];

        foreach ($triggerEvents as $triggerEvent) {
            $action  = $actions[$triggerEvent->getType()] ?? null;
            $trigger = $triggerEvent->getTrigger();

            if (null === $action || null === $trigger || in_array($triggerEvent->getId(), $executed, true)) {
                continue;
            }

            // Several events of one trigger share its condition.
            $results[$trigger->getId()] ??= $matches($trigger) && $this->matchesSegmentFilter($company, $trigger->getCompanySegmentMembershipFilter());

            if (!$results[$trigger->getId()] || !$this->logRepository->claim((int) $triggerEvent->getId(), $companyId)) {
                continue;
            }

            try {
                $action->execute($company, $triggerEvent->getProperties());
            } catch (\Throwable $exception) {
                $this->logRepository->release((int) $triggerEvent->getId(), $companyId);

                $this->logger->error('Company trigger action failed: '.$exception->getMessage(), [
                    'exception'      => $exception,
                    'triggerEventId' => $triggerEvent->getId(),
                    'companyId'      => $companyId,
                ]);
            }
        }
    }

    /**
     * @param array{operator?: string, segments?: array<int|string>}|null $filter
     */
    private function matchesSegmentFilter(Company $company, ?array $filter): bool
    {
        $segmentIds = $filter['segments'] ?? [];
        if (!isset($filter['operator']) || [] === $segmentIds) {
            return true;
        }

        $isMember = [] !== $this->segmentCompanyRepository->findBy([
            'company'         => $company,
            'companySegment'  => $segmentIds,
            'manuallyRemoved' => false,
        ], null, 1);

        return 'notIn' === $filter['operator'] ? !$isMember : $isMember;
    }
}
