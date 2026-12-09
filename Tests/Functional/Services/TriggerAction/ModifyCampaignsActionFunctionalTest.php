<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Tests\Functional\Services\TriggerAction;

use Mautic\CampaignBundle\Entity\Campaign;
use Mautic\CampaignBundle\Entity\Lead as CampaignMember;
use Mautic\CampaignBundle\Tests\Functional\Fixtures\FixtureHelper as CampaignFixtureHelper;
use Mautic\CoreBundle\Test\MauticMysqlTestCase;
use Mautic\LeadBundle\Entity\Company;
use Mautic\LeadBundle\Entity\Lead;
use Mautic\LeadBundle\Model\CompanyModel;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\CompaniesPlaceholderLeads;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\CompanyTrigger;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Services\TriggerAction\ModifyCampaignsAction;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Tests\Functional\CompanyPointsTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;

final class ModifyCampaignsActionFunctionalTest extends MauticMysqlTestCase
{
    use CompanyPointsTestTrait;

    protected $useCleanupRollback = false;

    private CampaignFixtureHelper $campaignFixtureHelper;

    protected function setUp(): void
    {
        parent::setUp();
        $this->publishAbmIntegration();
        $this->campaignFixtureHelper = new CampaignFixtureHelper($this->em);
    }

    /**
     * @return \Iterator<string, array{string, array<string>}>
     */
    public static function triggerContactsProvider(): \Iterator
    {
        yield ModifyCampaignsAction::YOUNGEST_CONTACT => [ModifyCampaignsAction::YOUNGEST_CONTACT, ['youngest-unknown']];
        yield ModifyCampaignsAction::YOUNGEST_KNOWN_CONTACT => [ModifyCampaignsAction::YOUNGEST_KNOWN_CONTACT, ['youngest-known']];
        yield ModifyCampaignsAction::OLDEST_CONTACT => [ModifyCampaignsAction::OLDEST_CONTACT, ['oldest-unknown']];
        yield ModifyCampaignsAction::OLDEST_KNOWN_CONTACT => [ModifyCampaignsAction::OLDEST_KNOWN_CONTACT, ['oldest-known']];
        yield ModifyCampaignsAction::MOST_RECENT_ACTIVITY_CONTACT => [ModifyCampaignsAction::MOST_RECENT_ACTIVITY_CONTACT, ['most-recent-unknown']];
        yield ModifyCampaignsAction::MOST_RECENT_ACTIVITY_KNOWN_CONTACT => [ModifyCampaignsAction::MOST_RECENT_ACTIVITY_KNOWN_CONTACT, ['most-recent-known']];
        yield ModifyCampaignsAction::ALL_CONTACTS_WITH_RECENT_ACTIVITY => [ModifyCampaignsAction::ALL_CONTACTS_WITH_RECENT_ACTIVITY, ['youngest-unknown', 'youngest-known', 'oldest-known', 'most-recent-unknown', 'most-recent-known']];
        yield ModifyCampaignsAction::ALL_KNOWN_CONTACTS_WITH_RECENT_ACTIVITY => [ModifyCampaignsAction::ALL_KNOWN_CONTACTS_WITH_RECENT_ACTIVITY, ['youngest-known', 'oldest-known', 'most-recent-known']];
        yield ModifyCampaignsAction::ALL_CONTACTS => [ModifyCampaignsAction::ALL_CONTACTS, ['youngest-unknown', 'youngest-known', 'oldest-unknown', 'oldest-known', 'most-recent-unknown', 'most-recent-known']];
        yield ModifyCampaignsAction::ALL_KNOWN_CONTACTS => [ModifyCampaignsAction::ALL_KNOWN_CONTACTS, ['youngest-known', 'oldest-known', 'most-recent-known']];
    }

    /**
     * @param string[] $expectedMembers
     */
    #[DataProvider('triggerContactsProvider')]
    public function testAddToCampaign(string $triggerContacts, array $expectedMembers): void
    {
        $contacts = $this->createMembers($this->createCompany('abc'));
        $campaign = $this->createCampaign();
        $this->createCampaignsAction($triggerContacts, add: [$campaign]);

        $this->emulateActivity('email_link_clicked', $contacts['most-recent-known']);

        $this->assertEqualsCanonicalizing($this->getIds($contacts, $expectedMembers), array_keys($this->getCampaignMembers($campaign)));
    }

    /**
     * @param string[] $expectedRemoved
     */
    #[DataProvider('triggerContactsProvider')]
    public function testRemoveFromCampaign(string $triggerContacts, array $expectedRemoved): void
    {
        $contacts = $this->createMembers($this->createCompany('abc'));
        $campaign = $this->createCampaign();
        foreach ($contacts as $contact) {
            $this->campaignFixtureHelper->addContactToCampaign($contact, $campaign);
        }
        $this->em->flush();
        $this->createCampaignsAction($triggerContacts, remove: [$campaign]);

        $this->emulateActivity('email_link_clicked', $contacts['most-recent-known']);

        $expectedIds = $this->getIds($contacts, $expectedRemoved);
        foreach ($this->getCampaignMembers($campaign) as $contactId => $member) {
            $this->assertSame(in_array($contactId, $expectedIds, true), $member->getManuallyRemoved(), "Contact {$contactId}");
        }
    }

    public function testAddToOrRestartCampaign(): void
    {
        $contacts = $this->createMembers($this->createCompany('abc'));
        $campaign = $this->createCampaign();
        $campaign->setAllowRestart(true);
        $alreadyMembers = [$contacts['most-recent-known'], $contacts['youngest-known']];
        foreach ($alreadyMembers as $contact) {
            $this->campaignFixtureHelper->addContactToCampaign($contact, $campaign);
        }
        $this->em->flush();
        $this->createCampaignsAction(ModifyCampaignsAction::ALL_CONTACTS, restart: [$campaign]);

        $this->emulateActivity('email_link_clicked', $contacts['most-recent-known']);

        $members        = $this->getCampaignMembers($campaign);
        $restartedIds   = array_map(static fn (Lead $contact): int => $contact->getId(), $alreadyMembers);
        $this->assertCount(count($contacts), $members);
        foreach ($members as $contactId => $member) {
            $this->assertTrue($member->getManuallyAdded());
            $this->assertFalse($member->getManuallyRemoved());
            if (in_array($contactId, $restartedIds, true)) {
                $this->assertSame(2, $member->getRotation());
            }
        }
    }

    public function testAddPlaceholderContactToCampaign(): void
    {
        $company = new Company();
        $company->setName('abc');
        $company->setEmail('a@a.com');
        self::getContainer()->get(CompanyModel::class)->saveEntity($company);
        $contacts = $this->createMembers($company);
        $campaign = $this->createCampaign();
        $this->createCampaignsAction(ModifyCampaignsAction::PLACEHOLDER_CONTACT, add: [$campaign]);

        $this->emulateActivity('email_link_clicked', $contacts['most-recent-known']);

        $placeholder = $this->em->getRepository(CompaniesPlaceholderLeads::class)->findOneBy(['company' => $company->getId()]);
        $this->assertInstanceOf(CompaniesPlaceholderLeads::class, $placeholder);
        $this->assertSame([$placeholder->getLead()->getId()], array_keys($this->getCampaignMembers($campaign)));
    }

    /**
     * @return array<string, Lead>
     */
    private function createMembers(Company $company): array
    {
        $recent = new \DateTime('-1 hour');

        return [
            'youngest-unknown'    => $this->createMember($company, false, new \DateTime('-1 hour'), $recent),
            'youngest-known'      => $this->createMember($company, true, new \DateTime('-2 hours'), $recent),
            'oldest-unknown'      => $this->createMember($company, false, new \DateTime('-31 days'), new \DateTime('-31 days')),
            'oldest-known'        => $this->createMember($company, true, new \DateTime('-9 days'), $recent),
            'most-recent-unknown' => $this->createMember($company, false, new \DateTime('-5 days'), new \DateTime('+30 minutes')),
            'most-recent-known'   => $this->createMember($company, true, new \DateTime('-5 days'), new \DateTime()),
        ];
    }

    private function createMember(Company $company, bool $known, \DateTime $dateAdded, \DateTime $lastActive): Lead
    {
        $contact = new Lead();
        $contact->setDateAdded($dateAdded);
        $contact->setLastActive($lastActive);
        if ($known) {
            $contact->setEmail(uniqid('known', true).'@abc.com');
            $contact->setDateIdentified($dateAdded);
        }
        $this->em->persist($contact);
        $this->em->flush();
        $this->createCompanyLead($company, $contact);

        return $contact;
    }

    private function createCampaign(): Campaign
    {
        $campaign = $this->campaignFixtureHelper->createCampaign('Company trigger campaign');
        $this->campaignFixtureHelper->createCampaignWithScheduledEvent($campaign, 0, 'i');

        return $campaign;
    }

    /**
     * @param Campaign[] $add
     * @param Campaign[] $remove
     * @param Campaign[] $restart
     */
    private function createCampaignsAction(string $triggerContacts, array $add = [], array $remove = [], array $restart = []): void
    {
        $ids     = static fn (array $campaigns): array => array_map(static fn (Campaign $campaign): ?int => $campaign->getId(), $campaigns);
        $trigger = $this->createTrigger(CompanyTrigger::TYPE_MEMBER_ACTIVITY, CompanyTrigger::ACTIVITY_EVERY_OF_A_CONTACT);
        $this->createTriggerEvent($trigger, 'companypoints.modifycampaigns', [
            'triggerContacts'        => $triggerContacts,
            'addToCampaign'          => $ids($add),
            'removeFromCampaign'     => $ids($remove),
            'restartOrAddToCampaign' => $ids($restart),
        ]);
    }

    /**
     * @return array<int, CampaignMember> keyed by contact ID
     */
    private function getCampaignMembers(Campaign $campaign): array
    {
        $this->em->clear();

        $members = [];
        foreach ($this->em->getRepository(CampaignMember::class)->findBy(['campaign' => $campaign->getId()]) as $member) {
            $members[(int) $member->getLead()->getId()] = $member;
        }

        return $members;
    }

    /**
     * @param array<string, Lead> $contacts
     * @param string[]            $keys
     *
     * @return int[]
     */
    private function getIds(array $contacts, array $keys): array
    {
        return array_map(static fn (string $key): int => (int) $contacts[$key]->getId(), $keys);
    }
}
