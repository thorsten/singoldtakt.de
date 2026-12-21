<?php

declare(strict_types=1);

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\RouterInterface;

/**
 * Renders the Twig shell for the React app. Routing inside the page is done by React.
 * Also lists the pages for search engines (/sitemap.xml).
 */
final class FrontendController extends AbstractController
{
    /**
     * API answers the start page needs before it shows anything (frontend/src/pages/HomePage.tsx). The browser loads
     * them in parallel with the JavaScript; paths exactly as the frontend asks for them.
     */
    public const array HOME_PRELOADS = ['/api/hero', '/api/station/months', '/api/compare', '/api/ranking?limit=6'];

    private const array PAGES = [
        'home' => [
            'title' => 'Singoldtakt – Pendeln ab Schwabmünchen',
            'description' => 'Welche Züge ab Schwabmünchen sind verlässlich, welche nicht? Ein Pendlerportal auf Basis offener Daten der Deutschen Bahn.',
        ],
        'imprint' => [
            'title' => 'Impressum – Singoldtakt',
            'description' => 'Impressum von Singoldtakt.',
        ],
        'privacy' => [
            'title' => 'Datenschutz – Singoldtakt',
            'description' => 'Datenschutzerklärung von Singoldtakt: keine Cookies, kein Tracking.',
        ],
    ];

    #[Route('/', name: 'home', methods: ['GET'])]
    #[Route('/impressum', name: 'imprint', methods: ['GET'])]
    #[Route('/datenschutz', name: 'privacy', methods: ['GET'])]
    public function page(Request $request): Response
    {
        $name = (string) $request->attributes->get('_route');
        $page = self::PAGES[$name] ?? self::PAGES['home'];

        $response = $this->render('app.html.twig', [
            'title' => $page['title'],
            'description' => $page['description'],
            'canonical' => $request->getSchemeAndHttpHost() . $request->getPathInfo(),
            'preloads' => 'home' === $name ? self::HOME_PRELOADS : [],
        ]);
        $response->setPublic();
        $response->setMaxAge(300);

        return $response;
    }

    /**
     * Every page of the shell that may be indexed: no routes with placeholders.
     */
    #[Route('/sitemap.xml', name: 'sitemap', methods: ['GET'])]
    public function sitemap(Request $request, RouterInterface $router): Response
    {
        $paths = [];
        foreach ($router->getRouteCollection() as $route) {
            $isPage = $route->getDefault('_controller') === self::class . '::page';
            if (!$isPage || str_contains($route->getPath(), '{')) {
                continue;
            }
            $paths[] = $route->getPath();
        }

        $response = $this->render('sitemap.xml.twig', [
            'base' => $request->getSchemeAndHttpHost(),
            'paths' => $paths,
        ]);
        $response->headers->set('Content-Type', 'application/xml; charset=UTF-8');
        $response->setPublic();
        $response->setMaxAge(86_400);

        return $response;
    }
}
