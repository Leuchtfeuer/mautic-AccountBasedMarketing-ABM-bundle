<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Form\Type;

use Mautic\CoreBundle\Form\Type\YesNoButtonGroupType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;

/**
 * @extends AbstractType<array<string, mixed>>
 */
class AbmFeatureSettingsType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('create_placeholder_contact', YesNoButtonGroupType::class, [
            'label' => 'mautic.company_segments.form.config.create_placeholder_contact',
            'attr'  => [
                'tooltip' => 'mautic.company_segments.form.config.create_placeholder_contact.tooltip',
            ],
        ]);

        $builder->addEventListener(FormEvents::PRE_SET_DATA, function (FormEvent $event): void {
            $data = $event->getData();
            $data = is_array($data) ? $data : [];

            if (!array_key_exists('create_placeholder_contact', $data)) {
                $data['create_placeholder_contact'] = true;
                $event->setData($data);
            }
        });
    }
}
