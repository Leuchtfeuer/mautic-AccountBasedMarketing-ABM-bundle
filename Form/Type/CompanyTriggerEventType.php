<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Form\Type;

use Mautic\CoreBundle\Form\EventListener\CleanFormSubscriber;
use Mautic\CoreBundle\Form\Type\FormButtonsType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<array<mixed>>
 */
class CompanyTriggerEventType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('name', TextType::class, [
            'label'      => 'mautic.core.name',
            'label_attr' => ['class' => 'control-label'],
            'attr'       => ['class' => 'form-control'],
            'required'   => false,
        ]);

        $builder->add('description', TextareaType::class, [
            'label'      => 'mautic.core.description',
            'label_attr' => ['class' => 'control-label'],
            'attr'       => ['class' => 'form-control editor'],
            'required'   => false,
        ]);

        $properties = $options['data']['properties'] ?? null;

        $builder->add('properties', $options['settings']['formType'], [
            'label' => false,
            'data'  => $properties,
        ]);

        $builder->add('type', HiddenType::class);

        $builder->add('buttons', FormButtonsType::class, [
            'save_text'       => empty($properties) ? 'mautic.core.form.add' : 'mautic.core.form.update',
            'save_icon'       => empty($properties) ? 'ri-add-line' : 'ri-edit-line',
            'apply_text'      => false,
            'container_class' => 'bottom-form-buttons',
        ]);

        $builder->add('triggerId', HiddenType::class, [
            'mapped' => false,
        ]);

        $builder->addEventSubscriber(new CleanFormSubscriber(['description' => 'html']));

        if (!empty($options['action'])) {
            $builder->setAction($options['action']);
        }
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setRequired(['settings']);
    }

    public function getBlockPrefix(): string
    {
        return 'companypointtriggerevent';
    }
}
