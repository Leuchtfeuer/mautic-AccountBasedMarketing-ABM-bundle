<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Model;

use Doctrine\ORM\EntityManagerInterface;
use Mautic\CoreBundle\Helper\CoreParametersHelper;
use Mautic\CoreBundle\Helper\IpLookupHelper;
use Mautic\CoreBundle\Helper\UserHelper;
use Mautic\CoreBundle\Model\AuditLogModel;
use Mautic\CoreBundle\Model\FormModel;
use Mautic\CoreBundle\Security\Permissions\CorePermissions;
use Mautic\CoreBundle\Translation\Translator;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\CompanyTrigger;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\CompanyTriggerEvent;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\CompanyTriggerEventRepository;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\CompanyTriggerRepository;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Form\Type\CompanyTriggerType;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Services\TriggerAction\TriggerActionInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\EventDispatcher\Event;

/**
 * @extends FormModel<CompanyTrigger>
 */
class CompanyTriggerModel extends FormModel
{
    /**
     * @var array<string, TriggerActionInterface>
     */
    private array $actions = [];

    /**
     * @param iterable<TriggerActionInterface> $actions
     */
    public function __construct(
        private readonly CompanyTriggerRepository $triggerRepository,
        private readonly CompanyTriggerEventRepository $triggerEventRepository,
        private readonly AuditLogModel $auditLogModel,
        private readonly IpLookupHelper $ipLookupHelper,
        #[AutowireIterator(TriggerActionInterface::class)]
        iterable $actions,
        EntityManagerInterface $em,
        CorePermissions $security,
        EventDispatcherInterface $dispatcher,
        UrlGeneratorInterface $router,
        Translator $translator,
        UserHelper $userHelper,
        LoggerInterface $mauticLogger,
        CoreParametersHelper $coreParametersHelper,
    ) {
        foreach ($actions as $action) {
            $this->actions[$action->getKey()] = $action;
        }

        parent::__construct($em, $security, $dispatcher, $router, $translator, $userHelper, $mauticLogger, $coreParametersHelper);
    }

    public function getRepository(): CompanyTriggerRepository
    {
        return $this->triggerRepository;
    }

    public function getPermissionBase(): string
    {
        return 'point:triggers';
    }

    /**
     * @param array<string, mixed> $options
     */
    public function createForm($entity, FormFactoryInterface $formFactory, $action = null, $options = []): FormInterface
    {
        if (!$entity instanceof CompanyTrigger) {
            throw new MethodNotAllowedHttpException(['CompanyTrigger']);
        }

        if (!empty($action)) {
            $options['action'] = $action;
        }

        return $formFactory->create(CompanyTriggerType::class, $entity, $options);
    }

    public function getEntity($id = null): ?CompanyTrigger
    {
        if (null === $id) {
            return new CompanyTrigger();
        }

        return parent::getEntity($id);
    }

    /**
     * Writes the audit log. The plugin dispatches no events of its own.
     */
    protected function dispatchEvent($action, &$entity, $isNew = false, ?Event $event = null): ?Event
    {
        if (!$entity instanceof CompanyTrigger || !in_array($action, ['post_save', 'post_delete'], true)) {
            return null;
        }

        $id = (int) ('post_delete' === $action ? $entity->deletedId : $entity->getId());

        $this->auditLogModel->writeToLog([
            'bundle'    => 'company',
            'object'    => 'company_point_trigger',
            'objectId'  => $id,
            'action'    => 'post_delete' === $action ? 'deleted' : ($isNew ? 'added' : 'updated'),
            'details'   => array_merge($entity->getChanges(), ['company_point_trigger_name' => $entity->getName(), 'company_point_trigger_id' => $id]),
            'ipAddress' => $this->ipLookupHelper->getIpAddressFromRequest(),
        ]);

        return null;
    }

    /**
     * @return array<string, TriggerActionInterface>
     */
    public function getActions(): array
    {
        return $this->actions;
    }

    /**
     * @return array<string, array{label: string, formType: string}>
     */
    public function getEvents(): array
    {
        $events = [];
        foreach ($this->actions as $key => $action) {
            $events[$key] = [
                'label'    => $this->translator->trans($action->getLabel()),
                'formType' => $action->getFormType(),
            ];
        }

        uasort($events, static fn (array $a, array $b): int => strnatcasecmp($a['label'], $b['label']));

        return $events;
    }

    /**
     * @param array<int|string, array<string, mixed>> $sessionEvents
     */
    public function setEvents(CompanyTrigger $entity, array $sessionEvents): void
    {
        $order           = 1;
        $existingActions = $entity->getEvents();

        foreach ($sessionEvents as $properties) {
            $id    = $properties['id'] ?? null;
            $event = null !== $id && isset($existingActions[$id]) ? $existingActions[$id] : new CompanyTriggerEvent();

            $event->setName($properties['name'] ?? null)
                ->setDescription($properties['description'] ?? null)
                ->setType((string) $properties['type'])
                ->setProperties((array) ($properties['properties'] ?? []))
                ->setTrigger($entity)
                ->setOrder($order++);

            $entity->addTriggerEvent($id ?? 'new'.$order, $event);
        }

        if ($entity->getId()) {
            $this->triggerEventRepository->saveEntities($entity->getEvents()->toArray());
        }
    }

    /**
     * @param array<int|string> $ids
     */
    public function deleteEvents(array $ids): void
    {
        $ids = array_filter($ids, is_numeric(...));
        if ([] === $ids) {
            return;
        }

        foreach ($this->triggerEventRepository->findBy(['id' => $ids]) as $event) {
            $event->getTrigger()?->getEvents()->removeElement($event);
            $this->triggerEventRepository->deleteEntity($event, false);
        }

        $this->em->flush();
    }
}
