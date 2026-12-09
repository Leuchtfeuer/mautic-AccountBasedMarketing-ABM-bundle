<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Services\TriggerAction;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\DBAL\Connection;
use Mautic\CampaignBundle\Entity\Campaign;
use Mautic\CampaignBundle\Entity\CampaignRepository;
use Mautic\CampaignBundle\Membership\MembershipManager;
use Mautic\LeadBundle\Entity\Company;
use Mautic\LeadBundle\Entity\Lead;
use Mautic\LeadBundle\Entity\LeadRepository;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\CompaniesPlaceholderLeadsRepository;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Form\Type\ModifyCompanyContactsCampaignType;

final readonly class ModifyCampaignsAction implements TriggerActionInterface
{
    public const YOUNGEST_CONTACT                        = 'youngest_contact';
    public const YOUNGEST_KNOWN_CONTACT                  = 'youngest_known_contact';
    public const OLDEST_CONTACT                          = 'oldest_contact';
    public const OLDEST_KNOWN_CONTACT                    = 'oldest_known_contact';
    public const MOST_RECENT_ACTIVITY_CONTACT            = 'contact_with_most_recent_activity';
    public const MOST_RECENT_ACTIVITY_KNOWN_CONTACT      = 'known_contact_with_most_recent_activity';
    public const ALL_CONTACTS_WITH_RECENT_ACTIVITY       = 'all_contacts_with_recent_activity';
    public const ALL_KNOWN_CONTACTS_WITH_RECENT_ACTIVITY = 'all_known_contacts_with_recent_activity';
    public const ALL_CONTACTS                            = 'all_contacts';
    public const ALL_KNOWN_CONTACTS                      = 'all_known_contacts';
    public const PLACEHOLDER_CONTACT                     = 'placeholder_contact';

    /**
     * Contact selection per rule: [order column (null = all contacts), direction, known only, active in the last 30 days only].
     */
    private const RULES = [
        self::YOUNGEST_CONTACT                        => ['date_added', 'DESC', false, false],
        self::YOUNGEST_KNOWN_CONTACT                  => ['date_added', 'DESC', true, false],
        self::OLDEST_CONTACT                          => ['date_added', 'ASC', false, false],
        self::OLDEST_KNOWN_CONTACT                    => ['date_added', 'ASC', true, false],
        self::MOST_RECENT_ACTIVITY_CONTACT            => ['last_active', 'DESC', false, false],
        self::MOST_RECENT_ACTIVITY_KNOWN_CONTACT      => ['last_active', 'DESC', true, false],
        self::ALL_CONTACTS_WITH_RECENT_ACTIVITY       => [null, null, false, true],
        self::ALL_KNOWN_CONTACTS_WITH_RECENT_ACTIVITY => [null, null, true, true],
        self::ALL_CONTACTS                            => [null, null, false, false],
        self::ALL_KNOWN_CONTACTS                      => [null, null, true, false],
    ];

    public function __construct(
        private Connection $connection,
        private LeadRepository $leadRepository,
        private CampaignRepository $campaignRepository,
        private MembershipManager $membershipManager,
        private CompaniesPlaceholderLeadsRepository $placeholderLeadsRepository,
    ) {
    }

    public function getKey(): string
    {
        return 'companypoints.modifycampaigns';
    }

    public function getLabel(): string
    {
        return 'mautic.company_points.action.modify_campaigns';
    }

    public function getFormType(): string
    {
        return ModifyCompanyContactsCampaignType::class;
    }

    public function execute(Company $company, array $properties): void
    {
        $contacts = $this->getContacts($company, (string) ($properties['triggerContacts'] ?? ''));
        if ([] === $contacts) {
            return;
        }

        // The membership manager changes the collection, so every call gets its own copy.
        foreach ($this->getCampaigns($properties['addToCampaign'] ?? []) as $campaign) {
            $this->membershipManager->addContacts(new ArrayCollection($contacts), $campaign);
        }

        foreach ($this->getCampaigns($properties['removeFromCampaign'] ?? []) as $campaign) {
            $this->membershipManager->removeContacts(new ArrayCollection($contacts), $campaign);
        }

        foreach ($this->getCampaigns($properties['restartOrAddToCampaign'] ?? []) as $campaign) {
            $this->membershipManager->removeContacts(new ArrayCollection($contacts), $campaign);
            $this->membershipManager->addContacts(new ArrayCollection($contacts), $campaign);
        }
    }

    /**
     * @return array<int, Lead> keyed by contact ID, as the membership manager expects
     */
    private function getContacts(Company $company, string $rule): array
    {
        if (self::PLACEHOLDER_CONTACT === $rule) {
            $placeholder = $this->placeholderLeadsRepository->getPlaceholderLeadOfCompany((int) $company->getId());

            return $placeholder ? [$placeholder->getId() => $placeholder] : [];
        }

        if (!isset(self::RULES[$rule])) {
            return [];
        }

        [$orderBy, $direction, $knownOnly, $recentOnly] = self::RULES[$rule];

        $qb = $this->connection->createQueryBuilder()
            ->select('l.id')
            ->from(MAUTIC_TABLE_PREFIX.'leads', 'l')
            ->join('l', MAUTIC_TABLE_PREFIX.'companies_leads', 'cl', 'cl.lead_id = l.id')
            ->where('cl.company_id = :companyId')
            ->setParameter('companyId', $company->getId());

        if ($knownOnly) {
            $qb->andWhere('l.date_identified IS NOT NULL');
        }

        if ($recentOnly) {
            $qb->andWhere('l.last_active >= :since')
                ->setParameter('since', (new \DateTimeImmutable('-30 days', new \DateTimeZone('UTC')))->format('Y-m-d H:i:s'));
        }

        if (null !== $orderBy) {
            $qb->orderBy('l.'.$orderBy, (string) $direction)
                ->setMaxResults(1);
        }

        $ids = $qb->executeQuery()->fetchFirstColumn();
        if ([] === $ids) {
            return [];
        }

        $contacts = [];
        foreach ($this->leadRepository->findBy(['id' => $ids]) as $contact) {
            $contacts[(int) $contact->getId()] = $contact;
        }

        return $contacts;
    }

    /**
     * @return Campaign[]
     */
    private function getCampaigns(mixed $ids): array
    {
        if (!is_array($ids) || [] === $ids) {
            return [];
        }

        return $this->campaignRepository->findBy(['id' => $ids]);
    }
}
