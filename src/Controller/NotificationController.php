<?php

namespace App\Controller;

use App\Attribute\PageTitle;
use App\Service\AccountDeletionRequestService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Console\Command\LockableTrait;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/notification', name: 'notification_')]
final class NotificationController extends AbstractController
{
    use LockableTrait;

    public function __construct(
        private readonly AccountDeletionRequestService
            $accountDeletionRequestService
    ) {
    }

    #[Route(
        '/cancel/{token}',
        name: 'cancel',
        methods: ['GET', 'POST']
    )]
    #[PageTitle(
        title:'Annuler une demandes',
        section:'Notification'
    )]
    public function cancel(
        string $token,
        Request $request
    ): Response {
        $notification = $this->accountDeletionRequestService
            ->findByCancellationToken($token);

        if ($notification === null) {
            throw $this->createNotFoundException(
                'Ce lien est invalide ou a déjà été utilisé.'
            );
        }

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid(
                'notification-cancel-' . $token,
                $request->request->getString('_token')
            )) {
                throw $this->createAccessDeniedException(
                    'Jeton CSRF invalide.'
                );
            }

            if (!$this->lock('app:notifications:process')) {
                return new Response(
                    'Traitement en cours. Veuillez réessayer.',
                    Response::HTTP_CONFLICT
                );
            }

            try {
                $this->accountDeletionRequestService
                    ->cancel($token);
            } finally {
                $this->release();
            }

            return $this->render(
                'notification/cancelled.html.twig'
            );
        }

        return $this->render(
            'notification/cancel.html.twig',
            ['token' => $token]
        );
    }
}
