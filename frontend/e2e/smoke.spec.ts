import { expect, test } from './support';

test.describe('Platzhalter', () => {
  test('zeigt die Startseite mit Hinweis im Footer', async ({ page }) => {
    await page.goto('/');

    await expect(page).toHaveTitle('Singoldtakt – Pendeln ab Schwabmünchen');
    await expect(page.getByRole('heading', { level: 1, name: 'Singoldtakt' })).toBeVisible();
    await expect(page.getByRole('contentinfo')).toContainText('kein Angebot der Bahn, der BRB oder der Stadt');
  });

  test('passt ohne waagerechtes Scrollen in die Breite', async ({ page }) => {
    await page.goto('/');
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible();

    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(0);
  });

  test('führt über den Footer zum Impressum', async ({ page }) => {
    await page.goto('/');
    await page.getByRole('contentinfo').getByRole('link', { name: 'Impressum' }).click();

    await expect(page).toHaveURL(/\/impressum$/);
    await expect(page).toHaveTitle('Impressum – Singoldtakt');
  });

  test('meldet eine unbekannte Adresse als nicht gefunden', async ({ page }) => {
    await page.goto('/gibt-es-nicht');

    await expect(page.getByRole('heading', { level: 1 })).toContainText(/nicht gefunden/i);
    await expect(page.getByRole('banner')).toBeVisible();
  });
});

test.describe('Farbschema', () => {
  test('folgt dem System, lässt sich umschalten und bleibt nach dem Neuladen', async ({ page }) => {
    await page.emulateMedia({ colorScheme: 'light' });
    await page.goto('/datenschutz');
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'light');

    await page.getByRole('button', { name: 'Dunklen Modus einschalten' }).click();
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark');
    await expect(page.getByRole('button', { name: 'Hellen Modus einschalten' })).toBeVisible();

    await page.reload();
    await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark');
  });
});
