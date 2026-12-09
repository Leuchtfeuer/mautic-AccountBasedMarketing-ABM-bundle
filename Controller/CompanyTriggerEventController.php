<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Controller;

use Mautic\CoreBundle\Controller\AbstractStandardFormController;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Form\Type\CompanyTriggerEventType;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Model\CompanyTriggerModel;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Service\Attribute\Required;

/**
 * Edits the actions of a company trigger in the session until the trigger is saved.
 */
final class CompanyTriggerEventController extends AbstractStandardFormController
{
    private CompanyTriggerModel $triggerModel;

    #[Required]
    public function autowireCompanyTriggerEventController(CompanyTriggerModel $triggerModel): void
    {
        $this->triggerModel = $triggerModel;
    }

    protected function getModelName(): string
    {
        return 'company_points.trigger';
    }

    public function newAction(Request $request): Response
    {
        $triggerEvent = 'POST' === $request->getMethod()
            ? ($request->request->all()['companypointtriggerevent'] ?? [])
            : ['type' => $request->query->get('type'), 'triggerId' => $request->query->get('triggerId')];

        return $this->processForm($request, $triggerEvent, null);
    }

    /**
     * @param int|string $objectId
     */
    public function editAction(Request $request, $objectId): Response
    {
        $triggerId = 'POST' === $request->getMethod()
            ? ($request->request->all()['companypointtriggerevent']['triggerId'] ?? '')
            : $request->query->get('triggerId');
        $events = $request->getSession()->get(CompanyTriggerController::getEventsSessionKey($triggerId), []);

        if (!isset($events[$objectId])) {
            return new JsonResponse(['success' => 0]);
        }

        return $this->processForm($request, array_merge($events[$objectId], ['triggerId' => $triggerId]), (string) $objectId);
    }

    /**
     * @param int|string $objectId
     */
    public function deleteAction(Request $request, $objectId): JsonResponse
    {
        return $this->setDeleted($request, (string) $objectId, true);
    }

    /**
     * @param int|string $objectId
     */
    public function undeleteAction(Request $request, $objectId): JsonResponse
    {
        return $this->setDeleted($request, (string) $objectId, false);
    }

    /**
     * @param array<string, mixed> $triggerEvent
     */
    private function processForm(Request $request, array $triggerEvent, ?string $objectId): Response
    {
        $events    = $this->triggerModel->getEvents();
        $type      = $triggerEvent['type'] ?? null;
        $triggerId = (string) ($triggerEvent['triggerId'] ?? '');

        if (!isset($events[$type]) || !$request->isXmlHttpRequest() || !$this->isGrantedToEdit()) {
            return $this->modalAccessDenied();
        }

        $form = $this->formFactory->create(CompanyTriggerEventType::class, $triggerEvent, [
            'action'   => $this->generateUrl('mautic_company_pointtriggerevent_action', null === $objectId ? ['objectAction' => 'new'] : ['objectAction' => 'edit', 'objectId' => $objectId]),
            'settings' => $events[$type],
        ]);
        $form->get('triggerId')->setData($triggerId);

        $passthroughVars = [
            'mauticContent' => 'companypointTriggerEvent',
            'success'       => 0,
            'route'         => false,
        ];

        if ('POST' === $request->getMethod()) {
            if ($this->isFormCancelled($form)) {
                return new JsonResponse(array_merge($passthroughVars, ['closeModal' => 1]));
            }

            if ($this->isFormValid($form)) {
                $sessionKey    = CompanyTriggerController::getEventsSessionKey($triggerId);
                $sessionEvents = $request->getSession()->get($sessionKey, []);
                $key           = $objectId ?? 'new'.bin2hex(random_bytes(20));

                /** @var array<string, mixed> $formData */
                $formData     = $form->getData();
                $triggerEvent = array_merge($sessionEvents[$key] ?? [], $formData, ['id' => $key, 'type' => $type]);
                unset($triggerEvent['triggerId']);
                if (empty($triggerEvent['name'])) {
                    $triggerEvent['name'] = $events[$type]['label'];
                }

                $sessionEvents[$key] = $triggerEvent;
                $request->getSession()->set($sessionKey, $sessionEvents);

                return new JsonResponse(array_merge($passthroughVars, [
                    'success'    => 1,
                    'closeModal' => 1,
                    'eventId'    => $key,
                    'eventHtml'  => $this->renderEvent($triggerEvent, $key, $triggerId),
                ]));
            }
        }

        return $this->ajaxAction($request, [
            'contentTemplate' => '@MauticPoint/Event/form.html.twig',
            'viewParameters'  => [
                'form'        => $form->createView(),
                'eventHeader' => $events[$type]['label'],
            ],
            'passthroughVars' => $passthroughVars,
        ]);
    }

    private function setDeleted(Request $request, string $objectId, bool $deleted): JsonResponse
    {
        if (!$request->isXmlHttpRequest() || !$this->isGrantedToEdit()) {
            $this->throwAccessDenied();
        }

        $session   = $request->getSession();
        $triggerId = (string) $request->query->get('triggerId');
        $event     = $session->get(CompanyTriggerController::getEventsSessionKey($triggerId), [])[$objectId] ?? null;

        if ('POST' !== $request->getMethod() || null === $event) {
            return new JsonResponse(['success' => 0]);
        }

        $deletedKey = CompanyTriggerController::getEventsSessionKey($triggerId, 'deleted');
        $deletedIds = array_values(array_diff(array_map(strval(...), $session->get($deletedKey, [])), [$objectId]));
        if ($deleted) {
            $deletedIds[] = $objectId;
        }
        $session->set($deletedKey, $deletedIds);

        return new JsonResponse([
            'mauticContent' => 'companypointTriggerEvent',
            'success'       => 1,
            'target'        => '#triggerEvent'.$objectId,
            'route'         => false,
            'eventId'       => $objectId,
            'eventHtml'     => $this->renderEvent($event, $objectId, $triggerId, $deleted),
        ]);
    }

    /**
     * @param array<string, mixed> $event
     */
    private function renderEvent(array $event, string $id, string $sessionId, bool $deleted = false): string
    {
        return $this->renderView('@LeuchtfeuerAccountBasedMarketingAbm/CompanyTrigger/event.html.twig', [
            'event'     => $event,
            'id'        => $id,
            'deleted'   => $deleted,
            'sessionId' => $sessionId,
        ]);
    }

    private function isGrantedToEdit(): bool
    {
        return true === $this->security->isGranted(['point:triggers:edit', 'point:triggers:create'], 'MATCH_ONE');
    }
}
