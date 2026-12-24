<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Handles the "About Adem" page.
 */
final class AboutController extends AbstractController
{
    /**
     * Displays the "About Adem" page.
     *
     * @param TranslatorInterface $translator The translator
     * @return Response The about page response
     */
    #[Route('/qui-est-adem', name: 'app_about')]
    public function index(TranslatorInterface $translator): Response
    {
        return $this->render('about/index.html.twig', [
            'page' => [
                'title' => $translator->trans('nav.about'),
            ],
        ]);
    }
}
