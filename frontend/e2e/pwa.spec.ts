import { expect, test } from './support';

test.describe('PWA', () => {
  // Sonst gesperrt (playwright.config.ts); jeder Test hat seinen eigenen Browserkontext, also eigene Caches
  test.use({ serviceWorkers: 'allow' });

  test('ist installierbar', async ({ page, request }) => {
    await page.goto('/');

    await expect(page.locator('link[rel="manifest"]')).toHaveAttribute('href', '/manifest.webmanifest');
    const manifest = await (await request.get('/manifest.webmanifest')).json();
    expect(manifest.short_name).toBe('SingoldTakt');
    expect(manifest.display).toBe('standalone');
    for (const icon of manifest.icons as Array<{ src: string }>) {
      expect((await request.get(icon.src)).ok()).toBe(true);
    }
  });

  test('bleibt ohne Netz lesbar', async ({ page, context }) => {
    await page.goto('/');
    await page.evaluate(async () => {
      await navigator.serviceWorker.ready;
    });
    // Zweiter Aufruf unter Kontrolle des Service Workers füllt die Caches für Seite, Build und API
    await page.reload();
    await expect(page.getByRole('list', { name: 'Rangliste' }).getByRole('listitem')).toHaveCount(6);

    await context.setOffline(true);
    await page.reload();
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Der Neun-Uhr-Zug nach Augsburg ist ein Münzwurf.');
    await expect(page.getByRole('status')).toHaveText('Keine Verbindung. Angezeigt wird der zuletzt geladene Stand.');
    await context.setOffline(false);
  });
});
