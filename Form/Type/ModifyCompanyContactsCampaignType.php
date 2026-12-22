<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Form\Type;

use Mautic\CampaignBundle\Form\Type\CampaignListType;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Integration\Config;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Services\TriggerAction\ModifyCampaignsAction;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * @extends AbstractType<array<mixed>>
 */
class ModifyCompanyContactsCampaignType extends AbstractType
{
    private const CHOICES = [
        ModifyCampaignsAction::YOUNGEST_CONTACT,
        ModifyCampaignsAction::YOUNGEST_KNOWN_CONTACT,
        ModifyCampaignsAction::OLDEST_CONTACT,
        ModifyCampaignsAction::OLDEST_KNOWN_CONTACT,
        ModifyCampaignsAction::MOST_RECENT_ACTIVITY_CONTACT,
        ModifyCampaignsAction::MOST_RECENT_ACTIVITY_KNOWN_CONTACT,
        ModifyCampaignsAction::ALL_CONTACTS_WITH_RECENT_ACTIVITY,
        ModifyCampaignsAction::ALL_KNOWN_CONTACTS_WITH_RECENT_ACTIVITY,
        ModifyCampaignsAction::ALL_CONTACTS,
        ModifyCampaignsAction::ALL_KNOWN_CONTACTS,
    ];

    public function __construct(
        private readonly Config $config,
    ) {
    }

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $values = self::CHOICES;

        // Existing actions keep the placeholder contact also when the feature was turned off later.
        if ($this->config->getCreatePlaceholderContact() || ModifyCampaignsAction::PLACEHOLDER_CONTACT === ($options['data']['triggerContacts'] ?? null)) {
            $values[] = ModifyCampaignsAction::PLACEHOLDER_CONTACT;
        }

        $choices = [];
        foreach ($values as $value) {
            $choices['mautic.company_points.action.modify_campaigns.contacts.'.$value] = $value;
        }

        $builder->add('triggerContacts', ChoiceType::class, [
            'label'       => 'mautic.company_points.action.modify_campaigns.contacts',
            'label_attr'  => ['class' => 'control-label'],
            'attr'        => ['class' => 'form-control'],
            'choices'     => $choices,
            'placeholder' => 'mautic.core.form.chooseone',
            'constraints' => [new NotBlank(message: 'mautic.core.value.required')],
        ]);

        $fields = [
            'addToCampaign'          => 'mautic.campaign.form.addtocampaigns',
            'removeFromCampaign'     => 'mautic.campaign.form.removefromcampaigns',
            'restartOrAddToCampaign' => 'mautic.company_points.action.modify_campaigns.restart',
        ];

        foreach ($fields as $field => $label) {
            $builder->add($field, CampaignListType::class, [
                'label'      => $label,
                'label_attr' => ['class' => 'control-label'],
                'attr'       => ['class' => 'form-control'],
                'required'   => false,
            ]);
        }
    }
}
