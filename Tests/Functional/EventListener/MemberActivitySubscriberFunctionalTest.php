<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Tests\Functional\EventListener;

use Mautic\CoreBundle\Test\MauticMysqlTestCase;
use Mautic\EmailBundle\Entity\Email;
use Mautic\LeadBundle\Entity\Company;
use Mautic\LeadBundle\Entity\LeadRepository;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\CompanySegment;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\CompanyTrigger;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Tests\Functional\CompanyPointsTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;

final class MemberActivitySubscriberFunctionalTest extends MauticMysqlTestCase
{
    use CompanyPointsTestTrait;

    protected $useCleanupRollback = false;

    private CompanySegment $targetSegment;

    protected function setUp(): void
    {
        parent::setUp();
        $this->publishAbmIntegration();
        $this->targetSegment = $this->createCompanySegment('Target', 'target');
    }

    /**
     * @return \Iterator<string, array{string}>
     */
    public static function activityProvider(): \Iterator
    {
        yield 'email link clicked' => ['email_link_clicked'];
        yield 'page visit' => ['page_visit'];
        yield 'form submit' => ['form_submit'];
        yield 'form submit with tracking' => ['form_submit_with_tracking'];
    }

    #[DataProvider('activityProvider')]
    public function testActivityOfKnownContactTriggers(string $activity): void
    {
        $this->createTargetSegmentTrigger(CompanyTrigger::ACTIVITY_EVERY_OF_KNOWN_CONTACT);
        $company = $this->createCompany('Test Inc.');
        $contact = $this->createContact('jj@example.com', new \DateTime('-1 day'), $company);

        $this->emulateActivity($activity, $contact);

        $this->assertCompanyInSegment(true, $company, $this->targetSegment);
    }

    #[DataProvider('activityProvider')]
    public function testFirstEverActivityIsNotTriggeredWhenActiveMembersExist(string $activity): void
    {
        $this->createTargetSegmentTrigger(CompanyTrigger::ACTIVITY_FIRST_EVER);
        $company = $this->createCompany('Active Inc.');
        $this->createContact('already.active@example.com', new \DateTime('-2 days'), $company, new \DateTime('-10 days'));
        $contact = $this->createContact('new.contact@example.com', null, $company);

        $this->emulateActivity($activity, $contact);

        $this->assertCompanyInSegment(false, $company, $this->targetSegment);
    }

    #[DataProvider('activityProvider')]
    public function testFirstEverActivityIsTriggeredWhenOtherMemberIsInactive(string $activity): void
    {
        $this->createTargetSegmentTrigger(CompanyTrigger::ACTIVITY_FIRST_EVER);
        $company = $this->createCompany('Inactive Inc.');
        $this->createContact('already.inactive@example.com', null, $company, new \DateTime('-10 days'));
        $contact = $this->createContact('new.contact@example.com', null, $company);

        $this->emulateActivity($activity, $contact);

        $this->assertCompanyInSegment(true, $company, $this->targetSegment);
    }

    #[DataProvider('activityProvider')]
    public function testFirstActivityWithin30DaysIsTriggeredWhenLastActivityWasLongAgo(string $activity): void
    {
        $this->createTargetSegmentTrigger(CompanyTrigger::ACTIVITY_FIRST_WITHIN_30_DAYS);
        $company = $this->createCompany('Old Activity Inc.');
        $this->createContact('old.contact@example.com', new \DateTime('-35 days'), $company, new \DateTime('-40 days'));
        $contact = $this->createContact('new.contact@example.com', null, $company);

        $this->emulateActivity($activity, $contact);

        $this->assertCompanyInSegment(true, $company, $this->targetSegment);
    }

    #[DataProvider('activityProvider')]
    public function testFirstActivityWithin30DaysIsNotTriggeredWhenRecentActivityExists(string $activity): void
    {
        $this->createTargetSegmentTrigger(CompanyTrigger::ACTIVITY_FIRST_WITHIN_30_DAYS);
        $company = $this->createCompany('Recent Activity Inc.');
        $this->createContact('recent.contact@example.com', new \DateTime('-15 days'), $company, new \DateTime('-20 days'));
        $contact = $this->createContact('new.contact@example.com', null, $company);

        $this->emulateActivity($activity, $contact);

        $this->assertCompanyInSegment(false, $company, $this->targetSegment);
    }

    #[DataProvider('activityProvider')]
    public function testFirstActivityOfNewContactTriggers(string $activity): void
    {
        $this->createTargetSegmentTrigger(CompanyTrigger::ACTIVITY_FIRST_OF_NEW_CONTACT);
        $company = $this->createCompany('Newbie Inc.');
        $this->createContact('old.timer@example.com', null, $company, new \DateTime('-10 days'));
        $contact = $this->createContact('new.kid@example.com', null, $company);

        $this->emulateActivity($activity, $contact);

        $this->assertCompanyInSegment(true, $company, $this->targetSegment);
    }

    public function testActivityUsesStoredLastActiveWhenEntityHasNewOne(): void
    {
        $this->createTargetSegmentTrigger(CompanyTrigger::ACTIVITY_FIRST_OF_NEW_CONTACT);
        $company = $this->createCompany('Pending Inc.');
        $contact = $this->createContact('pending@example.com', null, $company);

        $contact->setLastActive(new \DateTime());
        self::getContainer()->get(LeadRepository::class)->updateLastActive($contact->getId());

        $this->assertCompanyInSegment(true, $company, $this->targetSegment);
    }

    public function testFirstActivityOfNewContactDoesNotTriggerForOldContact(): void
    {
        $this->createTargetSegmentTrigger(CompanyTrigger::ACTIVITY_FIRST_OF_NEW_CONTACT);
        $company = $this->createCompany('Established Inc.');
        $contact = $this->createContact('old.hand@example.com', new \DateTime('-10 days'), $company, new \DateTime('-20 days'));

        $this->emulateActivity('email_link_clicked', $contact);

        $this->assertCompanyInSegment(false, $company, $this->targetSegment);
    }

    public function testTriggerIsNotExecutedTwiceOnNextActivity(): void
    {
        $email = new Email();
        $email->setName('Test Email');
        $email->setSubject('Test Email');
        $email->setCustomHtml('A test email');
        $email->setEmailType('template');
        $email->setIsPublished(true);
        $this->em->persist($email);
        $this->em->flush();

        $trigger = $this->createTrigger(CompanyTrigger::TYPE_MEMBER_ACTIVITY, CompanyTrigger::ACTIVITY_EVERY_OF_KNOWN_CONTACT);
        $this->createTriggerEvent($trigger, 'companytags.sendemails', [
            'email_to_owner' => true,
            'to'             => 'admin@example.com',
            'cc'             => '',
            'email'          => $email->getId(),
        ]);
        $contact = $this->createContact('john.doe@test.com', new \DateTime('-1 day'), $this->createCompany('Acme Corp'));

        $this->emulateActivity('page_visit', $contact);
        $this->assertCount(1, $this->getMailerMessagesByToAddress('admin@example.com'));

        $this->emulateActivity('page_visit', $contact);
        $this->assertCount(1, $this->getMailerMessagesByToAddress('admin@example.com'));
    }

    public function testNewContactAndCompanyFromForm(): void
    {
        $this->createTargetSegmentTrigger(CompanyTrigger::ACTIVITY_FIRST_EVER);

        $this->logoutUser();
        $this->submitForm($this->createFormWithCompany(), [
            'mauticform[email]'   => 'test@example.com',
            'mauticform[company]' => 'Test Company',
        ]);

        $company = $this->em->getRepository(Company::class)->findOneBy(['name' => 'Test Company']);
        $this->assertInstanceOf(Company::class, $company);
        $this->assertCompanyInSegment(true, $company, $this->targetSegment);
    }

    public function testActivityOfAnonymousContact(): void
    {
        $this->createTargetSegmentTrigger(CompanyTrigger::ACTIVITY_EVERY_OF_A_CONTACT);
        $knownOnlySegment = $this->createCompanySegment('Known only', 'known-only');
        $knownTrigger     = $this->createTrigger(CompanyTrigger::TYPE_MEMBER_ACTIVITY, CompanyTrigger::ACTIVITY_EVERY_OF_KNOWN_CONTACT);
        $this->createCompanySegmentsAction($knownTrigger, [$knownOnlySegment]);
        $company = $this->createCompany('Test Inc.');
        $contact = $this->createContact(null, new \DateTime('-1 day'), $company, new \DateTime('-1 day'));

        $this->emulateActivity('page_visit', $contact);

        $this->assertCompanyInSegment(true, $company, $this->targetSegment);
        $this->assertCompanyInSegment(false, $company, $knownOnlySegment);
    }

    public function testEventsTriggeredOnlyForPrimaryCompany(): void
    {
        $this->createTargetSegmentTrigger(CompanyTrigger::ACTIVITY_EVERY_OF_KNOWN_CONTACT);
        $primaryCompany   = $this->createCompany('Primary Inc.');
        $secondaryCompany = $this->createCompany('Secondary Ltd.');
        $contact          = $this->createContact('multicompany@example.com', new \DateTime('-1 day'), $primaryCompany);
        $this->createCompanyLead($secondaryCompany, $contact, false);

        $this->emulateActivity('page_visit', $contact);

        $this->assertCompanyInSegment(true, $primaryCompany, $this->targetSegment);
        $this->assertCompanyInSegment(false, $secondaryCompany, $this->targetSegment);
    }

    public function testCompanyFulfillsCompanySegmentFilter(): void
    {
        $filterSegment = $this->createCompanySegment('Filter', 'filter');
        $company       = $this->createCompany('Test Inc.');
        $this->addCompanyToCompanySegment($company, $filterSegment);
        $this->createTargetSegmentTrigger(CompanyTrigger::ACTIVITY_EVERY_OF_KNOWN_CONTACT, ['operator' => 'in', 'segments' => [(int) $filterSegment->getId()]]);
        $contact = $this->createContact('jj@example.com', null, $company);

        $this->emulateActivity('email_link_clicked', $contact);

        $this->assertCompanyInSegment(true, $company, $this->targetSegment);
    }

    public function testCompanyDoesNotFulfillCompanySegmentFilter(): void
    {
        $filterSegment = $this->createCompanySegment('Filter', 'filter');
        $company       = $this->createCompany('Test Inc.');
        $this->createTargetSegmentTrigger(CompanyTrigger::ACTIVITY_EVERY_OF_KNOWN_CONTACT, ['operator' => 'in', 'segments' => [(int) $filterSegment->getId()]]);
        $contact = $this->createContact('jj@example.com', null, $company);

        $this->emulateActivity('email_link_clicked', $contact);

        $this->assertCompanyInSegment(false, $company, $this->targetSegment);
    }

    public function testModifyCompanySegmentsActionRemovesCompany(): void
    {
        $company = $this->createCompany('Test Inc.');
        $this->addCompanyToCompanySegment($company, $this->targetSegment);
        $trigger = $this->createTrigger(CompanyTrigger::TYPE_MEMBER_ACTIVITY, CompanyTrigger::ACTIVITY_EVERY_OF_KNOWN_CONTACT);
        $this->createCompanySegmentsAction($trigger, [], [$this->targetSegment]);
        $contact = $this->createContact('test@example.com', new \DateTime('-1 day'), $company);

        $this->emulateActivity('page_visit', $contact);

        $this->assertCompanyInSegment(false, $company, $this->targetSegment);
    }

    /**
     * @param array{operator?: string, segments?: array<int>} $filter
     */
    private function createTargetSegmentTrigger(string $memberActivity, array $filter = []): void
    {
        $trigger = $this->createTrigger(CompanyTrigger::TYPE_MEMBER_ACTIVITY, $memberActivity, $filter);
        $this->createCompanySegmentsAction($trigger, [$this->targetSegment]);
    }
}
