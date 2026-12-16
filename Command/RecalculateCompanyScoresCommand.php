<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Command;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\CacheBundle\Cache\CacheProviderInterface;
use Mautic\CoreBundle\Command\ModeratedCommand;
use Mautic\CoreBundle\Helper\CoreParametersHelper;
use Mautic\CoreBundle\Helper\PathsHelper;
use Mautic\LeadBundle\Entity\Company;
use Mautic\LeadBundle\Model\CompanyModel;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\CompanyTrigger;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\CompanyTriggerEventRepository;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Integration\Config;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Services\CompanyScoreCalculator;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Services\CompanyTriggerExecutor;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Services\MemberActivityTrigger;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'leuchtfeuer:abm:points-update',
    description: 'Recalculate company points and execute the point and member activity triggers.',
)]
final class RecalculateCompanyScoresCommand extends ModeratedCommand
{
    private const CURSOR_CACHE_KEY = 'abm.company_points.recalculate_cursor';

    public function __construct(
        private readonly Config $config,
        private readonly CompanyModel $companyModel,
        private readonly CompanyScoreCalculator $scoreCalculator,
        private readonly CompanyTriggerExecutor $triggerExecutor,
        private readonly CompanyTriggerEventRepository $triggerEventRepository,
        private readonly CacheProviderInterface $cache,
        private readonly EntityManagerInterface $entityManager,
        private readonly MemberActivityTrigger $memberActivityTrigger,
        PathsHelper $pathsHelper,
        CoreParametersHelper $coreParametersHelper,
    ) {
        parent::__construct($pathsHelper, $coreParametersHelper);
    }

    protected function configure(): void
    {
        $this
            ->addOption('--batch-limit', '-b', InputOption::VALUE_REQUIRED, 'Number of companies per batch. Also the number of active contacts per batch for the member activity triggers.', 300)
            ->addOption('--max-companies', '-m', InputOption::VALUE_REQUIRED, 'Maximum number of companies to process in this run. The next run continues with the following companies. Defaults to all.');

        parent::configure();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->config->isPublished()) {
            $output->writeln('<comment>The ABM plugin is not published. Skipping company points recalculation.</comment>');

            return Command::SUCCESS;
        }

        $batch        = $input->getOption('batch-limit');
        $maxCompanies = $input->getOption('max-companies');

        if (!is_numeric($batch) || (int) $batch < 1 || (null !== $maxCompanies && (!is_numeric($maxCompanies) || (int) $maxCompanies < 1))) {
            $output->writeln('<error>The --batch-limit and --max-companies options must be positive numbers.</error>');

            return Command::FAILURE;
        }

        if (!$this->checkRunStatus($input, $output)) {
            return Command::SUCCESS;
        }

        $batch        = (int) $batch;
        $maxCompanies = null !== $maxCompanies ? (int) $maxCompanies : null;
        $cursorItem   = $this->cache->getItem(self::CURSOR_CACHE_KEY);
        $cursor       = null !== $maxCompanies ? (int) $cursorItem->get() : 0;
        $triggers     = $this->triggerEventRepository->getPublishedByTriggerType(CompanyTrigger::TYPE_POINTS);
        $processed    = 0;

        do {
            $limit     = null === $maxCompanies ? $batch : min($batch, $maxCompanies - $processed);
            $companies = $this->getCompanies($cursor, $limit);
            $scores    = $this->scoreCalculator->recalculate($companies);

            foreach ($companies as $company) {
                $score = $scores[(int) $company->getId()];

                if ([] !== $triggers) {
                    $this->triggerExecutor->execute($company, $triggers, static fn (CompanyTrigger $trigger): bool => $score >= $trigger->getPoints());
                }

                $cursor = (int) $company->getId();
            }

            $processed += count($companies);

            // Frees the memory of the processed batch. The trigger events are only read after this.
            $this->entityManager->clear();
        } while (count($companies) === $limit && (null === $maxCompanies || $processed < $maxCompanies));

        if (null !== $maxCompanies) {
            // Start again from the first company once the last one was processed.
            $this->cache->save($cursorItem->set(count($companies) < $limit ? 0 : $cursor));
        }

        $output->writeln("<info>Company points recalculated: {$processed}</info>");

        $activities = $this->memberActivityTrigger->process($batch);
        $output->writeln("<info>Contact activities processed: {$activities}</info>");

        $this->completeRun();

        return Command::SUCCESS;
    }

    /**
     * @return Company[]
     */
    private function getCompanies(int $afterId, int $limit): array
    {
        $companies = $this->companyModel->getEntities([
            'filter'           => ['force' => [['column' => 'comp.id', 'expr' => 'gt', 'value' => $afterId]]],
            'orderBy'          => 'comp.id',
            'orderByDir'       => 'ASC',
            'start'            => 0,
            'limit'            => $limit,
            'ignore_paginator' => true,
        ]);

        return array_values(is_array($companies) ? $companies : iterator_to_array($companies));
    }
}
