<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Form\Type;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * @extends AbstractType<array{operator?: string, segments?: array<int|string>}>
 */
class CompanySegmentMembershipFilterType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('operator', ChoiceType::class, [
            'label'       => false,
            'choices'     => [
                'mautic.core.operator.in'    => 'in',
                'mautic.core.operator.notin' => 'notIn',
            ],
            'attr'        => ['class' => 'form-control not-chosen'],
            'required'    => false,
            'placeholder' => false,
        ]);

        $builder->add('segments', CompanySegmentListType::class, [
            'label'    => false,
            'attr'     => [
                'class'       => 'form-control',
                'placeholder' => 'mautic.core.form.chooseone',
            ],
            'required' => false,
            'multiple' => true,
        ]);
    }
}
