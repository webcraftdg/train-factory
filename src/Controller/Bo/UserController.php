<?php

namespace App\Controller\Bo;

use App\Attribute\PageTitle;
use App\Entity\User;
use App\Form\RegistrationFormType;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use App\Exception\HttpException;
use App\Repository\NotificationRepository;
use App\Security\Voter\UserVoter;
use App\Service\AccountDeletionRequestService;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/bo/users', name:'bo_user_')]
#[IsGranted(User::ROLE_SUPER_ADMIN)]
final class UserController extends AbstractController
{
    #[Route(name: 'index', methods: ['GET'])]
    #[PageTitle(
        title:'Liste des utilisateurs',
        section:'Utilisateurs'
    )]
    public function index(
        UserRepository $repository,
        NotificationRepository $notificationRepository,
        #[CurrentUser] User $currentUser
    ): Response {
        return $this->render('bo/user/index.html.twig', [
            'users' => $repository
                ->createQueryFindWithConditions()
                ->getQuery()
                ->getResult(),
            'accountDeletionRequests' => $notificationRepository
                ->findPendingAccountDeletionRequests($currentUser),
        ]);
    }

    #[Route('/creer', name: 'new', methods: ['GET', 'POST'])]
    #[PageTitle(
        title:'Créer un utilisateur',
        section:'Utilisateurs'
    )]
    public function new(Request $request, UserPasswordHasherInterface $userPasswordHasher, EntityManagerInterface $entityManager): Response
    {
        $entity = new User();
        $form = $this->createForm(RegistrationFormType::class, $entity);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
             /** @var string $plainPassword */
            $plainPassword = $form->get('plainPassword')->getData();
            if(empty($plainPassword) === false) {
                // encode the plain password
                $entity->setPassword($userPasswordHasher->hashPassword($entity, $plainPassword));
            }
            $entityManager->persist($entity);
            $entityManager->flush();

            return $this->redirectToRoute('bo_user_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('bo/user/new.html.twig', [
            'entity' => $entity,
            'form' => $form,
            'action' => $this->generateUrl('bo_user_new')
        ]);
    }

    #[Route('/async-creer', name: 'async_new', methods: ['GET', 'POST'])]
    public function newAsync(Request $request, UserPasswordHasherInterface $userPasswordHasher, EntityManagerInterface $entityManager): Response
    {
        $entity = new User();
        $form = $this->createForm(RegistrationFormType::class, $entity);
        $form->handleRequest($request);
        $response = null;

        if ($form->isSubmitted() && $form->isValid()) {
                 /** @var string $plainPassword */
            $plainPassword = $form->get('plainPassword')->getData();
            if(empty($plainPassword) === false) {
                // encode the plain password
                $entity->setPassword($userPasswordHasher->hashPassword($entity, $plainPassword));
            }
            $entityManager->persist($entity);
            $entityManager->flush();
            $response = $this->json($entity, JsonResponse::HTTP_CREATED, context:['groups' => ['user:create']]);
        }
        if ($response === null) {
            $response =  $this->render('bo/components/_form-user.html.twig', [
                'entity' => $entity,
                'form' => $form,
                'action' => $this->generateUrl('bo_user_async_new')
            ]);
        }

        return $response;
    }

    #[Route('/{id}/editer', name: 'edit', methods: ['GET', 'POST'])]
    #[PageTitle(
        title:'Editer un utilisateur',
        section:'Utilisateurs'
    )]
    public function edit(
        Request $request,
        User $entity,
        EntityManagerInterface $entityManager,
        UserPasswordHasherInterface $userPasswordHasher): Response
    {
        $form = $this->createForm(
            RegistrationFormType::class,
            $entity,
            ['is_edit' => true]
        );
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $plainPassword = $entity->getPlainPassword();

            if ($plainPassword !== null) {
                $entity->setPassword(
                    $userPasswordHasher->hashPassword(
                        $entity,
                        $plainPassword
                    )
                );

                $entity->setPlainPassword(null);
            }
            $entityManager->flush();

            return $this->redirectToRoute('bo_user_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('bo/user/edit.html.twig', [
            'entity' => $entity,
            'form' => $form,
            'action' => $this->generateUrl('bo_user_edit', ['id' => $entity->getId()])
        ]);
    }

    #[Route(
        '/{id}/request-deletion/{notificationId}/cancel',
        name: 'cancel_deletion',
        methods: ['POST']
    )]
    #[IsGranted(UserVoter::CANCEL_DELETION, subject: 'entity')]
    public function cancelDeletion(
        User $entity,
        int $notificationId,
        Request $request,
        AccountDeletionRequestService $accountDeletionRequestService
    ): Response {
        if (!$this->isCsrfTokenValid(
            'cancel-account-deletion-'.$entity->getId().'-'.$notificationId,
            $request->request->getString('_token')
        )) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        if ($request->request->getString('confirmed') !== '1') {
            $this->addFlash(
                'error',
                'Vous devez confirmer que l’utilisateur a demandé l’annulation.'
            );

            return $this->redirectToRoute(
                'bo_user_index',
                [],
                Response::HTTP_SEE_OTHER
            );
        }

        try {
            $accountDeletionRequestService->cancelByAdministrator(
                $entity,
                $notificationId
            );

            $this->addFlash(
                'success',
                'La demande de suppression a été annulée et le compte réactivé.'
            );

        } catch (HttpException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }

        return $this->redirectToRoute(
            'bo_user_index',
            [],
            Response::HTTP_SEE_OTHER
        );
    }

}
