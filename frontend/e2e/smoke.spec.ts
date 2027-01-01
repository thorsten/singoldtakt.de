import { expect, test } from './support';

test.describe('Startseite', () => {
  test('zeigt Kopf, Abfahrten, Rangliste und Hinweis im Footer', async ({ page }) => {
    await page.goto('/');

    await expect(page).toHaveTitle('SingoldTakt – Pendeln ab Schwabmünchen');
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Der Neun-Uhr-Zug nach Augsburg ist ein Münzwurf.');
    await expect(page.getByRole('table')).toContainText('19:26');
    await expect(page.getByRole('list', { name: 'Rangliste' }).getByRole('listitem')).toHaveCount(6);
    await expect(page.getByRole('contentinfo')).toContainText('Kein Angebot der Bahn, der BRB oder der Stadt');
  });

  test('wechselt Tageszeit und Richtung per Tastatur', async ({ page }) => {
    await page.goto('/');
    const morning = page.getByRole('button', { name: 'Morgens' });
    await morning.focus();
    await page.keyboard.press('Enter');
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Der Siebener nach Augsburg kommt. Nur selten um sieben.');

    await page.getByRole('button', { name: 'Ins Allgäu' }).click();
    await expect(page.getByRole('list', { name: 'Rangliste' }).getByRole('listitem').first()).toContainText('23:53');
    await expect(page).toHaveURL(/\?tageszeit=morgens&richtung=sued$/);

    await page.reload();
    await expect(page.getByRole('button', { name: 'Morgens' })).toHaveAttribute('aria-pressed', 'true');
    await expect(page.getByRole('button', { name: 'Ins Allgäu' })).toHaveAttribute('aria-pressed', 'true');
  });

  test('passt ohne waagerechtes Scrollen in die Breite', async ({ page }) => {
    await page.goto('/');
    await expect(page.getByRole('heading', { level: 1 })).toBeVisible();
    await expect(page.getByRole('list', { name: 'Rangliste' })).toBeVisible();

    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    expect(overflow).toBeLessThanOrEqual(0);
  });

  test('führt über den Footer zum Impressum', async ({ page }) => {
    await page.goto('/');
    await page.getByRole('contentinfo').getByRole('link', { name: 'Impressum' }).click();

    await expect(page).toHaveURL(/\/impressum$/);
    await expect(page).toHaveTitle('Impressum – SingoldTakt');
  });

  test('führt von der Rangliste zum Zugdetail', async ({ page }) => {
    await page.goto('/');
    await page.getByRole('list', { name: 'Rangliste' }).getByRole('link').first().click();

    await expect(page).toHaveURL(/\/zug\/388$/);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('RE 07:00 nach Augsburg');
    await expect(page.getByRole('table')).toBeVisible();
    await expect(page.getByText(/plant 20 Minuten Puffer ein/)).toBeVisible();
  });

  test('erklärt die Methodik', async ({ page }) => {
    await page.goto('/');
    await page.getByRole('banner').getByRole('link', { name: 'Methodik' }).click();

    await expect(page).toHaveURL(/\/methodik$/);
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Methodik');
    await expect(page.getByText('29.564 Fahrten')).toBeVisible();
  });

  test('zeigt den Umstieg nach München', async ({ page }) => {
    await page.goto('/');
    await page.getByRole('banner').getByRole('link', { name: 'Umstieg' }).click();

    await expect(page).toHaveURL(/\/anschluss$/);
    await expect(page.getByRole('table')).toContainText('RE9 22:37');
    await page.getByRole('button', { name: 'Aus München' }).click();
    await expect(page.getByRole('columnheader', { name: 'Aus München' })).toBeVisible();
    await expect(page).toHaveURL(/\/anschluss\?richtung=rueck$/);
  });

  test('führt über den Footer zum Rückblick', async ({ page }) => {
    await page.goto('/');
    await page.getByRole('contentinfo').getByRole('link', { name: 'Rückblick 2026' }).click();

    await expect(page).toHaveURL(/\/rueckblick\/2026$/);
    await expect(page).toHaveTitle('Rückblick 2026 – SingoldTakt');
    await expect(page.getByRole('heading', { level: 1 })).toHaveText('Etwa jede siebte Fahrt kam zu spät oder gar nicht.');
    await expect(page.getByRole('link', { name: 'RE 07:00 nach Augsburg' })).toBeVisible();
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
