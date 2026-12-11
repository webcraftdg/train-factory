<?php

namespace App\Controller\Api;

use Gesdinet\JWTRefreshTokenBundle\Model\RefreshTokenManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Routing\Attribute\Route;
use OpenApi\Attributes as OA;
use OpenApi\Attributes\JsonContent;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Attribute\IsGranted;

final class AuthenticationController extends AbstractController
{
    /**
     * login
     *
     * @return void
     */
    #[Route('/api/login', name: 'app_authentication_login', methods:['POST'])]
    #[OA\Post(
        path:'/api/login',
        summary:'Connexion utilisateur',
        tags:['Authentication'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                required: ['email', 'password'],
                properties: [
                    new OA\Property(
                        property: 'email',
                        type: 'string',
                        format: 'email'
                    ),
                    new OA\Property(
                        property: 'password',
                        type: 'string',
                        format: 'password'
                    ),
                ]
            )
        ),
        responses: [
            new OA\Response(
                response:200,
                description: 'Connexion',
                content:new JsonContent(
                    type:'array',
                    items:new OA\Items(
                        properties: [
                            new OA\Property(property:'token', type:'string')
                        ]
                    )
                )
            )
        ]
    )]
    public function login()
    {}

     /**
     * login
     *
     * @return void
     */
    #[Route('/api/logout', name: 'app_authentication_logout', methods:['POST'])]
    #[IsGranted('IS_AUTHENTICATED')]
    #[OA\Post(
        path:'/api/logout',
        summary:'déconnexion utilisateur',
        tags:['Authentication'],
        responses: [
            new OA\Response(
                response:204,
                description: 'No content',
            )
        ]
    )]
    public function logout(Request $request, RefreshTokenManagerInterface $refreshTokenManager) : Response
    {
        $token = $request->cookies->get('refresh_token');
        $refreshToken = ($token !== null) ? $refreshTokenManager->get($token) : null;
        if ($refreshToken !== null) {
            $refreshTokenManager->delete($refreshToken);
        }
        $response = new Response(null, Response::HTTP_NO_CONTENT);
        $response->headers->clearCookie('refresh_token', '/api');
        return $response;
    }
}

