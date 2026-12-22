<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Tests\Functional\Model;

use Mautic\CoreBundle\Entity\AuditLog;
use Mautic\CoreBundle\Test\MauticMysqlTestCase;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\CompanyTrigger;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Model\CompanyTriggerModel;

final class CompanyTriggerModelFunctionalTest extends MauticMysqlTestCase
{
    public function testSaveAndDeleteWriteAuditLog(): void
    {
        $model   = self::getContainer()->get(CompanyTriggerModel::class);
        $trigger = new CompanyTrigger();
        $trigger->setName('Test Trigger');
        $trigger->setPoints(10);

        $model->saveEntity($trigger);
        $trigger->setName('Updated Trigger Name');
        $model->saveEntity($trigger);
        $model->deleteEntity($trigger);

        $logs = $this->em->getRepository(AuditLog::class)->findBy(['object' => 'company_point_trigger'], ['id' => 'ASC']);
        $this->assertSame(['added', 'updated', 'deleted'], array_map(static fn (AuditLog $log): string => $log->getAction(), $logs));
        $this->assertStringContainsString('Test Trigger', (string) json_encode($logs[0]->getDetails()));
        $this->assertSame(['Test Trigger', 'Updated Trigger Name'], $logs[1]->getDetails()['name']);
    }
}
