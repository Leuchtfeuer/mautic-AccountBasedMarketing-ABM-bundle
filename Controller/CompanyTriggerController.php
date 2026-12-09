<?php

declare(strict_types=1);

namespace MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Controller;

use Mautic\CoreBundle\Controller\AbstractStandardFormController;
use Mautic\CoreBundle\Factory\PageHelperFactoryInterface;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Entity\CompanyTrigger;
use MauticPlugin\LeuchtfeuerAccountBasedMarketingAbmBundle\Model\CompanyTriggerModel;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Service\Attribute\Required;

final class CompanyTriggerController extends AbstractStandardFormController
{
    private CompanyTriggerModel $triggerModel;

    #[Required]
    public function autowireCompanyTriggerController(CompanyTriggerModel $triggerModel): void
    {
        $this->triggerModel = $triggerModel;
    }

    public static function getEventsSessionKey(int|string $sessionId, string $type = 'modified'): string
    {
        return 'mautic.company_points.'.$sessionId.'.triggerevents.'.$type;
    }

    protected function getModelName(): string
    {
        return 'company_points.trigger';
    }

    public function indexAction(Request $request, PageHelperFactoryInterface $pageHelperFactory, int $page = 1): Response
    {
        $permissions = $this->security->isGranted([
            'point:triggers:view',
            'point:triggers:create',
            'point:triggers:edit',
            'point:triggers:delete',
            'point:triggers:publish',
        ], 'RETURN_ARRAY');

        if (!$permissions['point:triggers:view']) {
            $this->throwAccessDenied();
        }

        $this->setListFilters();

        $session    = $request->getSession();
        $pageHelper = $pageHelperFactory->make('mautic.company_points.trigger', $page);
        $limit      = $pageHelper->getLimit();
        $start      = $pageHelper->getStart();
        $search     = $request->query->get('search', (string) $session->get('mautic.company_points.trigger.filter', ''));
        $triggers   = $this->triggerModel->getEntities([
            'start'      => $start,
            'limit'      => $limit,
            'filter'     => ['string' => $search, 'force' => []],
            'orderBy'    => $session->get('mautic.company_points.trigger.orderby', 't.name'),
            'orderByDir' => $session->get('mautic.company_points.trigger.orderbydir', 'ASC'),
        ]);
        $session->set('mautic.company_points.trigger.filter', $search);

        $count = count($triggers);
        if ($count && $count < ($start + 1)) {
            $lastPage = $pageHelper->countPage($count);
            $pageHelper->rememberPage($lastPage);

            return $this->postActionRedirect(array_merge($this->getPostActionVars($lastPage), [
                'returnUrl' => $this->generateUrl('mautic_company_pointtrigger_index', ['page' => $lastPage]),
            ]));
        }

        $pageHelper->rememberPage($page);

        return $this->delegateView([
            'viewParameters' => [
                'searchValue' => $search,
                'items'       => $triggers,
                'page'        => $page,
                'limit'       => $limit,
                'permissions' => $permissions,
                'tmpl'        => $request->isXmlHttpRequest() ? $request->query->get('tmpl', 'index') : 'index',
            ],
            'contentTemplate' => '@LeuchtfeuerAccountBasedMarketingAbm/CompanyTrigger/index.html.twig',
            'passthroughVars' => [
                'activeLink'    => '#mautic_company_pointtrigger_index',
                'mauticContent' => 'companypointTrigger',
                'route'         => $this->generateUrl('mautic_company_pointtrigger_index', ['page' => $page]),
            ],
        ]);
    }

    /**
     * @param array<string, array<string, mixed>> $triggerEvents events of a cloned trigger
     */
    public function newAction(Request $request, ?CompanyTrigger $entity = null, array $triggerEvents = []): Response
    {
        if (!$this->security->isGranted('point:triggers:create')) {
            $this->throwAccessDenied();
        }

        $entity ??= new CompanyTrigger();
        $session   = $request->getSession();
        $sessionId = $request->request->all()['companypointtrigger']['sessionId'] ?? 'mautic_'.bin2hex(random_bytes(20));

        if ([] !== $triggerEvents) {
            $session->set(self::getEventsSessionKey($sessionId), $triggerEvents);
        } elseif ('POST' !== $request->getMethod()) {
            $this->clearSessionComponents($request, $sessionId);
        }

        $addEvents     = $session->get(self::getEventsSessionKey($sessionId), []);
        $deletedEvents = $session->get(self::getEventsSessionKey($sessionId, 'deleted'), []);

        $form = $this->triggerModel->createForm($entity, $this->formFactory, $this->generateUrl('mautic_company_pointtrigger_action', ['objectAction' => 'new']));
        $form->get('sessionId')->setData($sessionId);

        if ('POST' === $request->getMethod()) {
            $valid = false;
            if (!$cancelled = $this->isFormCancelled($form)) {
                if ($valid = $this->isFormValid($form)) {
                    $events = array_diff_key($addEvents, array_flip($deletedEvents));

                    if ([] === $events) {
                        $form->addError(new FormError($this->translator->trans('mautic.core.value.required', [], 'validators')));
                        $valid = false;
                    } else {
                        $this->triggerModel->setEvents($entity, $events);
                        $this->triggerModel->saveEntity($entity);
                        $this->clearSessionComponents($request, $sessionId);

                        $this->addFlashMessage('mautic.core.notice.created', [
                            '%name%'      => $entity->getName(),
                            '%menu_link%' => 'mautic_company_pointtrigger_index',
                            '%url%'       => $this->generateUrl('mautic_company_pointtrigger_action', ['objectAction' => 'edit', 'objectId' => $entity->getId()]),
                        ]);

                        if (!$this->getFormButton($form, ['buttons', 'save'])->isClicked()) {
                            return $this->editAction($request, $entity->getId(), true);
                        }
                    }
                }
            }

            if ($cancelled || ($valid && $this->getFormButton($form, ['buttons', 'save'])->isClicked())) {
                $this->clearSessionComponents($request, $sessionId);

                return $this->postActionRedirect($this->getPostActionVars());
            }
        }

        return $this->delegateView([
            'viewParameters' => [
                'events'        => $this->triggerModel->getEvents(),
                'triggerEvents' => $addEvents,
                'deletedEvents' => $deletedEvents,
                'entity'        => $entity,
                'form'          => $form->createView(),
                'sessionId'     => $sessionId,
            ],
            'contentTemplate' => '@LeuchtfeuerAccountBasedMarketingAbm/CompanyTrigger/form.html.twig',
            'passthroughVars' => [
                'activeLink'    => '#mautic_company_pointtrigger_index',
                'mauticContent' => 'companypointTrigger',
                'route'         => $this->generateUrl('mautic_company_pointtrigger_action', ['objectAction' => 'new']),
            ],
        ]);
    }

    public function editAction(Request $request, int|string $objectId, bool $ignorePost = false): Response
    {
        $entity = $this->triggerModel->getEntity((int) $objectId);

        if (null === $entity) {
            return $this->postActionRedirect(array_merge($this->getPostActionVars(), [
                'flashes' => [$this->getNotFoundFlash($objectId)],
            ]));
        }

        if (!$this->security->isGranted('point:triggers:edit')) {
            $this->throwAccessDenied();
        }

        if ($this->triggerModel->isLocked($entity)) {
            return $this->isLocked($this->getPostActionVars(), $entity, 'company_points.trigger');
        }

        $session   = $request->getSession();
        $sessionId = (int) $entity->getId();
        $form      = $this->triggerModel->createForm($entity, $this->formFactory, $this->generateUrl('mautic_company_pointtrigger_action', ['objectAction' => 'edit', 'objectId' => $sessionId]));
        $form->get('sessionId')->setData($sessionId);

        // Reload the events from the entity unless the submitted form has to show the edited events again.
        $cleanSlate = true;

        if (!$ignorePost && 'POST' === $request->getMethod()) {
            $valid = false;
            if (!$cancelled = $this->isFormCancelled($form)) {
                $deletedEvents = $session->get(self::getEventsSessionKey($sessionId, 'deleted'), []);
                $events        = array_diff_key($session->get(self::getEventsSessionKey($sessionId), []), array_flip($deletedEvents));

                if ($valid = $this->isFormValid($form)) {
                    if ([] === $events) {
                        $form->addError(new FormError($this->translator->trans('mautic.core.value.required', [], 'validators')));
                        $valid = false;
                    } else {
                        $this->triggerModel->setEvents($entity, $events);
                        $this->triggerModel->saveEntity($entity, $this->getFormButton($form, ['buttons', 'save'])->isClicked());
                        $this->triggerModel->deleteEvents($deletedEvents);

                        $this->addFlashMessage('mautic.core.notice.updated', [
                            '%name%'      => $entity->getName(),
                            '%menu_link%' => 'mautic_company_pointtrigger_index',
                            '%url%'       => $this->generateUrl('mautic_company_pointtrigger_action', ['objectAction' => 'edit', 'objectId' => $sessionId]),
                        ]);
                    }
                }

                $cleanSlate = $valid;
            } else {
                $this->triggerModel->unlockEntity($entity);
            }

            if ($cancelled || ($valid && $this->getFormButton($form, ['buttons', 'save'])->isClicked())) {
                $this->clearSessionComponents($request, $sessionId);

                return $this->postActionRedirect($this->getPostActionVars());
            }
        } else {
            $this->triggerModel->lockEntity($entity);
        }

        if ($cleanSlate) {
            $this->clearSessionComponents($request, $sessionId);

            $triggerEvents = [];
            foreach ($entity->getEvents() as $event) {
                $triggerEvents[$event->getId()] = $event->convertToArray();
            }
            $session->set(self::getEventsSessionKey($sessionId), $triggerEvents);
        }

        return $this->delegateView([
            'viewParameters' => [
                'events'        => $this->triggerModel->getEvents(),
                'triggerEvents' => $session->get(self::getEventsSessionKey($sessionId), []),
                'deletedEvents' => $session->get(self::getEventsSessionKey($sessionId, 'deleted'), []),
                'entity'        => $entity,
                'form'          => $form->createView(),
                'sessionId'     => $sessionId,
            ],
            'contentTemplate' => '@LeuchtfeuerAccountBasedMarketingAbm/CompanyTrigger/form.html.twig',
            'passthroughVars' => [
                'activeLink'    => '#mautic_company_pointtrigger_index',
                'mauticContent' => 'companypointTrigger',
                'route'         => $this->generateUrl('mautic_company_pointtrigger_action', ['objectAction' => 'edit', 'objectId' => $sessionId]),
            ],
        ]);
    }

    /**
     * @param int|string $objectId
     */
    public function cloneAction(Request $request, $objectId): Response
    {
        $entity = $this->triggerModel->getEntity((int) $objectId);
        if (null === $entity) {
            return $this->newAction($request);
        }

        if (!$this->security->isGranted('point:triggers:create')) {
            $this->throwAccessDenied();
        }

        $triggerEvents = [];
        foreach ($entity->getEvents() as $event) {
            $key                 = 'new'.bin2hex(random_bytes(20));
            $triggerEvents[$key] = array_merge($event->convertToArray(), ['id' => $key]);
        }

        $clone = clone $entity;
        $clone->setIsPublished(false);

        return $this->newAction($request, $clone, $triggerEvents);
    }

    public function deleteAction(Request $request, int|string $objectId): Response
    {
        $flashes = [];

        if (Request::METHOD_POST === $request->getMethod()) {
            $entity = $this->triggerModel->getEntity((int) $objectId);

            if (null === $entity) {
                $flashes[] = $this->getNotFoundFlash($objectId);
            } elseif (!$this->security->isGranted('point:triggers:delete')) {
                $this->throwAccessDenied();
            } elseif ($this->triggerModel->isLocked($entity)) {
                return $this->isLocked($this->getPostActionVars(), $entity, 'company_points.trigger');
            } else {
                $this->triggerModel->deleteEntity($entity);

                $flashes[] = [
                    'type'    => 'notice',
                    'msg'     => 'mautic.core.notice.deleted',
                    'msgVars' => ['%name%' => $entity->getName(), '%id%' => $objectId],
                ];
            }
        }

        return $this->postActionRedirect(array_merge($this->getPostActionVars(), ['flashes' => $flashes]));
    }

    public function batchDeleteAction(Request $request): Response
    {
        $flashes = [];

        if (Request::METHOD_POST === $request->getMethod()) {
            $deleteIds = [];

            foreach ((array) json_decode((string) $request->query->get('ids', '[]'), true) as $objectId) {
                $entity = $this->triggerModel->getEntity((int) $objectId);

                if (null === $entity) {
                    $flashes[] = $this->getNotFoundFlash($objectId);
                } elseif (!$this->security->isGranted('point:triggers:delete')) {
                    $flashes[] = $this->getAccessDeniedFlash();
                } elseif ($this->triggerModel->isLocked($entity)) {
                    $flashes[] = $this->isLocked($this->getPostActionVars(), $entity, 'company_points.trigger', true);
                } else {
                    $deleteIds[] = (int) $objectId;
                }
            }

            if ([] !== $deleteIds) {
                $flashes[] = [
                    'type'    => 'notice',
                    'msg'     => 'mautic.company_points.trigger.notice.batch_deleted',
                    'msgVars' => ['%count%' => count($this->triggerModel->deleteEntities($deleteIds))],
                ];
            }
        }

        return $this->postActionRedirect(array_merge($this->getPostActionVars(), ['flashes' => $flashes]));
    }

    private function clearSessionComponents(Request $request, int|string $sessionId): void
    {
        $session = $request->getSession();
        $session->remove(self::getEventsSessionKey($sessionId));
        $session->remove(self::getEventsSessionKey($sessionId, 'deleted'));
    }

    /**
     * @return array<string, mixed>
     */
    private function getPostActionVars(?int $page = null): array
    {
        $page ??= (int) $this->getCurrentRequest()->getSession()->get('mautic.company_points.trigger.page', 1);

        return [
            'returnUrl'       => $this->generateUrl('mautic_company_pointtrigger_index', ['page' => $page]),
            'viewParameters'  => ['page' => $page],
            'contentTemplate' => self::class.'::indexAction',
            'passthroughVars' => [
                'activeLink'    => '#mautic_company_pointtrigger_index',
                'mauticContent' => 'companypointTrigger',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getNotFoundFlash(int|string $objectId): array
    {
        return [
            'type'    => 'error',
            'msg'     => 'mautic.company_points.trigger.error.notfound',
            'msgVars' => ['%id%' => $objectId],
        ];
    }
}
