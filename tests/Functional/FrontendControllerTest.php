<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class FrontendControllerTest extends WebTestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function pages(): iterable
    {
        yield 'home' => ['/', 'Singoldtakt – Pendeln ab Schwabmünchen'];
        yield 'imprint' => ['/impressum', 'Impressum – Singoldtakt'];
        yield 'privacy' => ['/datenschutz', 'Datenschutz – Singoldtakt'];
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
        // Inline script sets the theme before first paint
        static::assertStringContainsString('singoldtakt-theme', (string) $client->getResponse()->getContent());
        static::assertStringContainsString('public', (string) $client->getResponse()->headers->get('Cache-Control'));
        // Only the start page preloads its API answers
        static::assertCount('/' === $path ? 4 : 0, $crawler->filter('link[rel="preload"][as="fetch"]'));
    }

    public function testSitemapListsTheIndexablePages(): void
    {
        $client = static::createClient();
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
            ['http://localhost/', 'http://localhost/datenschutz', 'http://localhost/impressum'],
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
        static::assertSame('Singoldtakt', $data['name']);
        static::assertArrayHasKey('collector', $data);
    }
}
