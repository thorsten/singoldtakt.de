<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Train;
use App\Frontend\FontPreloads;
use App\Repository\TrainRepository;
use App\Stats\Ranking;
use App\Stats\YearReview;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\Requirement;
use Symfony\Component\Routing\RouterInterface;

/**
 * Renders the Twig shell for the React app. Routing inside the page is done by React.
 * Also lists the pages for search engines (/sitemap.xml).
 */
final class FrontendController extends AbstractController
{
    public function __construct(
        private readonly FontPreloads $fonts,
    ) {}

    /**
     * API answers the start page needs before it shows anything (frontend/src/pages/HomePage.tsx). The browser loads
     * them in parallel with the JavaScript; paths exactly as the frontend asks for them.
     */
    public const array HOME_PRELOADS = ['/api/hero', '/api/station/months', '/api/compare', '/api/ranking?limit=6'];

    private const array PAGES = [
        'home' => [
            'title' => 'SingoldTakt – Pendeln ab Schwabmünchen',
            'description' => 'Welche Züge ab Schwabmünchen sind verlässlich, welche nicht? Ein Pendlerportal auf Basis offener Daten der Deutschen Bahn.',
        ],
        'imprint' => [
            'title' => 'Impressum – SingoldTakt',
            'description' => 'Impressum von SingoldTakt.',
        ],
        'privacy' => [
            'title' => 'Datenschutz – SingoldTakt',
            'description' => 'Datenschutzerklärung von SingoldTakt: keine Cookies, kein Tracking.',
        ],
        'connection' => [
            'title' => 'Umstieg nach München – SingoldTakt',
            'description' => 'Wie oft klappt der Umstieg in Augsburg Hbf nach und aus München? Nahverkehr, mindestens fünf Minuten Umstieg.',
        ],
        'status' => [
            'title' => 'Status – SingoldTakt',
            'description' => 'Zustand der Daten von SingoldTakt: letzter Abruf, Abrufe je Tag, Lücken im Sammler und Reichweite des Archivs.',
        ],
        'methodology' => [
            'title' => 'Methodik – SingoldTakt',
            'description' => 'Wie SingoldTakt Verspätungen und Ausfälle ab Schwabmünchen zählt, woher die Daten kommen und wo sie Lücken haben.',
        ],
    ];

    #[Route('/', name: 'home', methods: ['GET'])]
    #[Route('/impressum', name: 'imprint', methods: ['GET'])]
    #[Route('/datenschutz', name: 'privacy', methods: ['GET'])]
    #[Route('/methodik', name: 'methodology', methods: ['GET'])]
    #[Route('/status', name: 'status', methods: ['GET'])]
    #[Route('/anschluss', name: 'connection', methods: ['GET'])]
    public function page(Request $request): Response
    {
        $name = (string) $request->attributes->get('_route');
        $page = self::PAGES[$name] ?? self::PAGES['home'];

        $response = $this->render('app.html.twig', [
            'title' => $page['title'],
            'description' => $page['description'],
            'canonical' => $request->getSchemeAndHttpHost() . $request->getPathInfo(),
            'fonts' => $this->fonts->hrefs(),
            'preloads' => 'home' === $name ? self::HOME_PRELOADS : [],
        ]);
        $response->setPublic();
        $response->setMaxAge(300);

        return $response;
    }

    /**
     * Detail page of one recognised train. The title names the train, so shared links and search results say which one.
     */
    #[Route('/zug/{id}', name: 'train', requirements: ['id' => Requirement::DIGITS], methods: ['GET'])]
    public function train(int $id, Request $request, TrainRepository $trains): Response
    {
        $train = $trains->find($id);
        if (!$train instanceof Train) {
            $response = $this->render('app.html.twig', [
                'title' => 'Seite nicht gefunden – SingoldTakt',
                'description' => 'Diesen Zug kennt SingoldTakt nicht.',
                'canonical' => $request->getSchemeAndHttpHost() . $request->getPathInfo(),
                'fonts' => $this->fonts->hrefs(),
                'preloads' => [],
            ]);
            $response->setStatusCode(404);

            return $response;
        }

        $name = sprintf('%s %s nach %s', $train->trainType, $train->localTime, $train->destination ?? '?');
        $response = $this->render('app.html.twig', [
            'title' => $name . ' – SingoldTakt',
            'description' => sprintf(
                'Wie oft war der %s um %s ab Schwabmünchen nach %s zu spät oder fiel aus? Nach Wochentag, Monat und die letzten Fahrten.',
                $train->trainType,
                $train->localTime,
                $train->destination ?? '?',
            ),
            'canonical' => $request->getSchemeAndHttpHost() . $request->getPathInfo(),
            'fonts' => $this->fonts->hrefs(),
            'preloads' => ['/api/trains/' . $id],
        ]);
        $response->setPublic();
        $response->setMaxAge(300);

        return $response;
    }

    /**
     * Review of a calendar year. Before the year is ready the page says when it comes; unknown years are a 404.
     */
    #[Route('/rueckblick/{year}', name: 'review', requirements: ['year' => '\d{4}'], methods: ['GET'])]
    public function review(int $year, Request $request, YearReview $review): Response
    {
        if (!$review->known($year)) {
            $response = $this->render('app.html.twig', [
                'title' => 'Seite nicht gefunden – SingoldTakt',
                'description' => 'Für dieses Jahr gibt es keinen Rückblick.',
                'canonical' => $request->getSchemeAndHttpHost() . $request->getPathInfo(),
                'fonts' => $this->fonts->hrefs(),
                'preloads' => [],
            ]);
            $response->setStatusCode(404);

            return $response;
        }

        $response = $this->render('app.html.twig', [
            'title' => sprintf('Rückblick %d – SingoldTakt', $year),
            'description' => sprintf(
                'Das Bahnjahr %d ab Schwabmünchen: Fahrten, Verspätungen und Ausfälle, bester und schlechtester Monat, der schlimmste Tag und die Züge des Jahres.',
                $year,
            ),
            'canonical' => $request->getSchemeAndHttpHost() . $request->getPathInfo(),
            'fonts' => $this->fonts->hrefs(),
            'preloads' => ['/api/review/' . $year],
        ]);
        $response->setPublic();
        $response->setMaxAge(300);

        return $response;
    }

    /**
     * Every page of the shell that may be indexed: the fixed pages, the trains of the ranking and the reviews that
     * are ready.
     */
    #[Route('/sitemap.xml', name: 'sitemap', methods: ['GET'])]
    public function sitemap(Request $request, RouterInterface $router, Ranking $ranking, YearReview $review): Response
    {
        $paths = [];
        foreach ($router->getRouteCollection() as $route) {
            $isPage = $route->getDefault('_controller') === self::class . '::page';
            if (!$isPage || str_contains($route->getPath(), '{')) {
                continue;
            }
            $paths[] = $route->getPath();
        }
        foreach ($ranking->rows() as $row) {
            $paths[] = '/zug/' . (string) $row['train']->id;
        }
        foreach ($review->released() as $year) {
            $paths[] = '/rueckblick/' . $year;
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
