// Design commun des pages (Playwright, lot 12) : chaque page a son en-tête avec l'icône du module, les listes ont le bandeau ;
// lot 13 : messagerie et feuille « Plus » ; sur ordinateur et téléphone : aucun défilement horizontal, cibles de 44 px dans l'en-tête et les onglets, aucune erreur console ni CSP.
// Usage : KB_URL=... KB_EMAIL=... KB_PASSWORD=... node tests/e2e/pages.js (compte administrateur)
const { chromium, devices } = require('playwright');
const assert = require('assert');

const bands = ['/tasks', '/workflows', '/announcements', '/projects', '/meetings', '/documents', '/calendar', '/directory', '/notifications',
  '/profile', '/admin', '/admin/users', '/admin/departments', '/admin/positions', '/admin/roles', '/admin/workflow-types', '/admin/audit', '/admin/backups'];
const plain = ['/tasks/new', '/workflows/new', '/projects/new', '/admin/users/create', '/profile/password', '/meetings/decisions', '/chat/channels', '/search?q=a'];

(async () => {
  const base = process.env.KB_URL || 'http://127.0.0.1:8080';
  if (!process.env.KB_EMAIL) { console.log('KB_EMAIL absent : parcours ignoré.'); return; }
  const browser = await chromium.launch();
  const problems = [];
  for (const [name, opts] of [['ordinateur', { viewport: { width: 1366, height: 900 } }], ['téléphone', devices['iPhone 13']]]) {
    const page = await (await browser.newContext(opts)).newPage();
    page.on('pageerror', e => problems.push(name + ' : ' + e.message));
    page.on('console', m => { if (m.type() === 'error') problems.push(name + ' ' + page.url() + ' : ' + m.text()); });
    await page.goto(base + '/login');
    await page.fill('#email', process.env.KB_EMAIL);
    await page.fill('#password', process.env.KB_PASSWORD);
    await page.click('button[type=submit]');
    await page.waitForURL(u => !u.pathname.endsWith('/login'));
    for (const path of [...bands, ...plain]) {
      const res = await page.goto(base + path);
      assert.ok(res.status() < 400, `${name} ${path} : HTTP ${res.status()}`);
      const head = page.locator('.kb-page-title').first();
      if (path.startsWith('/meetings') || bands.includes(path)) assert.ok(await head.evaluate(el => el.classList.contains('kb-band')), `${name} ${path} : bandeau`);
      else assert.ok(!(await head.evaluate(el => el.classList.contains('kb-band'))), `${name} ${path} : en-tête simple`);
      assert.ok(await head.locator('.kb-page-icon svg').count() === 1, `${name} ${path} : icône du module`);
      assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), `${name} ${path} : pas de défilement horizontal`);
      const small = await page.evaluate(() => [...document.querySelectorAll('.kb-page-title a, .kb-page-title button, .kb-tabs a')]
        .filter(el => { const r = el.getBoundingClientRect(); return r.width > 0 && r.height > 0 && r.height < 44; })
        .map(el => el.outerHTML.slice(0, 80)));
      assert.deepStrictEqual(small, [], `${name} ${path} : cibles de 44 px`);
    }
    // Un compteur du bandeau mène à la liste filtrée.
    await page.goto(base + '/tasks');
    await page.click('.kb-band .kb-counter[href*="due=late"]');
    await page.waitForURL(u => u.search.includes('due=late'));
    assert.ok(await page.locator('.kb-filter-note').isVisible(), `${name} : filtre affiché`);
    // Lot 13 : liste des conversations sans débordement ; sur téléphone, barre du bas et feuille « Plus ».
    await page.goto(base + '/chat');
    assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), `${name} /chat : pas de défilement horizontal`);
    if (name === 'téléphone') {
      assert.ok(await page.locator('.kb-tabbar').isVisible(), 'barre du bas sur la liste des conversations');
      await page.goto(base + '/');
      await page.click('.kb-tabbar button[data-bs-target="#kb-more"]');
      await page.locator('#kb-more.show').waitFor();
      assert.ok(await page.locator('#kb-more a[href$="/admin"]').isVisible(), 'feuille Plus : administration pour un administrateur');
      await page.click('#kb-more .btn-close');
      await page.locator('#kb-more.show').waitFor({ state: 'detached' }).catch(() => {});
    }
  }
  assert.deepStrictEqual(problems, []);
  await browser.close();
  console.log('Pages : OK');
})().catch(e => { console.error(e); process.exit(1); });
