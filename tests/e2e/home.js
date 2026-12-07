// Accueil (Playwright, lot 11) : compteurs, carrousel des annonces, recherche globale ; sur téléphone, barre d'onglets,
// cibles de 44 px et aucun défilement horizontal. Aucune erreur console ni violation CSP.
// Usage : KB_URL=... KB_DEMO_EMAIL=... KB_DEMO_PASSWORD=... node tests/e2e/home.js
const { chromium, devices } = require('playwright');
const assert = require('assert');

(async () => {
  const base = process.env.KB_URL || 'http://127.0.0.1:8080';
  if (!process.env.KB_DEMO_EMAIL) { console.log('KB_DEMO_EMAIL absent : parcours ignoré.'); return; }
  const shots = process.env.KB_SHOTS || '';
  const browser = await chromium.launch();
  const problems = [];
  for (const [name, opts] of [['ordinateur', { viewport: { width: 1366, height: 900 } }], ['téléphone', devices['iPhone 13']]]) {
    const page = await (await browser.newContext(opts)).newPage();
    page.on('pageerror', e => problems.push(name + ' : ' + e.message));
    page.on('console', m => { if (m.type() === 'error') problems.push(name + ' : ' + m.text()); });
    await page.goto(base + '/login');
    await page.fill('#email', process.env.KB_DEMO_EMAIL);
    await page.fill('#password', process.env.KB_DEMO_PASSWORD);
    await page.click('button[type=submit]');
    await page.waitForSelector('.kb-hero');
    assert.ok(await page.locator('.kb-counter').count() >= 3, 'compteurs');
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), name + ' : pas de défilement horizontal');
    if (shots) await page.screenshot({ path: `${shots}/home-${name === 'téléphone' ? 'phone' : 'desk'}.png`, fullPage: true });

    // Carrousel : le bouton suivant change la position annoncée.
    if (await page.locator('[data-carousel-next]').count()) {
      await page.locator('[data-carousel-next]').click();
      await page.waitForFunction(() => document.querySelector('[data-carousel-pos]').textContent.startsWith('2'));
    }

    // Statut du jour : le panneau s'ouvre depuis le bandeau.
    await page.click('.kb-hero-status > summary');
    assert.ok(await page.locator('.kb-hero-status-panel').isVisible(), 'panneau du statut');
    await page.click('.kb-hero-status > summary');

    if (name === 'téléphone') {
      assert.ok(await page.locator('.kb-tabbar').isVisible(), "barre d'onglets");
      const small = await page.evaluate(() => [...document.querySelectorAll('.kb-content a.kb-tile, .kb-content button, .kb-content .btn, .kb-tabbar a, .kb-content summary')]
        .filter(el => { const r = el.getBoundingClientRect(); return r.width > 0 && r.height > 0 && r.height < 44; })
        .map(el => el.outerHTML.slice(0, 80)));
      assert.deepStrictEqual(small, [], 'cibles de 44 px');
      await page.click('.kb-tabbar a[href$="/tasks"]');
      await page.waitForURL(u => u.pathname.endsWith('/tasks'));
      assert.ok(await page.locator('.kb-tabbar a.active[href$="/tasks"]').count() === 1, 'onglet actif');
      await page.click('.kb-search-btn');
      await page.waitForURL(u => u.pathname.endsWith('/search'));
      await page.fill('#search-page-q', 'casques');
      await page.click('.kb-search-page button');
    } else {
      await page.fill('#kb-search-q', 'casques');
      await page.press('#kb-search-q', 'Enter');
    }
    await page.waitForURL(u => u.pathname.endsWith('/search'));
    assert.ok((await page.textContent('.kb-content')).includes('Tâches'), name + ' : résultats groupés');
    if (shots) await page.screenshot({ path: `${shots}/search-${name === 'téléphone' ? 'phone' : 'desk'}.png`, fullPage: true });
  }
  assert.deepStrictEqual(problems, []);
  await browser.close();
  console.log('Accueil : OK');
})().catch(e => { console.error(e); process.exit(1); });
