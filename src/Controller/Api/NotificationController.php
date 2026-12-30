<?php

namespace App\Controller\Api;

use App\Entity\User;
use App\Repository\NotificationRepository;
use OpenApi\Attributes as OA;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/notifications', name: 'api_notifications_')]
#[IsGranted(User::ROLE_ADMIN)]
final class NotificationController extends AbstractController
{
    public function __construct(
        private readonly NotificationRepository $notificationRepository
    )
    {
    }

    #[Route(
        '/account-deletion-requests/count',
        name: 'account_deletion_requests_count',
        methods: ['GET']
    )]
    #[OA\Get(
        path: '/api/notifications/account-deletion-requests/count',
        summary: 'Nombre de demandes de suppression en attente',
        tags: ['Notifications'],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Nombre de demandes en attente',
                content: new OA\JsonContent(
                    type: 'object',
                    properties: [
                        new OA\Property(
                            property: 'count',
                            type: 'integer',
                            example: 2
                        )
                    ]
                )
            ),
            new OA\Response(
                response: 403,
                description: 'Accès interdit'
            )
        ]
    )]
    public function countAccountDeletionRequests(
        #[CurrentUser] User $user
    ): JsonResponse
    {
        return $this->json([
            'count' => $this->notificationRepository
                ->countPendingAccountDeletionRequests($user)
        ]);
    }
}
