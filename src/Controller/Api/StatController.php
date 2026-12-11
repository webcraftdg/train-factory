<?php

namespace App\Controller\Api;

use App\Entity\User;
use App\Form\Api\ApiStatType;
use App\Repository\BlockRepository;
use App\Repository\ExerciseRepository;
use App\Repository\SessionRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Routing\Attribute\Route;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api/stats', name: 'api_stats_')]
#[IsGranted(User::ROLE_CREATOR)]
final class StatController extends AbstractController
{
    /**
     * login
     *
     * @return void
     */
    #[Route('', name: 'index', methods:['GET'])]
    #[OA\Get(
        path:'/api/stats',
        summary:'Statistic',
        tags:['Statistic'],
        responses: [
            new OA\Response(
                response:200,
                description: 'Statistiques',
                content: new Model(type:ApiStatType::class)
            )
        ]
    )]
    public function index(
        SessionRepository $sessionRepository,
        BlockRepository $blockRepository,
        ExerciseRepository $exerciseRepository,
        #[CurrentUser] $user
    ): JsonResponse {
        return $this->json([
            'nbSessions' => $sessionRepository->createQueryFindWithConditions($user)->select('count(s.id)')->getQuery()->getSingleScalarResult(),
            'nbExercises' => $exerciseRepository->createQueryFindWithConditions($user)->select('count(e.id)')->getQuery()->getSingleScalarResult(),
            'nbBlocks' => $blockRepository->createQueryFindWithConditions($user)->select('count(b.id)')->getQuery()->getSingleScalarResult(),
        ]);
    }
}

