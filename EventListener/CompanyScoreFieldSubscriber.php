<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\EventListener;

use Mautic\LeadBundle\Entity\LeadField;
use Mautic\LeadBundle\Entity\LeadFieldRepository;
use Mautic\LeadBundle\Model\FieldModel;
use Mautic\PluginBundle\Event\PluginInstallEvent;
use Mautic\PluginBundle\Event\PluginUpdateEvent;
use Mautic\PluginBundle\PluginEvents;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Services\CompanyScoreCalculator;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

final readonly class CompanyScoreFieldSubscriber implements EventSubscriberInterface
{
    private const PLUGIN_NAME = 'ABM (Account Based Marketing) by Leuchtfeuer';

    public function __construct(
        private FieldModel $fieldModel,
        private LeadFieldRepository $leadFieldRepository,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            PluginEvents::ON_PLUGIN_INSTALL => ['createField', -20],
            PluginEvents::ON_PLUGIN_UPDATE  => ['createField', -20],
        ];
    }

    public function createField(PluginInstallEvent|PluginUpdateEvent $event): void
    {
        if (!$event->checkContext(self::PLUGIN_NAME)
            || null !== $this->leadFieldRepository->findOneBy(['alias' => CompanyScoreCalculator::FIELD_ALIAS, 'object' => 'company'])) {
            return;
        }

        $field = new LeadField();
        $field->setAlias(CompanyScoreCalculator::FIELD_ALIAS);
        $field->setLabel('Calculated Points');
        $field->setType('number');
        $field->setObject('company');
        $field->setGroup('core');
        $field->setIsShortVisible(true);

        $this->fieldModel->saveEntity($field);
    }
}
