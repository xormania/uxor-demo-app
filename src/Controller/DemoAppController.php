<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Every layout and block of the kit as a real page of a small application, wired the way their READMEs show.
 */
#[Route(options: ['uxor_security' => 'public-reference'])]
final class DemoAppController extends AbstractController
{
    #[Route('/not-found', name: 'app_demo_not_found', methods: ['GET'])]
    public function notFound(): Response
    {
        return $this->render('demo_app/not_found.html.twig', [], new Response(null, Response::HTTP_NOT_FOUND));
    }
}
