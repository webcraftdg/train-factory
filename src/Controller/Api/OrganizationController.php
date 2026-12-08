<?php

namespace App\Controller\Api;

use App\Entity\Organization;
use App\Entity\User;
use App\Repository\OrganizationRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Routing\Attribute\Route;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/organizations', name: 'api_organizations_')]
final class OrganizationController extends AbstractController
{

     public function __construct(
        private OrganizationRepository $organizationRepository,
        private Security $security
    )
    {
    }
    /**
     * login
     *
     * @return void
     */
    #[Route('', name: 'index', methods:['GET'])]
    #[IsGranted(User::ROLE_SUPER_ADMIN)]
    #[OA\Get(
        path:'/api/organizations',
        summary:'Organizations',
        tags:['Organizations'],
        parameters: [
            new OA\Parameter(
                name: 'name',
                in: 'query',
                description: 'Nom ou partie du nom de l’organisation',
                required: false,
                schema: new OA\Schema(type: 'string'),
                example: 'Club'
            )
        ],
        responses: [
            new OA\Response(
            response: 200,
            description: 'Liste des organisations',
            content: new OA\JsonContent(
                type: 'array',
                items: new OA\Items(
                    ref: new Model(
                        type: Organization::class,
                        groups: ['organization:detail']
                    )
                )
            )
            )
        ]
    )]
    public function index(
        Request $request
    ): JsonResponse
    {
        $searchName = $request->query->get('name', null);
        $user = $this->security->getUser();
        $params = [];
        if( $searchName !== null) {
            $params['like'] = ['name' => $searchName, 'description' => $searchName];
        }
        $organizations = $this->organizationRepository->createQueryFindWithConditions($user, $params)->getQuery()->getResult();
        return $this->json($organizations, JsonResponse::HTTP_OK, context:['groups' => ['organization:detail']]);
    }
}

