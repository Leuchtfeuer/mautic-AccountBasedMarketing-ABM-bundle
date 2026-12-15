<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\EventListener;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Mautic\CoreBundle\Helper\CoreParametersHelper;
use Mautic\FormBundle\Event\FormBuilderEvent;
use Mautic\FormBundle\Event\SubmissionEvent;
use Mautic\FormBundle\FormEvents;
use Mautic\LeadBundle\Entity\Company;
use Mautic\LeadBundle\Model\CompanyModel;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Integration\Config;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Form\Extension\Core\Type\FormType;

final readonly class FormSubscriber implements EventSubscriberInterface
{
    public const ACTION_MATCH_OR_CREATE_COMPANY_BY_EMAIL_DOMAIN = 'leuchtfeuer.abm.company_by_email_domain';

    public function __construct(
        private Config $config,
        private CoreParametersHelper $coreParametersHelper,
        private Connection $connection,
        private CompanyModel $companyModel,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            FormEvents::FORM_ON_BUILD            => ['onFormBuilder', 0],
            FormEvents::ON_EXECUTE_SUBMIT_ACTION => ['onFormSubmitActionCompanyByEmailDomain'],
        ];
    }

    public function onFormBuilder(FormBuilderEvent $event): void
    {
        if (!$this->config->isPublished()) {
            return;
        }

        $event->addSubmitAction(self::ACTION_MATCH_OR_CREATE_COMPANY_BY_EMAIL_DOMAIN, [
            'group'     => 'mautic.lead.lead.submitaction',
            'label'     => 'mautic.form.leuchtfeuer.abm.match_or_create_company_by_email_domain',
            'formType'  => FormType::class,
            'eventName' => FormEvents::ON_EXECUTE_SUBMIT_ACTION,
        ]);
    }

    public function onFormSubmitActionCompanyByEmailDomain(SubmissionEvent $event): void
    {
        if (!$event->checkContext(self::ACTION_MATCH_OR_CREATE_COMPANY_BY_EMAIL_DOMAIN) || !$this->config->isPublished()) {
            return;
        }

        $email = $event->getContactFieldMatches()['email'] ?? null;
        if (!is_string($email) || !str_contains($email, '@')) {
            return;
        }

        $domain = strtolower(substr(strrchr($email, '@'), 1));
        if ('' === $domain) {
            return;
        }

        $freemailDomains = $this->coreParametersHelper->get('blocked_free_email_providers') ?? [];
        if (in_array($domain, $freemailDomains, true)) {
            return;
        }

        $lead = $event->getSubmission()->getLead();
        if (null === $lead || $this->hasActiveCompany((int) $lead->getId())) {
            return;
        }

        $companyId = $this->findCompanyIdByFloodlightDomain($domain)
            ?? $this->findCompanyIdByWebsite($domain)
            ?? $this->findCompanyIdByContactsWithSameEmailDomain($domain, (int) $lead->getId());

        if (null !== $companyId) {
            $this->companyModel->addLeadToCompany([$companyId], $lead);

            return;
        }

        $company = new Company();
        $company->setName($domain);
        $company->setWebsite('https://'.$domain);
        $this->companyModel->saveEntity($company);
        $this->companyModel->addLeadToCompany($company, $lead);
    }

    private function hasActiveCompany(int $leadId): bool
    {
        return false !== $this->connection->createQueryBuilder()
            ->select('1')
            ->from(MAUTIC_TABLE_PREFIX.'companies_leads', 'cl')
            ->innerJoin('cl', MAUTIC_TABLE_PREFIX.'companies', 'c', 'c.id = cl.company_id AND c.deleted IS NULL')
            ->where('cl.lead_id = :leadId')
            ->setParameter('leadId', $leadId)
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne();
    }

    private function findCompanyIdByWebsite(string $domain): ?int
    {
        $websites = [];
        foreach (['https://', 'http://', ''] as $scheme) {
            foreach (['', 'www.'] as $subdomain) {
                $websites[] = $scheme.$subdomain.$domain;
                $websites[] = $scheme.$subdomain.$domain.'/';
            }
        }

        $companyId = $this->connection->createQueryBuilder()
            ->select('c.id')
            ->from(MAUTIC_TABLE_PREFIX.'companies', 'c')
            ->where('c.companywebsite IN (:websites)')
            ->andWhere('c.deleted IS NULL')
            ->setParameter('websites', $websites, ArrayParameterType::STRING)
            ->orderBy('c.id', 'ASC')
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne();

        return false === $companyId ? null : (int) $companyId;
    }

    private function findCompanyIdByContactsWithSameEmailDomain(string $domain, int $leadId): ?int
    {
        $companyId = $this->connection->createQueryBuilder()
            ->select('cl.company_id')
            ->from(MAUTIC_TABLE_PREFIX.'leads', 'l')
            ->innerJoin('l', MAUTIC_TABLE_PREFIX.'companies_leads', 'cl', 'cl.lead_id = l.id')
            ->innerJoin('cl', MAUTIC_TABLE_PREFIX.'companies', 'c', 'c.id = cl.company_id AND c.deleted IS NULL')
            ->where('l.generated_email_domain = :domain')
            ->andWhere('l.id != :leadId')
            ->setParameter('domain', $domain)
            ->setParameter('leadId', $leadId)
            ->groupBy('cl.company_id')
            ->orderBy('SUM(COALESCE(cl.is_primary, 0))', 'DESC')
            ->addOrderBy('COUNT(*)', 'DESC')
            ->addOrderBy('cl.company_id', 'ASC')
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne();

        return false === $companyId ? null : (int) $companyId;
    }

    /**
     * Floodlight stores registrable domains only (mail.acme.com -> acme.com), so parent domains are matched too.
     */
    private function findCompanyIdByFloodlightDomain(string $domain): ?int
    {
        $table = MAUTIC_TABLE_PREFIX.'f4b_company_domains';
        if (!$this->connection->createSchemaManager()->tablesExist([$table])) {
            return null;
        }

        $labels     = explode('.', $domain);
        $candidates = [];
        for ($i = 0; $i < count($labels) - 1; ++$i) {
            $candidates[] = implode('.', array_slice($labels, $i));
        }

        $companyIdsByDomain = $this->connection->createQueryBuilder()
            ->select('cd.domain, cd.company_id')
            ->from($table, 'cd')
            ->innerJoin('cd', MAUTIC_TABLE_PREFIX.'companies', 'c', 'c.id = cd.company_id AND c.deleted IS NULL')
            ->where('cd.domain IN (:candidates)')
            ->setParameter('candidates', $candidates, ArrayParameterType::STRING)
            ->executeQuery()
            ->fetchAllKeyValue();

        foreach ($candidates as $candidate) {
            if (isset($companyIdsByDomain[$candidate])) {
                return (int) $companyIdsByDomain[$candidate];
            }
        }

        return null;
    }
}
