<?php

namespace App\Controller\Api;

use App\Entity\Notification;
use App\Entity\User;
use App\Form\Api\ApiUserFormType;
use App\Form\Api\ApiAccountDeletionRequestFormType;
use App\Repository\UserRepository;
use App\Security\Voter\UserVoter;
use App\Service\Api\FormErrorFormatter;
use App\Service\OrganizationResolver;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use OpenApi\Attributes as OA;
use Nelmio\ApiDocBundle\Attribute\Model;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormError;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use App\Service\AccountDeletionRequestService;
use App\Exception\HttpException;
use App\Repository\NotificationRepository;
use App\Service\AccountDeletionService;

#[Route('/api/users', name: 'api_users_')]
final class UserController extends AbstractController
{

    public function __construct(
        private UserRepository $userRepository,
        private EntityManagerInterface $entityManager,
        private FormFactoryInterface $formFactory,
        private Security $security,
        private OrganizationResolver $organizationResolver,
        private FormErrorFormatter $formErrorFormatter,
        private AccountDeletionRequestService $accountDeletionRequestService
    )
    {
    }

    #[Route('', name: 'list', methods:['GET'])]
    #[IsGranted(User::ROLE_ADMIN)]
    #[OA\Get(
        path: '/api/users',
        summary: 'Liste des utilisateurs',
        tags:['Utilisateurs'],
        responses: [
            new OA\Response(
                response:200,
                description: 'Liste des utilisateurs',
                content: new Model(type:User::class, groups:['user:list'])
            )
        ]
    )]
    public function list(#[CurrentUser] User $currentUser, NotificationRepository $notificationRepository): JsonResponse
    {
        $users = $this->userRepository->createQueryFindWithConditions()->getQuery()->getResult();
        return $this->json($users, JsonResponse::HTTP_OK, context: [
            'groups' => ['user:list'],
            'accountDeletionRequests' =>
                $notificationRepository
                    ->findPendingAccountDeletionRequests($currentUser)
        ]);
    }

    #[Route('/me', methods: ['GET'])]
    #[IsGranted('IS_AUTHENTICATED')]
    #[OA\Get(
        path: '/api/users/me',
        summary: 'Mon profile',
        tags:['Utilisateurs'],
        responses: [
            new OA\Response(
                response:200,
                description: 'Utilisateur connecté',
                content: new Model(type:User::class, groups:['user:detail'])
            ),
             new OA\Response(
                response:404,
                description: 'Non trouvé',
            )
        ]
    )]
    public function profile(#[CurrentUser] User $user): JsonResponse
    {
        return $this->json($user, 200, [], [
            'groups' => ['user:detail']
        ]);
    }

    #[Route('/{id}', methods: ['GET'])]
    #[IsGranted(UserVoter::VIEW, subject:'user')]
    #[OA\Get(
        path: '/api/users/{id}',
        summary: 'Lire un utilisateur',
        tags:['Utilisateurs'],
        responses: [
            new OA\Response(
                response:200,
                description: 'Get Utilisateur',
                content: new Model(type:User::class, groups:['user:detail'])
            ),
             new OA\Response(
                response:404,
                description: 'Non trouvé',
            )
        ]
    )]
    public function get(User $user): JsonResponse
    {
        return $this->json($user, 200, [], [
            'groups' => ['user:detail']
        ]);
    }

    #[Route('', name: 'create', methods:['POST'])]
    #[IsGranted(User::ROLE_ADMIN)]
    #[OA\Post(
        path: '/api/users',
        summary: 'Créer un utilisateurs',
        tags:['Utilisateurs'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new Model(type:ApiUserFormType::class)
        ),
        responses: [
            new OA\Response(
                response:201,
                description: 'Created',
                content: new Model(type:User::class, groups:['user:detail'])
            ),
             new OA\Response(
                response:400,
                description: 'Erreur de données',
            )
        ]
    )]
    public function create(Request $request, UserPasswordHasherInterface $userPassordHasher, #[CurrentUser] User $currentUser): JsonResponse
    {
        $user = new User();
        $isSuperAdmin = $this->security->isGranted(User::ROLE_SUPER_ADMIN);
        $formUser = $this->formFactory->create(ApiUserFormType::class, $user, [
            'validation_groups' => ['Default', 'user:create'],
            'is_super_admin' => $isSuperAdmin,
            'is_admin' => $this->security->isGranted(User::ROLE_ADMIN)
        ]);
        $jsonContent = json_decode($request->getContent(), true);
        $formUser->submit($jsonContent, false);
        $organization = $currentUser->getOrganization();
        if ($isSuperAdmin === true) {
            $organization = $user->getOrganization();
            if ($organization === null && !empty($jsonContent['plainOrganization'])) {
                $organization = $this->organizationResolver->resolve(
                    $jsonContent['plainOrganization']
                );
            }
        }
        if ($organization === false) {
            $formUser->addError(
                new FormError('Cette organisation existe déjà.')
            );
        } elseif ($organization === null) {
            $formUser->addError(
                new FormError('L’organisation est absente.')
            );
        }
        if ($formUser->isValid() === true) {
            $user->setPassword($userPassordHasher->hashPassword($user, $user->getPlainPassword()));
            $user->setOrganization($organization);
            $this->entityManager->persist($user);
            $this->entityManager->flush();
            $response = $this->json($user, JsonResponse::HTTP_CREATED, context:['groups' => ['user:detail']]);
        } else {
            $response = $this->json($this->formErrorFormatter->format($formUser), JsonResponse::HTTP_BAD_REQUEST);
        }
        return $response;
    }

    #[Route('/{id}', name: 'update', methods:['PATCH'])]
    #[IsGranted(UserVoter::EDIT, subject:'user')]
    #[OA\Patch(
        path: '/api/users/{id}',
        summary: 'Mettre à jour un utilisateur',
        tags:['Utilisateurs'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new Model(type:ApiUserFormType::class)
        ),
        responses: [
            new OA\Response(
                response:202,
                description: 'Mise à jour',
                content: new Model(type:User::class, groups:['user:detail'])
            ),
             new OA\Response(
                response:400,
                description: 'Erreur de données',
            )
        ]
    )]
    public function update(User $user, Request $request, UserPasswordHasherInterface $userPassordHasher): JsonResponse
    {
        $isSuperAdmin = $this->security->isGranted(User::ROLE_SUPER_ADMIN);
        $formUser = $this->formFactory->create(ApiUserFormType::class, $user, [
            'validation_groups' => ['Default', 'user:update'],
            'is_super_admin' => $isSuperAdmin,
            'is_admin' => $this->security->isGranted(User::ROLE_ADMIN)
        ]);
        $jsonContent = json_decode($request->getContent(), true);

        $formUser->submit($jsonContent, false);
        if ($formUser->isValid() === true) {
            $plainPassword = $user->getPlainPassword();
            if ($plainPassword !== null && $plainPassword !== '') {
                $user->setPassword(
                    $userPassordHasher->hashPassword($user, $plainPassword)
                );
            }
            $this->entityManager->persist($user);
            $this->entityManager->flush();
            $response = $this->json($user, JsonResponse::HTTP_ACCEPTED, context:['groups' => ['user:detail']]);
        } else {
            $response = $this->json($this->formErrorFormatter->format($formUser), JsonResponse::HTTP_BAD_REQUEST);
        }
        return $response;
    }

    #[Route('/{id}', name: 'delete', methods:['DELETE'])]
    #[IsGranted(UserVoter::DELETE, subject:'user')]
    #[OA\Delete(
        path: '/api/users/{id}',
        summary: 'Supprimer un utilisateur',
        tags:['Utilisateurs'],
        responses: [
            new OA\Response(
                response:204,
                description: 'No content',
            ),
             new OA\Response(
                response:404,
                description: 'Non trouvé',
            )
        ]
    )]
    public function delete(
        User $user,
        #[CurrentUser] User $currentUser,
        AccountDeletionService $accountDeletionService
    ): JsonResponse {
        try {
            $accountDeletionService->delete($user, $currentUser);

            $response = $this->json(
                null,
                JsonResponse::HTTP_NO_CONTENT
            );
        } catch (HttpException $exception) {
            $response = $this->json(
                ['message' => $exception->getMessage()],
                $exception->getCode()
            );
        }

        return $response;
    }

    #[Route('/{id}/request-deletion', name: 'request-deletion', methods:['POST'])]
    #[IsGranted(UserVoter::REQUEST_DELETION, subject:'user')]
    #[OA\Post(
        path: '/api/users/{id}/request-deletion',
        summary: 'Demander la suppression',
        tags:['Utilisateurs'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new Model(type:ApiAccountDeletionRequestFormType::class)
        ),
        responses: [
            new OA\Response(
                response:201,
                description: 'Demande de suppression',
                content: new Model(type:Notification::class, groups:['notification:detail'])
            ),
            new OA\Response(
                response:409,
                description: 'Demande déjà en cours pour cet utilisateur',
            ),
             new OA\Response(
                response:400,
                description: 'Erreur de données',
            )
        ]
    )]
    public function requestDeletion(
        User $user,
        Request $request
        ): JsonResponse
    {
        $form = $this->formFactory->create(ApiAccountDeletionRequestFormType::class, null, [
            'validation_groups' => ['Default', 'notification:create'],
        ]);
        $jsonContent = json_decode($request->getContent(), true);
        $form->submit($jsonContent);
        if ($form->isSubmitted() && $form->isValid()) {
           try {
                $notification = $this->accountDeletionRequestService->create(user: $user);

                $response = $this->json(
                    $notification,
                    JsonResponse::HTTP_CREATED,
                    context: ['groups' => ['notification:detail']]
                );

            } catch (HttpException $exception) {
                $response = $this->json(
                    ['message' => $exception->getMessage()],
                    $exception->getCode()
                );
            }

        } else {
            $response = $this->json($this->formErrorFormatter->format($form), JsonResponse::HTTP_BAD_REQUEST);
        }
        return $response;
    }

    #[Route(
        '/{id}/request-deletion/{notificationId}/cancel',
        name: 'cancel-deletion',
        methods: ['POST']
    )]
    #[IsGranted(UserVoter::CANCEL_DELETION, subject: 'user')]
    #[OA\Post(
        path: '/api/users/{id}/request-deletion/{notificationId}/cancel',
        summary: 'Annuler une demande de suppression de compte',
        tags: ['Utilisateurs'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['confirmed'],
                properties: [
                    new OA\Property(
                        property: 'confirmed',
                        type: 'boolean',
                        example: true
                    )
                ]
            )
        ),
        responses: [
            new OA\Response(response: 204, description: 'Demande annulée'),
            new OA\Response(response: 400, description: 'Confirmation obligatoire'),
            new OA\Response(response: 403, description: 'Accès interdit'),
            new OA\Response(response: 404, description: 'Utilisateur introuvable'),
            new OA\Response(response: 409, description: 'Demande qui n’est plus en cours')
        ]
    )]
    public function cancelDeletion(
        User $user,
        int $notificationId,
        Request $request
    ): JsonResponse {
        $data = json_decode($request->getContent(), true);

        if (!is_array($data) || ($data['confirmed'] ?? null) !== true) {
            return $this->json(
                ['message' => 'Vous devez confirmer que l’utilisateur a demandé l’annulation.'],
                JsonResponse::HTTP_BAD_REQUEST
            );
        }

        try {
            $this->accountDeletionRequestService->cancelByAdministrator(
                $user,
                $notificationId
            );

            $response = $this->json(null, JsonResponse::HTTP_NO_CONTENT);

        } catch (HttpException $exception) {
            $response = $this->json(
                ['message' => $exception->getMessage()],
                $exception->getCode()
            );
        }

        return $response;
    }
}
