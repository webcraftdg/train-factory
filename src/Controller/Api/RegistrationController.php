<?php

namespace App\Controller\Api;

use App\Entity\Organization;
use App\Entity\User;
use App\Form\Api\RegistrationFormType;
use App\Repository\OrganizationRepository;
use App\Repository\UserRepository;
use App\Service\Api\FormErrorFormatter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormFactoryInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use OpenApi\Attributes as OA;
use Nelmio\ApiDocBundle\Attribute\Model;
use Symfony\Component\Form\FormError;

#[Route('/api/register', name: 'api_registration_')]
final class RegistrationController extends AbstractController
{

  public function __construct(
        private EntityManagerInterface $entityManager,
        private OrganizationRepository $organizationRepository,
        private FormErrorFormatter $formErrorFormatter,
        private FormFactoryInterface $formFactory
    )
    {
    }


    #[Route('', name: 'register', methods:['POST'])]
    #[OA\Post(
        path: '/api/register',
        summary: 'Créer un utilisateurs',
        tags:['Registration'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new Model(type:RegistrationFormType::class)
        ),
        responses: [
            new OA\Response(
                response:201,
                description: 'Created',
                content: new Model(type:User::class, groups:['user:registration'])
            ),
             new OA\Response(
                response:400,
                description: 'Erreur de données',
            )
        ]
    )]
    public function create(Request $request, UserPasswordHasherInterface $userPassordHasher): JsonResponse
    {
        $user = new User();
        $formUser = $this->formFactory->create(RegistrationFormType::class, $user, [
            'validation_groups' => ['Default', 'user:registration'],
        ]);
        $jsonContent = json_decode($request->getContent(), true);
        $formUser->submit($jsonContent, false);
        $organization = false;
        if (isset($jsonContent['plainOrganization']) === true) {
            $organization = $this->manageOrganization($jsonContent['plainOrganization']);
            if ($organization === false) {
                $formUser->get('plainOrganization')->addError(
                    new FormError(
                        'Cette organisation existe déjà. Si vous souhaitez la rejoindre, veuillez contacter son administrateur.'
                    )
                );
            }
        }
        if ($formUser->isValid() === true) {
            $user->setPassword($userPassordHasher->hashPassword($user, $user->getPlainPassword()));
            if ($organization instanceof Organization) {
                $user->setOrganization($organization);
            }
            $user->setRoles([User::ROLE_ADMIN]);
            $this->entityManager->persist($user);
            $this->entityManager->flush();
            $response = $this->json($user, JsonResponse::HTTP_CREATED, context:['groups' => ['user:detail']]);
        } else {
            $response = $this->json($this->formErrorFormatter->format($formUser), JsonResponse::HTTP_BAD_REQUEST);
        }
        return $response;
    }


    private function manageOrganization(string $plainOrganization) : Organization | false
    {
        $organization = $this->organizationRepository->findOneBy(['name' => $plainOrganization]);
        if ($organization === null) {
            $organization = new Organization();
            $organization->setName($plainOrganization)
            ->setDescription('Organization : '.$plainOrganization)
            ->setActive(true);
            $this->entityManager->persist($organization);
        } else {
            $organization = false;
        }
        return $organization;
    }
}
