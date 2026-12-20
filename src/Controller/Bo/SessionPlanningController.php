<?php

namespace App\Controller\Bo;

use App\Attribute\PageTitle;
use App\Entity\SessionPlanning;
use App\Entity\User;
use App\Form\SessionPlanningType;
use App\Repository\SessionPlanningRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('bo/session/planning', name:'bo_session_planning_')]
#[IsGranted(User::ROLE_SUPER_ADMIN)]
final class SessionPlanningController extends AbstractController
{

    public function __construct(
        private SessionPlanningRepository $repository,
        private EntityManagerInterface $entityManager
    )
    {
    }

    #[Route(name: 'index', methods: ['GET'])]
    #[PageTitle(
        title:'Liste de la plannification',
        section:'Plannification'
    )]
    public function index(#[CurrentUser] User $user): Response
    {
        return $this->render('bo/session_planning/index.html.twig', [
            'session_plannings' => $this->repository->createQueryFindWithConditions($user)->getQuery()->getResult(),
        ]);
    }

    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    #[PageTitle(
        title:'Créer une plannification',
        section:'Plannification'
    )]
    public function new(Request $request, #[CurrentUser] User $user): Response
    {
        $sessionPlanning = new SessionPlanning();
        $form = $this->createForm(SessionPlanningType::class, $sessionPlanning, [
            'user' => $user,
            'validation_groups' => ['sessionPlanning:create']
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->persist($sessionPlanning);
            $this->entityManager->flush();

            return $this->redirectToRoute('bo_session_planning_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('bo/session_planning/new.html.twig', [
            'session_planning' => $sessionPlanning,
            'form' => $form,
        ]);
    }

    #[Route('/{id}/edit', name: 'edit', methods: ['GET', 'POST'])]
    #[PageTitle(
        title:'Editer une plannification',
        section:'Plannification'
    )]
    public function edit(Request $request, SessionPlanning $sessionPlanning, #[CurrentUser] User $user): Response
    {
        $form = $this->createForm(
            SessionPlanningType::class,
            $sessionPlanning,
            [
                'user' => $user,
                'validation_groups' => ['sessionPlanning:update']
            ]
        );
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $this->entityManager->flush();

            return $this->redirectToRoute('bo_session_planning_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('bo/session_planning/edit.html.twig', [
            'session_planning' => $sessionPlanning,
            'form' => $form,
        ]);
    }

    #[Route('/{id}/supprimer', name: 'delete', methods: ['DELETE'])]
    public function delete(Request $request, SessionPlanning $sessionPlanning, EntityManagerInterface $entityManager): Response
    {
        if (!$this->isCsrfTokenValid(
            'delete-session_planning-'.$sessionPlanning->getId(),
            $request->getPayload()->getString('_token')
        )) {
            throw $this->createAccessDeniedException('Token CSRF invalide.');
        }

        $entityManager->remove($sessionPlanning);
        $entityManager->flush();

        return new Response(null, Response::HTTP_NO_CONTENT);
    }
}
