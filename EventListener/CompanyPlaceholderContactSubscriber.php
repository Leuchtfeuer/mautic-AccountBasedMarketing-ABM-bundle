<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\EventListener;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\LeadBundle\Entity\Company;
use Mautic\LeadBundle\Entity\Lead;
use Mautic\LeadBundle\Entity\LeadRepository;
use Mautic\LeadBundle\Event\CompanyEvent;
use Mautic\LeadBundle\LeadEvents;
use Mautic\LeadBundle\Model\LeadModel;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\CompaniesPlaceholderLeads;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\CompaniesPlaceholderLeadsRepository;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Integration\Config;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

class CompanyPlaceholderContactSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly Config $config,
        private readonly CompaniesPlaceholderLeadsRepository $companiesPlaceholderLeadsRepository,
        private readonly EntityManagerInterface $entityManager,
        private readonly LeadModel $leadModel,
        private readonly LeadRepository $leadRepository,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            LeadEvents::COMPANY_POST_SAVE  => ['onCompanyPostSave', 0],
            LeadEvents::COMPANY_PRE_DELETE => ['onCompanyPreDelete', 0],
        ];
    }

    public function onCompanyPostSave(CompanyEvent $event): void
    {
        if (!$this->config->isPublished() || !$this->config->getCreatePlaceholderContact()) {
            return;
        }

        $company = $event->getCompany();
        if (null === $company->getName()) {
            return;
        }

        $primaryLead = $this->companiesPlaceholderLeadsRepository->getPlaceholderLeadOfCompany($company->getId());

        if ($primaryLead instanceof Lead) {
            $this->updatePlaceholderLead($primaryLead, $company, $this->getEmailAddressForPlaceholderLead($company, $primaryLead));

            return;
        }

        $companyEmail    = $this->getEmailAddressForPlaceholderLead($company);
        $placeholderLead = $this->createPlaceholderLead($company, $companyEmail);
        $this->createCompaniesPlaceholderLeadsEntry($company, $placeholderLead);
    }

    public function onCompanyPreDelete(CompanyEvent $event): void
    {
        $placeholderEntry = $this->companiesPlaceholderLeadsRepository
            ->findOneBy(['company' => $event->getCompany()->getId()]);

        if ($placeholderEntry instanceof CompaniesPlaceholderLeads) {
            $this->leadModel->deleteEntity($placeholderEntry->getLead());
        }
    }

    private function updatePlaceholderLead(Lead $lead, Company $company, ?string $email = null): Lead
    {
        $lead->setFirstname($company->getName());
        $lead->setLastname('[PLACEHOLDER]');
        $lead->setEmail($email ?? $company->getEmail() ?? '');
        $lead->setAddress1($company->getAddress1() ?? '');
        $lead->setAddress2($company->getAddress2() ?? '');
        $lead->setCity($company->getCity() ?? '');
        $lead->setState($company->getState() ?? '');
        $lead->setCountry($company->getCountry() ?? '');
        $lead->setZipcode($company->getZipcode() ?? '');
        $lead->setPhone($company->getPhone() ?? '');
        $lead->addUpdatedField('fax', $company->getFieldValue('companyfax') ?? '');

        $this->leadRepository->saveEntity($lead);
        $this->leadModel->addToCompany($lead, $company);

        return $lead;
    }

    private function createPlaceholderLead(Company $company, ?string $email): Lead
    {
        $lead = $this->leadModel->getEntity();
        \assert($lead instanceof Lead);

        return $this->updatePlaceholderLead($lead, $company, $email);
    }

    private function createCompaniesPlaceholderLeadsEntry(Company $company, Lead $lead): void
    {
        $relation = new CompaniesPlaceholderLeads();
        $relation->setCompany($company);
        $relation->setLead($lead);

        $this->entityManager->persist($relation);
        $this->entityManager->flush();
    }

    private function getEmailAddressForPlaceholderLead(Company $company, ?Lead $placeholderLead = null): ?string
    {
        $companyEmail = $company->getEmail();
        if (null === $companyEmail) {
            return null;
        }

        $email  = $companyEmail;
        $suffix = 0;
        while ($this->isEmailUsedByOtherLead($email, $placeholderLead)) {
            $email = str_replace('@', '+'.++$suffix.'@', $companyEmail);
        }

        return $email;
    }

    private function isEmailUsedByOtherLead(string $email, ?Lead $placeholderLead): bool
    {
        $queryBuilder = $this->leadRepository->createQueryBuilder('l')
            ->select('l.id')
            ->where('l.email = :email')
            ->setParameter('email', $email)
            ->setMaxResults(1);

        if (null !== $placeholderLead) {
            $queryBuilder->andWhere('l.id != :placeholderId')
                ->setParameter('placeholderId', $placeholderLead->getId());
        }

        return null !== $queryBuilder->getQuery()->getOneOrNullResult();
    }
}
