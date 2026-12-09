<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Tests\Functional\Command;

use Doctrine\DBAL\ArrayParameterType;
use Mautic\CoreBundle\Test\MauticMysqlTestCase;
use Mautic\LeadBundle\Entity\Company;
use Mautic\PluginBundle\Entity\Plugin;
use Mautic\PluginBundle\Event\PluginUpdateEvent;
use Mautic\PluginBundle\PluginEvents;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Services\CompanyScoreCalculator;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Tests\Functional\CompanyPointsTestTrait;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

final class RecalculateCompanyScoresCommandTest extends MauticMysqlTestCase
{
    use CompanyPointsTestTrait;

    protected $useCleanupRollback = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->publishAbmIntegration();
    }

    public function testNoCompanies(): void
    {
        $commandTester = $this->testSymfonyCommand('leuchtfeuer:abm:points-update');

        $this->assertStringContainsString('Company scores recalculated: 0', $commandTester->getDisplay());
    }

    public function testIntegrationNotPublished(): void
    {
        $this->publishAbmIntegration(false);

        $commandTester = $this->testSymfonyCommand('leuchtfeuer:abm:points-update');

        $this->assertStringContainsString('The ABM plugin is not published', $commandTester->getDisplay());
    }

    public function testRecalculateCompanyScores(): void
    {
        $plugin = $this->em->getRepository(Plugin::class)->findOneBy(['bundle' => 'LeuchtfeuerAccountBasedMarketingAbmBundle']);
        self::getContainer()->get(EventDispatcherInterface::class)
            ->dispatch(new PluginUpdateEvent($plugin, '1.0.0', null, null), PluginEvents::ON_PLUGIN_UPDATE);
        $companies = $this->createStructure();

        $this->testSymfonyCommand('leuchtfeuer:abm:points-update');

        $scores = $this->connection->fetchAllKeyValue(
            'SELECT companyname, '.CompanyScoreCalculator::FIELD_ALIAS.' FROM '.MAUTIC_TABLE_PREFIX.'companies WHERE id IN (?)',
            [array_map(static fn (Company $company): int => $company->getId(), $companies)],
            [ArrayParameterType::INTEGER]
        );
        $this->assertEquals([
            'Company I'   => 20,
            'Company II'  => 30,
            'Company III' => 0,
            'Company IV'  => 30,
            'Company V'   => 15,
            'Company VI'  => 10,
            'Company VII' => 0,
        ], array_map(intval(...), $scores));
    }

    public function testBatchLimitAndMaxCompanies(): void
    {
        $this->createStructure();

        $runs = [
            [['--batch-limit' => 3], 7],
            [['--batch-limit' => 3, '--max-companies' => 5], 5],
            [['--batch-limit' => 3, '--max-companies' => 5], 2], // continues with the remaining companies
            [['--max-companies' => 6], 6],
        ];

        foreach ($runs as [$options, $processed]) {
            $commandTester = $this->testSymfonyCommand('leuchtfeuer:abm:points-update', $options);
            $this->assertStringContainsString("Company scores recalculated: {$processed}", $commandTester->getDisplay());
        }
    }

    /**
     * @return Company[]
     */
    private function createStructure(): array
    {
        $companies = [];
        foreach (['I' => 10, 'II' => 20, 'III' => null, 'IV' => 30, 'V' => null, 'VI' => null, 'VII' => null] as $name => $score) {
            $company = new Company();
            $company->setName('Company '.$name);
            $company->setScore($score);
            $this->em->persist($company);
            $companies[$name] = $company;
        }
        $this->em->flush();

        $points   = [5, 15, 10, 0, 10, 20];
        $contacts = [];
        foreach ($points as $index => $value) {
            $contact = $this->createContact("example{$index}@example.com");
            $contact->setPoints($value);
            $this->em->persist($contact);
            $contacts[] = $contact;
        }
        $this->em->flush();

        $memberships = [
            'I'   => [0, 1],
            'II'  => [2],
            'IV'  => [3],
            'V'   => [4, 5],
            'VI'  => [3, 4],
            'VII' => [3],
        ];
        foreach ($memberships as $name => $indexes) {
            foreach ($indexes as $index) {
                $this->createCompanyLead($companies[$name], $contacts[$index]);
            }
        }

        return $companies;
    }
}
