<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Tests\Functional\Command;

use Mautic\CoreBundle\Test\MauticMysqlTestCase;
use Mautic\LeadBundle\Entity\Company;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\CompanySegment;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\CompanyTrigger;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Tests\Functional\CompanyPointsTestTrait;

final class RecalculateCompanyScoresCommandPointTriggerTest extends MauticMysqlTestCase
{
    use CompanyPointsTestTrait;

    protected $useCleanupRollback = false;

    private CompanySegment $targetSegment;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->publishAbmIntegration();
        $this->targetSegment = $this->createCompanySegment('Target', 'target');
        $this->company       = $this->createCompany('Test Inc.');

        $contact = $this->createContact('jj@example.com', null, $this->company);
        $contact->setPoints(5);
        $this->em->persist($contact);
        $this->em->flush();
    }

    public function testCompanyFulfillsCompanySegmentFilter(): void
    {
        $filterSegment = $this->createCompanySegment('Filter', 'filter');
        $this->addCompanyToCompanySegment($this->company, $filterSegment);
        $trigger = $this->createTrigger(CompanyTrigger::TYPE_POINTS, null, ['operator' => 'in', 'segments' => [(int) $filterSegment->getId()]]);
        $this->createCompanySegmentsAction($trigger, [$this->targetSegment]);

        $this->testSymfonyCommand('leuchtfeuer:abm:points-update');

        $this->assertCompanyInSegment(true, $this->company, $this->targetSegment);
    }

    public function testCompanyDoesNotFulfillCompanySegmentFilter(): void
    {
        $filterSegment = $this->createCompanySegment('Filter', 'filter');
        $trigger       = $this->createTrigger(CompanyTrigger::TYPE_POINTS, null, ['operator' => 'in', 'segments' => [(int) $filterSegment->getId()]]);
        $this->createCompanySegmentsAction($trigger, [$this->targetSegment]);

        $this->testSymfonyCommand('leuchtfeuer:abm:points-update');

        $this->assertCompanyInSegment(false, $this->company, $this->targetSegment);
    }

    public function testModifyCompanySegmentsActionRemovesCompany(): void
    {
        $this->addCompanyToCompanySegment($this->company, $this->targetSegment);
        $trigger = $this->createTrigger(CompanyTrigger::TYPE_POINTS);
        $this->createCompanySegmentsAction($trigger, [], [$this->targetSegment]);

        $this->testSymfonyCommand('leuchtfeuer:abm:points-update');

        $this->assertCompanyInSegment(false, $this->company, $this->targetSegment);
    }
}
