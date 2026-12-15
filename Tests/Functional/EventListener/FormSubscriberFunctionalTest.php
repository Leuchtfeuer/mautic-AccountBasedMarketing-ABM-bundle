<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Tests\Functional\EventListener;

use Mautic\CoreBundle\Test\MauticMysqlTestCase;
use Mautic\FormBundle\Entity\Form;
use Mautic\LeadBundle\Entity\Company;
use Mautic\LeadBundle\Entity\Lead;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\EventListener\FormSubscriber;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Tests\Functional\CreateCompanySegmentTestEntitiesTrait;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

final class FormSubscriberFunctionalTest extends MauticMysqlTestCase
{
    use CreateCompanySegmentTestEntitiesTrait;

    // Creating a form creates its results table, and the DDL commits the test transaction.
    protected $useCleanupRollback = false;

    private Form $form;

    protected function setUp(): void
    {
        parent::setUp();
        $this->publishAbmIntegration();
        $this->form = $this->createFormWithCompanyAction();
    }

    public function testCreatesCompanyFromEmailDomainWhenNothingMatches(): void
    {
        $this->submitForm('jane@acme.com');

        $company = $this->em->getRepository(Company::class)->findOneBy(['name' => 'acme.com']);
        $this->assertInstanceOf(Company::class, $company);
        $this->assertSame('https://acme.com', $company->getWebsite());
        $this->assertSame([$company->getId()], $this->getCompanyIdsOfContact('jane@acme.com'));
    }

    public function testConnectsToCompanyWithMatchingWebsite(): void
    {
        $company = $this->createCompany('Acme Inc', 'http://www.acme.com/');

        $this->submitForm('jane@acme.com');

        $this->assertSame([$company->getId()], $this->getCompanyIdsOfContact('jane@acme.com'));
        $this->assertSame(1, $this->em->getRepository(Company::class)->count([]));
    }

    public function testConnectsToSecondaryCompanyOfContactWithSameEmailDomain(): void
    {
        $company = $this->createCompany('Acme Inc', null);
        $this->createCompanyLead($company, $this->createContact('john@acme.com'), false);

        $this->submitForm('jane@acme.com');

        $this->assertSame([$company->getId()], $this->getCompanyIdsOfContact('jane@acme.com'));
        $this->assertSame(1, $this->em->getRepository(Company::class)->count([]));
    }

    public function testPrefersPrimaryCompanyOfContactsWithSameEmailDomain(): void
    {
        $primaryCompany   = $this->createCompany('Acme Inc', null);
        $secondaryCompany = $this->createCompany('Agency Inc', null);
        $this->createCompanyLead($primaryCompany, $this->createContact('john@acme.com'));
        $this->createCompanyLead($secondaryCompany, $this->createContact('max@acme.com'), false);
        $this->createCompanyLead($secondaryCompany, $this->createContact('eva@acme.com'), false);

        $this->submitForm('jane@acme.com');

        $this->assertSame([$primaryCompany->getId()], $this->getCompanyIdsOfContact('jane@acme.com'));
    }

    public function testConnectsToCompanyOfFloodlightParentDomain(): void
    {
        $connection = $this->em->getConnection();
        if (!$connection->createSchemaManager()->tablesExist([MAUTIC_TABLE_PREFIX.'f4b_company_domains'])) {
            $this->markTestSkipped('Floodlight B2B plugin is not installed.');
        }

        $company = $this->createCompany('Acme Inc', null);
        $connection->insert(MAUTIC_TABLE_PREFIX.'f4b_company_domains', [
            'domain'            => 'acme.com',
            'company_id'        => $company->getId(),
            'is_primary_domain' => 1,
            'date_added'        => '2026-01-01 00:00:00',
            'date_modified'     => '2026-01-01 00:00:00',
        ]);

        $this->submitForm('jane@mail.acme.com');

        $this->assertSame([$company->getId()], $this->getCompanyIdsOfContact('jane@mail.acme.com'));
    }

    public function testKeepsExistingCompanyOfContact(): void
    {
        $company = $this->createCompany('Other Inc', null);
        $contact = new Lead();
        $contact->setEmail('jane@acme.com');
        $this->em->persist($contact);
        $this->em->flush();
        $this->createCompanyLead($company, $contact);

        $this->submitForm('jane@acme.com');

        $this->assertSame([$company->getId()], $this->getCompanyIdsOfContact('jane@acme.com'));
        $this->assertSame(1, $this->em->getRepository(Company::class)->count([]));
    }

    public function testIgnoresSoftDeletedCompanyOfContact(): void
    {
        $deletedCompany = $this->createCompany('Other Inc', null);
        $this->em->getConnection()->update(MAUTIC_TABLE_PREFIX.'companies', ['deleted' => '2026-01-01 00:00:00'], ['id' => $deletedCompany->getId()]);
        $this->createCompanyLead($deletedCompany, $this->createContact('jane@acme.com'));

        $this->submitForm('jane@acme.com');

        $newCompany = $this->em->getRepository(Company::class)->findOneBy(['name' => 'acme.com']);
        $this->assertInstanceOf(Company::class, $newCompany);
        $this->assertContains($newCompany->getId(), $this->getCompanyIdsOfContact('jane@acme.com'));
    }

    public function testIgnoresFreemailDomain(): void
    {
        $this->submitForm('jane@gmail.com');

        $this->assertSame([], $this->getCompanyIdsOfContact('jane@gmail.com'));
        $this->assertSame(0, $this->em->getRepository(Company::class)->count([]));
    }

    public function testDoesNothingWhenPluginIsUnpublished(): void
    {
        $this->publishAbmIntegration(false);

        $this->submitForm('jane@acme.com');

        $this->assertSame(0, $this->em->getRepository(Company::class)->count([]));
    }

    private function createFormWithCompanyAction(): Form
    {
        $this->client->request(Request::METHOD_POST, '/api/forms/new', [
            'name'        => 'Company by email domain',
            'formType'    => 'standalone',
            'isPublished' => true,
            'postAction'  => 'return',
            'fields'      => [
                [
                    'label'        => 'Email',
                    'type'         => 'email',
                    'alias'        => 'email',
                    'mappedField'  => 'email',
                    'mappedObject' => 'contact',
                ],
                [
                    'label' => 'Submit',
                    'type'  => 'button',
                ],
            ],
            'actions' => [
                [
                    'name'       => 'Match or create company',
                    'type'       => FormSubscriber::ACTION_MATCH_OR_CREATE_COMPANY_BY_EMAIL_DOMAIN,
                    'order'      => 1,
                    'properties' => [],
                ],
            ],
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $formId = json_decode((string) $this->client->getResponse()->getContent(), true)['form']['id'];

        $form = $this->em->getRepository(Form::class)->find($formId);
        $this->assertInstanceOf(Form::class, $form);

        return $form;
    }

    private function submitForm(string $email): void
    {
        $crawler     = $this->client->request(Request::METHOD_GET, '/form/'.$this->form->getId());
        $formElement = $crawler->filter('form[id^=mauticform_]')->form();
        $formElement->setValues(['mauticform[email]' => $email]);
        $this->client->submit($formElement);
        $this->em->clear();
    }

    private function createCompany(string $name, ?string $website): Company
    {
        $company = new Company();
        $company->setName($name);
        $company->setWebsite($website);
        $this->em->persist($company);
        $this->em->flush();

        return $company;
    }

    private function createContact(string $email): Lead
    {
        $contact = new Lead();
        $contact->setEmail($email);
        $this->em->persist($contact);
        $this->em->flush();

        return $contact;
    }

    /**
     * @return array<int>
     */
    private function getCompanyIdsOfContact(string $email): array
    {
        $contact = $this->em->getRepository(Lead::class)->findOneBy(['email' => $email]);
        $this->assertInstanceOf(Lead::class, $contact);

        return array_map(intval(...), $this->em->getConnection()->createQueryBuilder()
            ->select('company_id')
            ->from(MAUTIC_TABLE_PREFIX.'companies_leads')
            ->where('lead_id = :leadId')
            ->setParameter('leadId', $contact->getId())
            ->executeQuery()
            ->fetchFirstColumn());
    }
}
