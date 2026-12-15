<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Tests\Functional;

use Mautic\EmailBundle\Entity\Email;
use Mautic\EmailBundle\Entity\Stat;
use Mautic\FormBundle\Entity\Field;
use Mautic\FormBundle\Entity\Form;
use Mautic\FormBundle\Model\FormModel;
use Mautic\LeadBundle\Entity\Company;
use Mautic\LeadBundle\Entity\Lead;
use Mautic\LeadBundle\Entity\LeadDevice;
use Mautic\PageBundle\Entity\Page;
use Mautic\PageBundle\Entity\Redirect;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\CompanySegment;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\CompanyTrigger;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\CompanyTriggerEvent;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\SegmentCompany;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Migrations\Version_7_1_0_4;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\HttpFoundation\Request;

trait CompanyPointsTestTrait
{
    use CreateCompanySegmentTestEntitiesTrait;

    /**
     * @param array{operator?: string, segments?: array<int>} $filter
     */
    private function createTrigger(string $type, ?string $memberActivity = null, array $filter = []): CompanyTrigger
    {
        $trigger = new CompanyTrigger();
        $trigger->setName('Trigger');
        $trigger->setType($type);
        $trigger->setMemberActivity($memberActivity);
        $trigger->setCompanySegmentMembershipFilter($filter);
        $trigger->setPoints(1);
        $trigger->setIsPublished(true);
        $this->em->persist($trigger);
        $this->em->flush();

        return $trigger;
    }

    /**
     * @param array<mixed> $properties
     */
    private function createTriggerEvent(CompanyTrigger $trigger, string $type, array $properties): CompanyTriggerEvent
    {
        $event = new CompanyTriggerEvent();
        $event->setTrigger($trigger);
        $event->setName('Action');
        $event->setType($type);
        $event->setProperties($properties);
        $event->setOrder(1);
        $this->em->persist($event);
        $this->em->flush();

        return $event;
    }

    /**
     * @param CompanySegment[] $addTo
     * @param CompanySegment[] $removeFrom
     */
    private function createCompanySegmentsAction(CompanyTrigger $trigger, array $addTo, array $removeFrom = []): CompanyTriggerEvent
    {
        $ids = static fn (array $segments): array => array_map(static fn (CompanySegment $segment): ?int => $segment->getId(), $segments);

        return $this->createTriggerEvent($trigger, 'companypoints.modifycompanysegments', [
            'addToLists'      => $ids($addTo),
            'removeFromLists' => $ids($removeFrom),
        ]);
    }

    private function createCompany(string $name, ?string $email = null): Company
    {
        $company = new Company();
        $company->setName($name);
        $company->setEmail($email);
        $this->em->persist($company);
        $this->em->flush();

        return $company;
    }

    private function createContact(?string $email, ?\DateTime $lastActive = null, ?Company $company = null, ?\DateTime $joined = null): Lead
    {
        $contact = new Lead();
        $contact->setEmail($email);
        $contact->setLastActive($lastActive);
        $this->em->persist($contact);
        $this->em->flush();

        if (null !== $company) {
            $this->createCompanyLead($company, $contact, true, $joined);
        }

        return $contact;
    }

    private function assertCompanyInSegment(bool $expected, Company $company, CompanySegment $segment): void
    {
        $this->em->clear();

        $memberships = $this->em->getRepository(SegmentCompany::class)->findBy([
            'company'         => $company->getId(),
            'companySegment'  => $segment->getId(),
            'manuallyRemoved' => false,
        ]);

        $this->assertCount($expected ? 1 : 0, $memberships);
    }

    /**
     * The activity of the contacts created so far counts as processed, like after the migration.
     */
    private function emulateActivity(string $method, Lead $contact): void
    {
        $migration = new Version_7_1_0_4($this->em, MAUTIC_TABLE_PREFIX);
        if ($migration->shouldExecute()) {
            $migration->execute();
        }

        $this->logoutUser();

        match ($method) {
            'email_link_clicked'        => $this->emulateEmailLinkClicked($contact),
            'page_visit'                => $this->emulatePageVisit($contact),
            'form_submit'               => $this->emulateFormSubmit($contact),
            'form_submit_with_tracking' => $this->emulateFormSubmitWithTracking($contact),
            default                     => throw new \InvalidArgumentException($method),
        };

        $this->assertFalse($this->client->getResponse()->isServerError());

        $this->processActivity();
    }

    private function processActivity(): void
    {
        $this->testSymfonyCommand('leuchtfeuer:abm:points-update');
    }

    private function emulateEmailLinkClicked(Lead $contact): void
    {
        $redirect = new Redirect();
        $redirect->setRedirectId(uniqid());
        $redirect->setUrl('https://mautic.org');
        $this->em->persist($redirect);

        $email = new Email();
        $email->setName('Click email');
        $email->setSubject('Click email');
        $email->setCustomHtml('Click here');
        $email->setEmailType('template');
        $email->setIsPublished(true);
        $this->em->persist($email);

        $stat = new Stat();
        $stat->setEmail($email);
        $stat->setEmailAddress((string) $contact->getEmail());
        $stat->setDateSent(new \DateTime());
        $stat->setLead($contact);
        $stat->setTrackingHash(uniqid('stat', true));
        $this->em->persist($stat);
        $this->em->flush();

        $ct = base64_encode(serialize([
            'source'  => ['email', $email->getId()],
            'email'   => $email->getId(),
            'stat'    => $stat->getTrackingHash(),
            'lead'    => $contact->getId(),
            'channel' => ['email' => $email->getId()],
        ]));

        $this->client->request(Request::METHOD_GET, "/r/{$redirect->getRedirectId()}?ct={$ct}");
    }

    private function emulatePageVisit(Lead $contact): void
    {
        $device = $this->createDevice($contact);

        $this->client->request(Request::METHOD_POST, '/mtc/event', [
            'page_url'         => 'https://example.com',
            'mautic_device_id' => $device->getTrackingId(),
        ]);
    }

    private function emulateFormSubmit(Lead $contact): void
    {
        $device = $this->createDevice($contact);
        $this->client->getCookieJar()->set(new Cookie('mautic_device_id', (string) $device->getTrackingId()));

        $this->submitForm($this->createFormWithCompany(), ['mauticform[email]' => $contact->getEmail()]);
    }

    /**
     * An anonymous visitor submits the email of the existing contact, so both contacts are merged.
     */
    private function emulateFormSubmitWithTracking(Lead $contact): void
    {
        $form = $this->createFormWithCompany();

        $page = new Page();
        $page->setTitle('LP');
        $page->setAlias('test-lp');
        $page->setIsPublished(true);
        $page->setCustomHtml('<html><body>{form='.$form->getId().'}</body></html>');
        $this->em->persist($page);
        $this->em->flush();

        $this->client->request(Request::METHOD_GET, '/test-lp');
        $this->client->enableReboot();
        $this->submitForm($form, ['mauticform[email]' => $contact->getEmail()]);
    }

    private function createDevice(Lead $contact): LeadDevice
    {
        $device = new LeadDevice();
        $device->setDateAdded(new \DateTime());
        $device->setTrackingId(uniqid('device_', true));
        $device->setLead($contact);
        $this->em->persist($device);
        $this->em->flush();

        return $device;
    }

    private function createFormWithCompany(): Form
    {
        $form = new Form();
        $form->setName('Test Form');
        $form->setAlias('testform');
        $form->setFormType('standalone');
        $form->setPostAction('return');
        $form->setIsPublished(true);

        $fields = [
            ['Email', 'email', 'email', 'contact', 'email'],
            ['Company', 'company', 'text', 'company', 'companyname'],
            ['Submit', 'submit', 'button', null, null],
        ];

        foreach ($fields as $order => [$label, $alias, $type, $mappedObject, $mappedField]) {
            $field = new Field();
            $field->setLabel($label);
            $field->setAlias($alias);
            $field->setType($type);
            $field->setMappedObject($mappedObject);
            $field->setMappedField($mappedField);
            $field->setForm($form);
            $form->addField($order, $field);
        }

        // The model creates the results table.
        self::getContainer()->get(FormModel::class)->saveEntity($form);

        return $form;
    }

    /**
     * @param array<string, string|null> $values
     */
    private function submitForm(Form $form, array $values): void
    {
        $crawler = $this->client->request(Request::METHOD_GET, "/form/{$form->getId()}");
        $this->client->submit($crawler->filter('form[id=mauticform_testform]')->form($values));
    }
}
