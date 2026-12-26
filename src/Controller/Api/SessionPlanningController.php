<?php

namespace App\Controller\Api;

use App\Entity\Session;
use App\Entity\SessionPlanning;
use App\Entity\User;
use App\Form\Api\ApiSessionType;
use App\Form\Api\ApiSessionPlanningType;
use App\Repository\SessionPlanningRepository;
use App\Security\Voter\ResourceVoter;
use App\Service\Api\FormErrorFormatter;
use App\Service\BlockResolver;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;
use OpenApi\Attributes as OA;
use Nelmio\ApiDocBundle\Attribute\Model;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api/session/plannings', name: 'api_session_plannings_')]
#[IsGranted('IS_AUTHENTICATED')]
final class SessionPlanningController extends AbstractController
{

  public function __construct(
        private SessionPlanningRepository $sessionPlanningRepository,
        private EntityManagerInterface $entityManager,
        private FormFactoryInterface $formFactory,
        private FormErrorFormatter $formErrorFormatter
    )
    {
    }

    #[Route('', name: 'list', methods:['GET'])]
    #[IsGranted(User::ROLE_TRAINEE)]
    #[OA\Get(
        path: '/api/session/plannings',
        summary: 'Liste des plannifications',
        tags:['Plannifications'],
        responses: [
             new OA\Response(
                response: 200,
                description: 'Liste des plannifications',
                content: new OA\JsonContent(
                    type: 'array',
                    items: new OA\Items(
                        ref: new Model(
                            type: SessionPlanning::class,
                            groups: ['sessionPlanning:detail']
                        )
                    )
                )
            )
        ]
    )]
    public function list(#[CurrentUser] $user): JsonResponse
    {
        $entities = $this->sessionPlanningRepository->createQueryFindWithConditions($user)->getQuery()->getResult();
        return $this->json($entities, JsonResponse::HTTP_OK, context:['groups' => ['sessionPlanning:detail']]);
    }

    #[Route('/{id}', name: 'get', methods:['GET'])]
    #[IsGranted(ResourceVoter::VIEW, subject:'entity')]
    #[OA\Get(
        path: '/api/session/plannings/{id}',
        summary: 'Lit une plannification',
        tags:['Plannifications'],
        responses: [
            new OA\Response(
                response:200,
                description: 'Lecture',
                content: new Model(type:SessionPlanning::class, groups:['sessionPlanning:detail'])
            ),
             new OA\Response(
                response:404,
                description: 'Non trouvé',
            )
        ]
    )]
    public function get(SessionPlanning $entity): JsonResponse
    {
        return $this->json($entity, JsonResponse::HTTP_OK, context:['groups' => ['sessionPlanning:detail']]);
    }

    #[Route('', name: 'create', methods:['POST'])]
    #[IsGranted(User::ROLE_CREATOR)]
    #[OA\Post(
        path: '/api/session/plannings',
        summary: 'Créer une plannification',
        tags:['Plannifications'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new Model(type:ApiSessionPlanningType::class)
        ),
        responses: [
            new OA\Response(
                response:201,
                description: 'Created',
                content: new Model(type:SessionPlanning::class, groups:['sessionPlanning:detail'])
            ),
             new OA\Response(
                response:400,
                description: 'Erreur de données',
            )
        ]
    )]
    public function create(Request $request): JsonResponse
    {
        $entity = new SessionPlanning();
        $form = $this->formFactory->create(ApiSessionPlanningType::class, $entity, [
            'validation_groups' => ['Default', 'sessionPlanning:create'],
        ]);
        $jsonContent = json_decode($request->getContent(), true);
        $form->submit($jsonContent, false);
        return $this->managePlannification(form:$form, entity:$entity);
    }

    #[Route('/{id}', name: 'update', methods:['PATCH'])]
    #[IsGranted(ResourceVoter::EDIT, subject:'entity')]
    #[OA\Patch(
        path: '/api/session/plannings/{id}',
        summary: 'Mettre à jour une plannification',
        tags:['Plannifications'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new Model(type:ApiSessionPlanningType::class)
        ),
        responses: [
            new OA\Response(
                response:202,
                description: 'Mise à jour',
                content: new Model(type:SessionPlanning::class, groups:['sessionPlanning:detail'])
            ),
             new OA\Response(
                response:400,
                description: 'Erreur de données',
            )
        ]
    )]
    public function update(SessionPlanning $entity, Request $request): JsonResponse
    {
        $form = $this->formFactory->create(ApiSessionPlanningType::class, $entity, [
            'validation_groups' => ['Default', 'sessionPlanning:update'],
        ]);
        $jsonContent = json_decode($request->getContent(), true);
        $form->submit($jsonContent, false);
        return $this->managePlannification(
            form:$form,
            entity:$entity
        );
    }

    #[Route('/{id}', name: 'delete', methods:['DELETE'])]
    #[IsGranted(ResourceVoter::DELETE, subject:'entity')]
    #[OA\Delete(
        path: '/api/session/plannings/{id}',
        summary: 'Supprimer une séance',
        tags:['Plannifications'],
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
    public function delete(SessionPlanning $entity): JsonResponse
    {
        $this->entityManager->remove($entity);
        $this->entityManager->flush();
        return $this->json(null, JsonResponse::HTTP_NO_CONTENT);
    }

    private function managePlannification(FormInterface $form, SessionPlanning $entity) : Response
    {
        if ($form->isValid() === true) {
            $this->denyAccessUnlessGranted(
                ResourceVoter::VIEW,
                $entity->getSession()
            );
            $this->entityManager->persist($entity);
            $this->entityManager->flush();
            $response = $this->json($entity, JsonResponse::HTTP_CREATED, context:['groups' => ['sessionPlanning:detail']]);
        } else {
            $response = $this->json(['errors' => $this->formErrorFormatter->format($form)], JsonResponse::HTTP_BAD_REQUEST);
        }
        return $response;
    }
}
