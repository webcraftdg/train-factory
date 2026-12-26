<?php

namespace App\Controller\Bo;

use App\Attribute\PageTitle;
use App\Entity\Notification;
use App\Entity\User;
use App\Enum\NotificationActionStatus;
use App\Enum\NotificationStatus;
use App\Enum\NotificationType;
use App\Exception\HttpException;
use App\Repository\NotificationRepository;
use App\Service\NotificationService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Console\Command\LockableTrait;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('bo/notification', name: 'bo_notification_')]
#[IsGranted(User::ROLE_SUPER_ADMIN)]
final class NotificationController extends AbstractController
{
    use LockableTrait;

    public function __construct(
        private NotificationRepository $repository,
        private NotificationService $notificationService,
        private EntityManagerInterface $entityManager
    ) {
    }

    #[Route(name: 'index', methods: ['GET'])]
    #[PageTitle(
        title: 'Liste des notifications',
        section: 'Notifications'
    )]
    public function index(Request $request): Response
    {
        $status = NotificationStatus::tryFrom(
            $request->query->getString('status')
        );
        $actionStatus = NotificationActionStatus::tryFrom(
            $request->query->getString('actionStatus')
        );
        $type = NotificationType::tryFrom(
            $request->query->getString('type')
        );

        return $this->render('bo/notification/index.html.twig', [
            'notifications' => $this->repository->findWithFilters(
                status: $status,
                actionStatus: $actionStatus,
                type: $type
            ),
            'statuses' => NotificationStatus::cases(),
            'actionStatuses' => NotificationActionStatus::cases(),
            'types' => NotificationType::cases(),
            'selected_status' => $status,
            'selected_type' => $type
        ]);
    }

    #[Route('/{id}/relancer', name: 'retry', methods: ['POST'])]
    public function retry(
        Request $request,
        Notification $notification
    ): Response {
        return $this->executeAction(
            $request,
            $notification,
            'retry',
            $this->notificationService->retry(...)
        );
    }

    #[Route('/{id}/annuler', name: 'cancel', methods: ['POST'])]
    public function cancel(
        Request $request,
        Notification $notification
    ): Response {
        return $this->executeAction(
            $request,
            $notification,
            'cancel',
            $this->notificationService->cancel(...)
        );
    }

    private function executeAction(
        Request $request,
        Notification $notification,
        string $action,
        callable $callback
    ): Response {
        if (!$this->isCsrfTokenValid(
            $action.'-notification-'.$notification->getId(),
            $request->getPayload()->getString('_token')
        )) {
            throw $this->createAccessDeniedException(
                'Token CSRF invalide.'
            );
        }

        if (!$this->lock('app:notifications:process')) {
            throw new HttpException(
                'Le traitement des notifications est en cours.',
                Response::HTTP_CONFLICT
            );
        }

        try {
            $this->entityManager->refresh($notification);

            $callback($notification);

            $this->entityManager->flush();

        } catch (\LogicException $exception) {
            throw new HttpException(
                $exception->getMessage(),
                Response::HTTP_CONFLICT,
                $exception
            );
        } finally {
            $this->release();
        }

        return $this->redirectToRoute(
            'bo_notification_index',
            [],
            Response::HTTP_SEE_OTHER
        );
    }

}
