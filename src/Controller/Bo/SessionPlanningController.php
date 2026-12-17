<?php

namespace App\Controller\Bo;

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
        private SessionPlanningRepository $repository
    )
    {
    }
    #[Route(name: 'index', methods: ['GET'])]
    public function index(#[CurrentUser] User $user): Response
    {
        return $this->render('bo/session_planning/index.html.twig', [
            'session_plannings' => $this->repository->createQueryFindWithConditions($user)->getQuery()->getResult(),
        ]);
    }

    #[Route('/new', name: 'new', methods: ['GET', 'POST'])]
    public function new(Request $request, EntityManagerInterface $entityManager, #[CurrentUser] User $user): Response
    {
        $sessionPlanning = new SessionPlanning();
        $form = $this->createForm(SessionPlanningType::class, $sessionPlanning, ['user' => $user]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($sessionPlanning);
            $entityManager->flush();

            return $this->redirectToRoute('bo_session_planning_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('bo/session_planning/new.html.twig', [
            'session_planning' => $sessionPlanning,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'show', methods: ['GET'])]
    public function show(SessionPlanning $sessionPlanning): Response
    {
        return $this->render('session_planning/show.html.twig', [
            'session_planning' => $sessionPlanning,
        ]);
    }

    #[Route('/{id}/edit', name: 'edit', methods: ['GET', 'POST'])]
    public function edit(Request $request, SessionPlanning $sessionPlanning, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(SessionPlanningType::class, $sessionPlanning);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('bo_session_planning_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('session_planning/edit.html.twig', [
            'session_planning' => $sessionPlanning,
            'form' => $form,
        ]);
    }

    #[Route('/{id}', name: 'delete', methods: ['POST'])]
    public function delete(Request $request, SessionPlanning $sessionPlanning, EntityManagerInterface $entityManager): Response
    {
        if ($this->isCsrfTokenValid('delete'.$sessionPlanning->getId(), $request->getPayload()->getString('_token'))) {
            $entityManager->remove($sessionPlanning);
            $entityManager->flush();
        }

        return $this->redirectToRoute('bo_session_planning_index', [], Response::HTTP_SEE_OTHER);
    }
}
