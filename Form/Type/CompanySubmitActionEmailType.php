<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Form\Type;

use Mautic\CoreBundle\Form\ToBcBccFieldsTrait;
use Mautic\CoreBundle\Form\Type\YesNoButtonGroupType;
use Mautic\EmailBundle\Form\Type\EmailSendType;
use Mautic\UserBundle\Form\Type\UserListType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;

/**
 * @extends AbstractType<array<mixed>>
 */
class CompanySubmitActionEmailType extends AbstractType
{
    use ToBcBccFieldsTrait;

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('user_id', UserListType::class, [
            'label'      => 'mautic.email.form.users',
            'label_attr' => ['class' => 'control-label'],
            'attr'       => [
                'class'   => 'form-control',
                'tooltip' => 'mautic.core.help.autocomplete',
            ],
            'required' => false,
        ]);

        $builder->add('email_to_owner', YesNoButtonGroupType::class, [
            'label' => 'mautic.company_points.action.send_email.to_owner',
            'data'  => (bool) ($options['data']['email_to_owner'] ?? false),
        ]);

        $this->addToBcBccFields($builder);

        // Keeps the selected email in properties['email'].
        $builder->add('useremail', EmailSendType::class, [
            'label'         => false,
            'inherit_data'  => true,
            'update_select' => 'companypointtriggerevent_properties_useremail_email',
            'attr'          => ['email' => $options['data']['email'] ?? null],
        ]);
    }

    public function getBlockPrefix(): string
    {
        return 'form_company_submitaction_sendemail';
    }
}
