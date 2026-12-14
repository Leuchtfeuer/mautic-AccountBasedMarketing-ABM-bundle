<?php

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\EventListener;

use Mautic\FormBundle\Event\FormBuilderEvent;
use Mautic\FormBundle\FormEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Form\Extension\Core\Type\FormType;

class FormSubscriber implements EventSubscriberInterface
{
    public const ACTION_MATCH_OR_CREATE_COMPANY_BY_EMAIL_DOMAIN = 'leuchtfeuer.abm.match_or_create_company_by_email_domain';

    public static function getSubscribedEvents(): array
    {
        return [
            FormEvents::FORM_ON_BUILD => ['onFormBuilder', 0],
            FormEvents::ON_EXECUTE_SUBMIT_ACTION => ['onFormSubmitActionCompanyByEmailDomain']
        ];
    }

    public function onFormBuilder(FormBuilderEvent $event): void
    {
        $event->addSubmitAction(self::ACTION_MATCH_OR_CREATE_COMPANY_BY_EMAIL_DOMAIN, [
            'group'     => 'mautic.lead.lead.submitaction',
            'label'     => 'mautic.form.leuchtfeuer.abm.match_or_create_company_by_email_domain',
            'formType'  => FormType::class,
            'eventName' => FormEvents::ON_EXECUTE_SUBMIT_ACTION,
        ]);
    }
}