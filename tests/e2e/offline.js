// Hors ligne (Playwright) : sans réseau, une page de l'application affiche « Vous êtes hors ligne » avec ses styles,
// et le cache de l'appareil ne contient que la coque (aucune page, aucune réponse de l'API).
// Usage : KB_URL=... KB_EMAIL=... KB_PASSWORD=... node tests/e2e/offline.js
const { chromium, devices } = require('playwright');
const assert = require('assert');

(async () => {
  const base = process.env.KB_URL || 'http://127.0.0.1:8080';
  const shots = process.env.KB_SHOTS || '';
  const browser = await chromium.launch();
  const context = await browser.newContext({ ...devices['Pixel 7'] });
  const page = await context.newPage();
  const problems = [];
  page.on('pageerror', e => problems.push(e.message));

  await page.goto(base + '/login');
  await page.fill('#email', process.env.KB_EMAIL);
  await page.fill('#password', process.env.KB_PASSWORD);
  await page.click('button[type=submit]');
  await page.waitForURL(u => !u.pathname.endsWith('/login'));
  await page.evaluate(() => navigator.serviceWorker.ready);
  await page.reload(); // la page est maintenant contrôlée par le service worker
  await page.goto(base + '/chat');
  await page.goto(base + '/api/notifications').catch(() => {});

  await context.setOffline(true);
  await page.goto(base + '/workflows');
  await page.waitForSelector('text=Vous êtes hors ligne');
  const radius = await page.evaluate(() => getComputedStyle(document.querySelector('.kb-auth-card')).borderRadius);
  assert.strictEqual(radius, '16px', 'styles de la coque chargés hors ligne');
  if (shots) await page.screenshot({ path: shots + '/offline.png' });

  const cached = await page.evaluate(async () => {
    const out = [];
    for (const k of await caches.keys()) {
      for (const r of await (await caches.open(k)).keys()) out.push(k + ' ' + new URL(r.url).pathname);
    }
    return out;
  });
  const leaks = cached.filter(c => !/^kb-shell-v\d+ \/(offline\.html|favicon\.svg|assets\/)/.test(c));
  assert.deepStrictEqual(leaks, [], "rien d'autre que la coque en cache : " + leaks.join(', '));
  assert.ok(cached.length >= 10, 'coque en cache (' + cached.length + ')');

  await context.setOffline(false);
  await page.click('[data-kb-retry]');
  await page.waitForSelector('.kb-content');
  assert.ok(page.url().endsWith('/workflows'), 'Réessayer recharge la page demandée');
  assert.deepStrictEqual(problems, []);
  await browser.close();
  console.log('Hors ligne : OK (' + cached.length + ' fichiers de coque en cache)');
})().catch(e => { console.error(e); process.exit(1); });
