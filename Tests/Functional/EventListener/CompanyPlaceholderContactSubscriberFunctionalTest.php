<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Tests\Functional\EventListener;

use Mautic\CoreBundle\Test\MauticMysqlTestCase;
use Mautic\LeadBundle\Entity\Company;
use Mautic\LeadBundle\Entity\CompanyLead;
use Mautic\LeadBundle\Entity\CompanyLeadRepository;
use Mautic\LeadBundle\Entity\Lead;
use Mautic\LeadBundle\Model\CompanyModel;
use Mautic\LeadBundle\Model\LeadModel;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\CompaniesPlaceholderLeads;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Tests\Functional\CreateCompanySegmentTestEntitiesTrait;

final class CompanyPlaceholderContactSubscriberFunctionalTest extends MauticMysqlTestCase
{
    use CreateCompanySegmentTestEntitiesTrait;

    protected function setUp(): void
    {
        parent::setUp();
        $this->publishAbmIntegration();
    }

    public function testCreateNewCompanyWithNewPlaceholderLeadAndUpdateCompany(): void
    {
        $company = $this->createCompany();
        $leads   = $this->em->getRepository(Lead::class)->findAll();
        $this->assertCount(1, $leads);
        $this->assertFieldsSetCorrectlyForPlaceholderLead($leads[0], 'a@a.com');
        $this->assertCorrectCompanyPlaceholderEntryExists($company, $leads[0]);
        $this->assertLeadAddedToCompany($company, $leads[0]);

        $company->setEmail('b@b.com');
        $company->addUpdatedField('companyfax', '1111111111');
        $this->getCompanyModel()->saveEntity($company);

        $leads = $this->em->getRepository(Lead::class)->findAll();
        $this->assertCount(1, $leads);
        $this->assertFieldsSetCorrectlyForPlaceholderLead($leads[0], 'b@b.com', '1111111111');
        $this->assertCorrectCompanyPlaceholderEntryExists($company, $leads[0]);
    }

    public function testContactWithSameEmailAsPlaceholderContactAlreadyExists(): void
    {
        $this->createLead('a@a.com');
        $company = $this->createCompany();

        $leads = $this->em->getRepository(Lead::class)->findBy([], ['id' => 'ASC']);
        $this->assertCount(2, $leads);
        $this->assertFieldsSetCorrectlyForPlaceholderLead($leads[1], 'a+1@a.com');
        $this->assertCorrectCompanyPlaceholderEntryExists($company, $leads[1]);
        $this->assertLeadAddedToCompany($company, $leads[1]);

        $this->getCompanyModel()->saveEntity($company);

        $this->assertSame('a+1@a.com', $leads[1]->getEmail());
    }

    public function testPlaceholderEmailIsSuffixedUntilFree(): void
    {
        $this->createLead('a@a.com');
        $this->createCompany();
        $secondCompany = $this->createCompany();

        $this->getCompanyModel()->saveEntity($secondCompany);

        $emails = array_map(
            fn (Lead $lead): ?string => $lead->getEmail(),
            $this->em->getRepository(Lead::class)->findBy([], ['id' => 'ASC'])
        );
        $this->assertSame(['a@a.com', 'a+1@a.com', 'a+2@a.com'], $emails);
    }

    public function testPlaceholderLeadIsDeletedWithCompany(): void
    {
        $company = $this->createCompany();
        $this->assertCount(1, $this->em->getRepository(Lead::class)->findAll());

        $this->getCompanyModel()->deleteEntity($company);

        $this->assertCount(0, $this->em->getRepository(Lead::class)->findAll());
    }

    public function testNoPlaceholderLeadCreatedWhenFeatureIsDisabled(): void
    {
        $this->setCreatePlaceholderContactSetting(false);

        $this->createCompany();

        $this->assertCount(0, $this->em->getRepository(Lead::class)->findAll());
        $this->assertCount(0, $this->em->getRepository(CompaniesPlaceholderLeads::class)->findAll());
    }

    private function assertCorrectCompanyPlaceholderEntryExists(Company $company, Lead $lead): void
    {
        $entries = $this->em->getRepository(CompaniesPlaceholderLeads::class)->findAll();
        $this->assertCount(1, $entries);
        $this->assertSame($company->getId(), $entries[0]->getCompany()->getId());
        $this->assertSame($lead->getId(), $entries[0]->getLead()->getId());
    }

    private function assertFieldsSetCorrectlyForPlaceholderLead(Lead $lead, string $email, string $fax = '0987654321'): void
    {
        $this->assertSame('abc', $lead->getFirstname());
        $this->assertSame('[PLACEHOLDER]', $lead->getLastname());
        $this->assertSame($email, $lead->getEmail());
        $this->assertSame('1234567890', $lead->getPhone());
        $this->assertSame('Street 1', $lead->getAddress1());
        $this->assertSame('Street 2', $lead->getAddress2());
        $this->assertSame('City', $lead->getCity());
        $this->assertSame('12345', $lead->getZipcode());
        $this->assertSame($fax, $this->connection->fetchOne('SELECT fax FROM '.MAUTIC_TABLE_PREFIX.'leads WHERE id = ?', [$lead->getId()]));
    }

    private function assertLeadAddedToCompany(Company $company, Lead $lead): void
    {
        $companyLeadRepo = $this->em->getRepository(CompanyLead::class);
        $this->assertInstanceOf(CompanyLeadRepository::class, $companyLeadRepo);
        $leadIds = array_column($companyLeadRepo->getCompanyLeads($company->getId()), 'lead_id');
        $this->assertContains((string) $lead->getId(), $leadIds);
    }

    private function createCompany(): Company
    {
        $company = new Company();
        $company->setName('abc');
        $company->setEmail('a@a.com');
        $company->setPhone('1234567890');
        $company->setAddress1('Street 1');
        $company->setAddress2('Street 2');
        $company->setCity('City');
        $company->setZipcode('12345');
        $company->addUpdatedField('companyfax', '0987654321');
        $this->getCompanyModel()->saveEntity($company);

        return $company;
    }

    private function createLead(string $email): void
    {
        $lead = new Lead();
        $lead->setEmail($email);
        $leadModel = self::getContainer()->get(LeadModel::class);
        $this->assertInstanceOf(LeadModel::class, $leadModel);
        $leadModel->saveEntity($lead);
    }

    private function getCompanyModel(): CompanyModel
    {
        $companyModel = self::getContainer()->get(CompanyModel::class);
        $this->assertInstanceOf(CompanyModel::class, $companyModel);

        return $companyModel;
    }
}
