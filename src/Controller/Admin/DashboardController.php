<?php

declare(strict_types=1);

namespace App\Controller\Admin;

use App\Translation\TranslationOverrideStore;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminRoute;
use EasyCorp\Bundle\EasyAdminBundle\Attribute\AdminDashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\Dashboard;
use EasyCorp\Bundle\EasyAdminBundle\Config\MenuItem;
use EasyCorp\Bundle\EasyAdminBundle\Controller\AbstractDashboardController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Yaml\Exception\ParseException;
use Symfony\Component\Yaml\Yaml;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Configures the EasyAdmin dashboard and menu.
 */
#[AdminDashboard(routePath: '/admin', routeName: 'admin')]
class DashboardController extends AbstractDashboardController
{
    public function __construct(
        private readonly TranslatorInterface $translator,
    ) {
    }

    /**
     * Redirects to the default admin page.
     *
     * @return Response Redirect to media items index
     */
    public function index(): Response
    {
        return $this->redirectToRoute('admin_media_item_index');
    }

    /**
     * Configures the dashboard appearance.
     *
     * @return Dashboard The dashboard configuration
     */
    public function configureDashboard(): Dashboard
    {
        return Dashboard::new()
            ->setTitle($this->translator->trans('home.title'))
            ->renderContentMaximized()
            ->renderSidebarMinimized();
    }

    /**
     * Configures the admin menu items.
     *
     * @return iterable<\EasyCorp\Bundle\EasyAdminBundle\Contracts\Menu\MenuItemInterface> The menu items
     */
    public function configureMenuItems(): iterable
    {
        yield MenuItem::linkToDashboard($this->translator->trans('admin.dashboard'), 'fa fa-home');
        yield MenuItem::linkToRoute($this->translator->trans('admin.carousel'), 'fa fa-image', 'admin_media_item_index');
        yield MenuItem::linkToRoute($this->translator->trans('admin.users'), 'fa fa-user', 'admin_user_index');
        yield MenuItem::linkToRoute($this->translator->trans('admin.purchases'), 'fa fa-shopping-cart', 'admin_order_index');
        yield MenuItem::linkToRoute($this->translator->trans('admin.participation_tiers'), 'fa fa-seedling', 'admin_participation_tier_index');
        yield MenuItem::linkToRoute($this->translator->trans('admin.nav_translations'), 'fa fa-language', 'admin_translations', ['locale' => 'fr']);
    }

    /**
     * Displays and processes the translation editor.
     *
     * Changes are stored by TranslationOverrideStore in var/ (kept across
     * deployments); the repository files under translations/ are never written.
     */
    #[AdminRoute(path: '/translations/{locale}', name: 'translations', options: ['requirements' => ['locale' => 'fr|en|nl'], 'methods' => ['GET', 'POST']])]
    public function translations(string $locale, Request $request, TranslationOverrideStore $store): Response
    {
        // Whitelist stricte des locales avant toute construction de chemin (anti path traversal)
        if (!in_array($locale, TranslationOverrideStore::LOCALES, true)) {
            throw $this->createNotFoundException();
        }

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid('admin_translations_' . $locale, (string) $request->request->get('_token'))) {
                throw $this->createAccessDeniedException($this->translator->trans('admin.csrf_invalid'));
            }

            if ('reset' === $request->request->get('action')) {
                $store->reset($locale);
                $this->addFlash('success', $this->translator->trans('admin.translation_reset_done'));

                return $this->redirectToRoute('admin_translations', ['locale' => $locale]);
            }

            $newContent = (string) $request->request->get('content', '');

            try {
                $parsed = Yaml::parse($newContent);
                if (!is_array($parsed)) {
                    throw new ParseException($this->translator->trans('admin.translation_yaml_not_a_list'));
                }
            } catch (ParseException $exception) {
                $this->addFlash('danger', $this->translator->trans('admin.translation_yaml_error') . ' ' . $exception->getMessage());

                return $this->render('admin/translations.html.twig', [
                    'selected_locale' => $locale,
                    'content' => $newContent,
                    'override_count' => \count($store->overrides($locale)),
                ]);
            }

            $store->saveFromEditor($locale, TranslationOverrideStore::flatten($parsed));
            $this->addFlash('success', $this->translator->trans('admin.translation_saved'));

            return $this->redirectToRoute('admin_translations', ['locale' => $locale]);
        }

        return $this->render('admin/translations.html.twig', [
            'selected_locale' => $locale,
            'content' => $store->editorContent($locale),
            'override_count' => \count($store->overrides($locale)),
        ]);
    }
}
