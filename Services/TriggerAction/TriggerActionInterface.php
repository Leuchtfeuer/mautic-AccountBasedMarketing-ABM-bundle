<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Services\TriggerAction;

use Mautic\LeadBundle\Entity\Company;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;
use Symfony\Component\Form\FormTypeInterface;

#[AutoconfigureTag]
interface TriggerActionInterface
{
    /**
     * The value stored in CompanyTriggerEvent::$type.
     */
    public function getKey(): string;

    public function getLabel(): string;

    /**
     * @return class-string<FormTypeInterface<mixed>>
     */
    public function getFormType(): string;

    /**
     * @param array<mixed> $properties
     */
    public function execute(Company $company, array $properties): void;
}
