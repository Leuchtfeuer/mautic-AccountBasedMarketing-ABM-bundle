<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Tests\Functional\Controller;

use Mautic\CoreBundle\Test\MauticMysqlTestCase;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\CompanyTrigger;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Tests\Functional\CompanyPointsTestTrait;
use Symfony\Component\HttpFoundation\Request;

final class CompanyTriggerControllerTest extends MauticMysqlTestCase
{
    use CompanyPointsTestTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->publishAbmIntegration();
    }

    public function testMenuContainsTriggerLink(): void
    {
        $crawler = $this->client->request(Request::METHOD_GET, '/s/companies');

        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter('a[href="/s/company/points/triggers"]'));
    }

    public function testIndexAction(): void
    {
        $this->client->request(Request::METHOD_GET, '/s/company/points/triggers');

        $this->assertResponseIsSuccessful();
    }

    public function testNewAction(): void
    {
        $this->client->request(Request::METHOD_GET, '/s/company/points/triggers/new');

        $this->assertResponseIsSuccessful();
    }

    public function testEditActionShowsEvents(): void
    {
        $trigger = $this->createTrigger(CompanyTrigger::TYPE_POINTS);
        $event   = $this->createCompanySegmentsAction($trigger, [$this->createCompanySegment('Target', 'target')]);
        $event->setName('Event segments one');
        $event->setDescription('Description event segments one');
        $this->em->persist($event);
        $this->em->flush();
        $this->em->clear();

        $this->client->request(Request::METHOD_GET, '/s/company/points/triggers/edit/'.$trigger->getId());

        $this->assertResponseIsSuccessful();
        $content = (string) $this->client->getResponse()->getContent();
        $this->assertStringContainsString('Event segments one', $content);
        $this->assertStringContainsString('Description event segments one', $content);
    }
}
