<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Form\Type;

use Mautic\CategoryBundle\Form\Type\CategoryListType;
use Mautic\CoreBundle\Form\EventListener\CleanFormSubscriber;
use Mautic\CoreBundle\Form\EventListener\FormExitSubscriber;
use Mautic\CoreBundle\Form\Type\FormButtonsType;
use Mautic\CoreBundle\Form\Type\PublishDownDateType;
use Mautic\CoreBundle\Form\Type\PublishUpDateType;
use Mautic\CoreBundle\Form\Type\YesNoButtonGroupType;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\CompanyTrigger;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\NumberType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * @extends AbstractType<CompanyTrigger>
 */
class CompanyTriggerType extends AbstractType
{
    public function __construct(
        private readonly CorePermissions $security,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addEventSubscriber(new CleanFormSubscriber(['description' => 'html']));
        $builder->addEventSubscriber(new FormExitSubscriber('company_points.trigger', $options));

        $builder->add('name', TextType::class, [
            'label'      => 'mautic.core.name',
            'label_attr' => ['class' => 'control-label'],
            'attr'       => ['class' => 'form-control'],
        ]);

        $builder->add('description', TextareaType::class, [
            'label'      => 'mautic.core.description',
            'label_attr' => ['class' => 'control-label'],
            'attr'       => ['class' => 'form-control editor'],
            'required'   => false,
        ]);

        $builder->add('category', CategoryListType::class, [
            'bundle' => 'point',
        ]);

        $builder->add('type', ChoiceType::class, [
            'label'      => 'mautic.company_points.trigger.form.type',
            'label_attr' => ['class' => 'control-label'],
            'attr'       => ['class' => 'form-control'],
            'choices'    => [
                'mautic.company_points.trigger.form.type.points'          => CompanyTrigger::TYPE_POINTS,
                'mautic.company_points.trigger.form.type.member_activity' => CompanyTrigger::TYPE_MEMBER_ACTIVITY,
            ],
        ]);

        $builder->add('points', NumberType::class, [
            'label'      => 'mautic.point.trigger.form.points',
            'label_attr' => ['class' => 'control-label'],
            'attr'       => [
                'class'        => 'form-control',
                'tooltip'      => 'mautic.company_points.trigger.form.points_descr',
                'data-show-on' => '{"companypointtrigger_type":"'.CompanyTrigger::TYPE_POINTS.'"}',
            ],
            'required' => false,
        ]);

        $builder->add('color', TextType::class, [
            'label'      => 'mautic.company_points.trigger.form.color',
            'label_attr' => ['class' => 'control-label'],
            'attr'       => [
                'class'        => 'form-control',
                'data-toggle'  => 'color',
                'tooltip'      => 'mautic.company_points.trigger.form.color_descr',
                'data-show-on' => '{"companypointtrigger_type":"'.CompanyTrigger::TYPE_POINTS.'"}',
            ],
            'required' => false,
        ]);

        $builder->add('memberActivity', ChoiceType::class, [
            'label'      => 'mautic.company_points.trigger.form.member_activity',
            'label_attr' => ['class' => 'control-label'],
            'attr'       => [
                'class'        => 'form-control',
                'data-show-on' => '{"companypointtrigger_type":"'.CompanyTrigger::TYPE_MEMBER_ACTIVITY.'"}',
            ],
            'choices' => [
                'mautic.company_points.trigger.form.member_activity.first_contact_ever'           => CompanyTrigger::ACTIVITY_FIRST_EVER,
                'mautic.company_points.trigger.form.member_activity.first_contact_within_30_days' => CompanyTrigger::ACTIVITY_FIRST_WITHIN_30_DAYS,
                'mautic.company_points.trigger.form.member_activity.first_of_new_contact'         => CompanyTrigger::ACTIVITY_FIRST_OF_NEW_CONTACT,
                'mautic.company_points.trigger.form.member_activity.every_of_a_contact'           => CompanyTrigger::ACTIVITY_EVERY_OF_A_CONTACT,
                'mautic.company_points.trigger.form.member_activity.every_of_known_contact'       => CompanyTrigger::ACTIVITY_EVERY_OF_KNOWN_CONTACT,
            ],
            'required'    => false,
            'placeholder' => 'mautic.core.form.chooseone',
        ]);

        $builder->add('companySegmentMembershipFilter', CompanySegmentMembershipFilterType::class, [
            'label' => false,
        ]);

        /** @var CompanyTrigger $trigger */
        $trigger  = $options['data'];
        $readonly = !$this->security->isGranted('point:triggers:publish');

        $builder->add('isPublished', YesNoButtonGroupType::class, [
            'data' => $trigger->getId() && $trigger->isPublished(false),
            'attr' => ['readonly' => $readonly],
        ]);

        $builder->add('publishUp', PublishUpDateType::class);
        $builder->add('publishDown', PublishDownDateType::class);

        $builder->add('sessionId', HiddenType::class, [
            'mapped' => false,
        ]);

        $builder->add('buttons', FormButtonsType::class);

        if (!empty($options['action'])) {
            $builder->setAction($options['action']);
        }

        // Resets the fields of the trigger type that is not selected.
        $builder->addEventListener(FormEvents::PRE_SUBMIT, static function (FormEvent $event): void {
            $data = $event->getData();

            if (CompanyTrigger::TYPE_MEMBER_ACTIVITY === ($data['type'] ?? null)) {
                $data['points'] = 0;
            } elseif (CompanyTrigger::TYPE_POINTS === ($data['type'] ?? null)) {
                $data['memberActivity'] = null;
            }

            $event->setData($data);
        });
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => CompanyTrigger::class,
        ]);
    }

    public function getBlockPrefix(): string
    {
        return 'companypointtrigger';
    }
}
