<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Services\TriggerAction;

use Mautic\CoreBundle\Form\DataTransformer\ArrayStringTransformer;
use Mautic\EmailBundle\Entity\Email;
use Mautic\EmailBundle\Model\EmailModel;
use Mautic\LeadBundle\Entity\Company;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Form\Type\CompanySubmitActionEmailType;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Model\CompanySegmentModel;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Services\CompanyScoreCalculator;
use Psr\Log\LoggerInterface;

/**
 * Sends an email to users. The company fields replace the {contactfield=...} tokens.
 */
final readonly class SendEmailAction implements TriggerActionInterface
{
    public function __construct(
        private EmailModel $emailModel,
        private CompanySegmentModel $companySegmentModel,
        private LoggerInterface $logger,
    ) {
    }

    public function getKey(): string
    {
        return 'companytags.sendemails';
    }

    public function getLabel(): string
    {
        return 'mautic.company_points.action.send_email';
    }

    public function getFormType(): string
    {
        return CompanySubmitActionEmailType::class;
    }

    public function execute(Company $company, array $properties): void
    {
        $email = $this->emailModel->getEntity($properties['email'] ?? null);
        if (!$email instanceof Email || !$email->isPublished()) {
            return;
        }

        $userIds = array_map(intval(...), (array) ($properties['user_id'] ?? []));
        if (!empty($properties['email_to_owner']) && $company->getOwner()) {
            $userIds[] = (int) $company->getOwner()->getId();
        }

        $fields = $company->getProfileFields();

        $errors = $this->emailModel->sendEmailToUser(
            $email,
            array_values(array_unique($userIds)),
            // The company is not a contact, so it has no contact ID and no companies.
            array_merge($fields, ['id' => null, 'companies' => []]),
            [
                '{contactfield=industry_tags}'      => $fields['companyindustry'] ?? '',
                '{companynumber_of_employees}'      => $fields['companynumber_of_employees'] ?? '',
                '{companyfield=list_segment_names}' => $this->getSegmentNames($company),
                '{companyfield=score_calculated}'   => $fields[CompanyScoreCalculator::FIELD_ALIAS] ?? '',
            ],
            [],
            false,
            $this->toArray($properties['to'] ?? null),
            $this->toArray($properties['cc'] ?? null),
            $this->toArray($properties['bcc'] ?? null),
        );

        if (is_array($errors) && [] !== $errors) {
            $this->logger->warning('Company trigger email could not be sent to all recipients.', [
                'emailId'   => $email->getId(),
                'companyId' => $company->getId(),
                'errors'    => $errors,
            ]);
        }
    }

    private function getSegmentNames(Company $company): string
    {
        $names = [];
        foreach ($this->companySegmentModel->getSegmentCompanyRepository()->findBy(['company' => $company, 'manuallyRemoved' => false]) as $segmentCompany) {
            $names[] = $segmentCompany->getCompanySegment()->getName();
        }

        return implode(', ', $names);
    }

    /**
     * @return string[]
     */
    private function toArray(mixed $addresses): array
    {
        return is_string($addresses) && '' !== $addresses ? (new ArrayStringTransformer())->reverseTransform($addresses) : [];
    }
}
