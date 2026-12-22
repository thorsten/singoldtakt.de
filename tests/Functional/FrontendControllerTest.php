<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Train;
use App\Entity\TrainStat;
use App\Entity\TripRecord;
use DateTimeImmutable;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;

final class FrontendControllerTest extends WebTestCase
{
    use ClockSensitiveTrait;

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function pages(): iterable
    {
        yield 'home' => ['/', 'SingoldTakt – Pendeln ab Schwabmünchen'];
        yield 'imprint' => ['/impressum', 'Impressum – SingoldTakt'];
        yield 'privacy' => ['/datenschutz', 'Datenschutz – SingoldTakt'];
        yield 'methodology' => ['/methodik', 'Methodik – SingoldTakt'];
        yield 'status' => ['/status', 'Status – SingoldTakt'];
        yield 'connection' => ['/anschluss', 'Umstieg nach München – SingoldTakt'];
    }

    #[DataProvider('pages')]
    public function testRendersShell(string $path, string $title): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', $path);

        self::assertResponseIsSuccessful();
        static::assertSame($title, $crawler->filter('title')->text());
        static::assertSame($title, $crawler->filter('meta[property="og:title"]')->attr('content'));
        static::assertSame('http://localhost' . $path, $crawler->filter('link[rel="canonical"]')->attr('href'));
        static::assertSame('de', $crawler->filter('html')->attr('lang'));
        static::assertCount(1, $crawler->filter('#app'));
        static::assertCount(1, $crawler->filter('link[rel="icon"][href="/favicon.svg"]'));
        // Installable: manifest and icons in public/
        static::assertCount(1, $crawler->filter('link[rel="manifest"][href="/manifest.webmanifest"]'));
        static::assertCount(1, $crawler->filter('link[rel="apple-touch-icon"][href="/apple-touch-icon.png"]'));
        static::assertFileExists(__DIR__ . '/../../public/manifest.webmanifest');
        static::assertFileExists(__DIR__ . '/../../public/sw.js');
        // Inline script sets the theme before first paint
        static::assertStringContainsString('singoldtakt-theme', (string) $client->getResponse()->getContent());
        static::assertStringContainsString('public', (string) $client->getResponse()->headers->get('Cache-Control'));
        static::assertSame(
            'http://localhost/og-image.png',
            $crawler->filter('meta[property="og:image"]')->attr('content'),
        );
        static::assertSame('summary_large_image', $crawler->filter('meta[name="twitter:card"]')->attr('content'));
        static::assertFileExists(__DIR__ . '/../../public/og-image.png');
        // Only the start page preloads its API answers
        static::assertCount('/' === $path ? 4 : 0, $crawler->filter('link[rel="preload"][as="fetch"]'));
    }

    private function train(): Train
    {
        $entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
        static::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $train = new Train('RE', '07:00', 'Augsburg Hbf', new DateTimeImmutable());
        $entityManager->persist($train);
        $entityManager->persist(new TrainStat($train, 'all', 'all', 10, 6, 0));
        $entityManager->flush();

        return $train;
    }

    public function testTrainPageNamesTheTrainAndPreloadsItsAnswer(): void
    {
        $client = static::createClient();
        $id = $this->train()->id;
        $crawler = $client->request('GET', '/zug/' . (string) $id);

        self::assertResponseIsSuccessful();
        static::assertSame('RE 07:00 nach Augsburg Hbf – SingoldTakt', $crawler->filter('title')->text());
        static::assertStringContainsString(
            'RE um 07:00 ab Schwabmünchen',
            (string) $crawler->filter('meta[name="description"]')->attr('content'),
        );
        static::assertSame(
            '/api/trains/' . (string) $id,
            $crawler->filter('link[rel="preload"][as="fetch"]')->attr('href'),
        );

        $client->request('GET', '/zug/999999');
        self::assertResponseStatusCodeSame(404);
        static::assertSame('Seite nicht gefunden – SingoldTakt', $client->getCrawler()->filter('title')->text());
    }

    /**
     * One made-up trip of the train, written straight into trips.
     */
    private function trip(Train $train, string $date, string $source = 'archive'): void
    {
        $entityManager = static::getContainer()->get('doctrine.orm.entity_manager');
        static::assertInstanceOf(EntityManagerInterface::class, $entityManager);
        $entityManager->persist(
            new TripRecord(
                $train,
                new DateTimeImmutable($date . ' 06:00'),
                new DateTimeImmutable($date),
                substr($date, 0, 7),
                '07:00',
                1,
                7,
                'RE',
                'Augsburg Hbf',
                'augsburg',
                '1',
                0,
                false,
                false,
                1,
                $source,
            ),
        );
        $entityManager->flush();
    }

    public function testReviewPageNamesTheYearAndPreloadsItsAnswer(): void
    {
        $client = static::createClient();
        $this->trip($this->train(), '2026-01-05');
        $crawler = $client->request('GET', '/rueckblick/2026');

        self::assertResponseIsSuccessful();
        static::assertSame('Rückblick 2026 – SingoldTakt', $crawler->filter('title')->text());
        static::assertStringContainsString(
            'Das Bahnjahr 2026 ab Schwabmünchen',
            (string) $crawler->filter('meta[name="description"]')->attr('content'),
        );
        static::assertSame('/api/review/2026', $crawler->filter('link[rel="preload"][as="fetch"]')->attr('href'));

        $client->request('GET', '/rueckblick/2025');
        self::assertResponseStatusCodeSame(404);
        static::assertSame('Seite nicht gefunden – SingoldTakt', $client->getCrawler()->filter('title')->text());
    }

    public function testSitemapListsTheIndexablePages(): void
    {
        $client = static::createClient();
        $train = $this->train();
        $id = $train->id;
        // 2025 has no January, 2026 is over and its December archived
        $this->trip($train, '2025-12-01');
        $this->trip($train, '2026-01-05');
        $this->trip($train, '2026-12-01');
        self::mockTime(new DateTimeImmutable('2027-01-06 10:00:00'));
        $client->request('GET', '/sitemap.xml');
        $xml = (string) $client->getResponse()->getContent();

        self::assertResponseIsSuccessful();
        static::assertResponseHeaderSame('Content-Type', 'application/xml; charset=UTF-8');
        $document = simplexml_load_string($xml);
        static::assertNotFalse($document);
        $locations = [];
        foreach ($document->url as $url) {
            $locations[] = (string) $url->loc;
        }
        sort($locations);
        static::assertSame(
            [
                'http://localhost/',
                'http://localhost/anschluss',
                'http://localhost/datenschutz',
                'http://localhost/impressum',
                'http://localhost/methodik',
                'http://localhost/rueckblick/2026',
                'http://localhost/status',
                'http://localhost/zug/' . (string) $id,
            ],
            $locations,
        );
    }

    public function testRobotsFileNamesTheSitemap(): void
    {
        $robots = (string) file_get_contents(__DIR__ . '/../../public/robots.txt');

        static::assertStringContainsString('Sitemap: https://singoldtakt.de/sitemap.xml', $robots);
        static::assertStringContainsString('Disallow: /api/internal/', $robots);
    }

    public function testDoesNotLoadExternalResources(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        $content = (string) $client->getResponse()->getContent();
        static::assertStringNotContainsString('fonts.googleapis', $content);
        static::assertStringNotContainsString('https://cdn', $content);
    }

    public function testMetaAnswersWithoutCaching(): void
    {
        $client = static::createClient();
        $client->request('GET', '/api/meta');

        self::assertResponseIsSuccessful();
        static::assertStringContainsString('no-store', (string) $client->getResponse()->headers->get('Cache-Control'));
        $data = json_decode((string) $client->getResponse()->getContent(), true);
        static::assertSame('SingoldTakt', $data['name']);
        static::assertArrayHasKey('collector', $data);
    }
}
