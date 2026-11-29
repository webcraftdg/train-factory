<?php

namespace App\Controller\Bo;

use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/bo', name:'bo_')]
#[IsGranted(User::ROLE_SUPER_ADMIN)]
final class SiteController extends AbstractController
{
    #[Route('', name: 'site')]
    public function index(): Response
    {
       return  $this->redirectToRoute('bo_session_index');
    }
}
