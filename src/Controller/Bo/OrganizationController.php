<?php

namespace App\Controller\Bo;

use App\Attribute\PageTitle;
use App\Entity\Organization;
use App\Entity\User;
use App\Form\OrganizationType;
use App\Repository\OrganizationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/bo/organisations', name:'bo_organization_')]
#[IsGranted(User::ROLE_SUPER_ADMIN)]
final class OrganizationController extends AbstractController
{
    #[Route(name: 'index', methods: ['GET'])]
    #[PageTitle(
        title:'Liste des organization',
        section:'Organisations'
    )]
    public function index(OrganizationRepository $repository, #[CurrentUser] User $user): Response
    {
        return $this->render('bo/organization/index.html.twig', [
            'organizations' => $repository->createQueryFindWithConditions($user)->getQuery()->getResult(),
        ]);
    }

    #[Route('/creer', name: 'new', methods: ['GET', 'POST'])]
    #[PageTitle(
        title:'Créer un oganisation',
        section:'Organisations'
    )]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $entity = new Organization();
        $form = $this->createForm(OrganizationType::class, $entity);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($entity);
            $entityManager->flush();

            return $this->redirectToRoute('bo_organization_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('bo/organization/new.html.twig', [
            'entity' => $entity,
            'form' => $form,
            'action' => $this->generateUrl('bo_organization_new')
        ]);
    }

    #[Route('/async-creer', name: 'async_new', methods: ['GET', 'POST'])]
    public function newAsync(Request $request, EntityManagerInterface $entityManager): Response
    {
        $entity = new Organization();
        $form = $this->createForm(OrganizationType::class, $entity);
        $form->handleRequest($request);
        $response = null;

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->persist($entity);
            $entityManager->flush();
            $response = $this->json($entity, JsonResponse::HTTP_CREATED, context:['groups' => ['organization:create']]);
        }
        if ($response === null) {
            $response =  $this->render('bo/components/_form-organization.html.twig', [
                'entity' => $entity,
                'form' => $form,
                'action' => $this->generateUrl('bo_organization_async_new')
            ]);
        }

        return $response;
    }

    #[Route('/{id}/edit', name: 'edit', methods: ['GET', 'POST'])]
    #[PageTitle(
        title:'Editer l\'organization',
        section:'Organisations'
    )]
    public function edit(Request $request, Organization $entity, EntityManagerInterface $entityManager): Response
    {
        $form = $this->createForm(OrganizationType::class, $entity);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $entityManager->flush();

            return $this->redirectToRoute('bo_organization_index', [], Response::HTTP_SEE_OTHER);
        }

        return $this->render('bo/organization/edit.html.twig', [
            'entity' => $entity,
            'form' => $form,
            'action' => $this->generateUrl('bo_organization_edit', ['id' => $entity->getId()])
        ]);
    }
}
