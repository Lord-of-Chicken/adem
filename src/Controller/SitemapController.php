<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Generates XML sitemap for SEO.
 */
final class SitemapController extends AbstractController
{
    /** @var list<string> */
    private const LOCALES = ['fr', 'en', 'nl'];

    public function __construct(
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    /**
     * Generates an XML sitemap with all public pages for the three locales,
     * including hreflang alternates (xhtml:link) for each URL.
     *
     * @return Response The XML sitemap response
     */
    #[Route('/sitemap.xml', name: 'sitemap', defaults: ['_format' => 'xml'])]
    public function index(): Response
    {
        // Public, indexable pages with recalibrated priorities.
        $pages = [
            'app_home'    => ['priority' => '1.0',  'changefreq' => 'daily'],
            'app_about'   => ['priority' => '0.9',  'changefreq' => 'monthly'],
            'app_gallery' => ['priority' => '0.85', 'changefreq' => 'weekly'],
            'app_faq'     => ['priority' => '0.8',  'changefreq' => 'monthly'],
            'app_contact' => ['priority' => '0.7',  'changefreq' => 'monthly'],
            'app_press'   => ['priority' => '0.6',  'changefreq' => 'monthly'],
        ];

        $urls = [];

        // La racine (/) n'est pas listée : c'est une redirection 301 vers /fr/,
        // et Search Console signale les URL redirigées présentes dans un sitemap.

        foreach ($pages as $route => $meta) {
            // Pre-compute the hreflang alternates shared by every locale variant.
            $alternates = array_combine(self::LOCALES, array_map(
                fn (string $altLocale): string => $this->urlGenerator->generate(
                    $route,
                    ['_locale' => $altLocale],
                    UrlGeneratorInterface::ABSOLUTE_URL,
                ),
                self::LOCALES,
            ));
            // x-default points to the French (default) locale.
            $alternates['x-default'] = $alternates['fr'];

            foreach (self::LOCALES as $locale) {
                $urls[] = [
                    'loc'        => $alternates[$locale],
                    'priority'   => $meta['priority'],
                    'changefreq' => $meta['changefreq'],
                    'alternates' => $alternates,
                ];
            }
        }

        $response = $this->render('sitemap.xml.twig', [
            'urls' => $urls,
        ]);
        $response->headers->set('Content-Type', 'application/xml; charset=UTF-8');

        return $response;
    }
}
