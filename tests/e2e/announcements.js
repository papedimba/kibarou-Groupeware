// Parcours des annonces (Playwright) : la direction publie une annonce importante pour toute l'entreprise ;
// la personne de démonstration la voit en bandeau sur téléphone, la lit et la confirme ; l'auteur voit le suivi.
// Usage : KB_URL=... KB_EMAIL=... KB_PASSWORD=... KB_DEMO_EMAIL=... KB_DEMO_PASSWORD=... node tests/e2e/announcements.js
const { chromium, devices } = require('playwright');
const assert = require('assert');

async function login(page, base, email, password) {
  await page.goto(base + '/login');
  await page.fill('#email', email);
  await page.fill('#password', password);
  await page.click('button[type=submit]');
  await page.waitForURL(u => !u.pathname.endsWith('/login'));
}
async function smallTargets(p) {
  return p.evaluate(() => [...document.querySelectorAll('.kb-content button, .kb-content .btn, .kb-content input:not([type=hidden]):not([type=checkbox]):not([type=radio]), .kb-content select')]
    .filter(el => { const r = el.getBoundingClientRect(); return r.width > 0 && r.height > 0; })
    .filter(el => el.getBoundingClientRect().height < 44)
    .map(el => `${el.tagName.toLowerCase()}${el.id ? '#' + el.id : ''} "${(el.innerText || el.value || '').trim().slice(0, 20)}" ${Math.round(el.getBoundingClientRect().height)}px`));
}
const noHScroll = p => p.evaluate(() => document.documentElement.scrollWidth <= innerWidth);

(async () => {
  const base = process.env.KB_URL || 'http://127.0.0.1:8080';
  if (!process.env.KB_DEMO_EMAIL) { console.log('KB_DEMO_EMAIL absent : parcours ignoré.'); return; }
  const shots = process.env.KB_SHOTS || '';
  const stamp = Date.now();
  const title = 'Consigne de sécurité ' + stamp;
  const browser = await chromium.launch();
  const problems = [];
  const watch = p => { p.on('pageerror', e => problems.push(e.message)); p.on('console', m => { if (m.type() === 'error') problems.push(m.text()); }); };
  const page = await (await browser.newContext({ viewport: { width: 1366, height: 900 } })).newPage();
  watch(page);

  // Publication par l'administrateur.
  await login(page, base, process.env.KB_EMAIL, process.env.KB_PASSWORD);
  await page.goto(base + '/announcements');
  await page.click('a:has-text("Nouvelle annonce")');
  await page.fill('#title', title);
  await page.fill('#body', 'Port du casque et du gilet obligatoire sur tous les chantiers.\nMerci de confirmer.');
  await page.check('input[name=audience][value=all]');
  await page.check('input[name=important]');
  await page.click('button:has-text("Publier ou programmer")');
  await page.waitForSelector('text=Annonce publiée.');
  const url = page.url();
  assert.ok(await page.locator('text=ont confirmé').count() === 1, 'bloc de suivi');
  if (shots) await page.screenshot({ path: shots + '/ann-author.png', fullPage: true });

  // Téléphone : bandeau à l'accueil, lecture, confirmation.
  const phone = await (await browser.newContext({ ...devices['iPhone 13'] })).newPage();
  watch(phone);
  await login(phone, base, process.env.KB_DEMO_EMAIL, process.env.KB_DEMO_PASSWORD);
  await phone.goto(base + '/');
  const banner = phone.locator('.kb-ann-banner', { hasText: title });
  await banner.waitFor();
  assert.ok(await noHScroll(phone), 'pas de défilement horizontal (accueil)');
  if (shots) await phone.screenshot({ path: shots + '/ann-home-phone.png' });
  await banner.locator('a.btn:has-text("Lire et confirmer")').click();
  await phone.waitForSelector('h1:has-text("' + title + '")');
  const small = await smallTargets(phone);
  assert.deepStrictEqual(small, [], 'cibles de 44 px : ' + small.join(', '));
  assert.ok(await noHScroll(phone), 'pas de défilement horizontal (annonce)');
  await phone.click('button:has-text("J\'ai pris connaissance")');
  await phone.waitForSelector('text=prise de connaissance est enregistrée');
  await phone.goto(base + '/');
  assert.strictEqual(await phone.locator('.kb-ann-banner', { hasText: title }).count(), 0, 'bandeau disparu');

  // Suivi de l'auteur : la confirmation est comptée, la personne n'est plus dans la liste.
  await page.goto(url);
  const demoName = await phone.evaluate(() => document.querySelector('.kb-header .dropdown-toggle')?.innerText.trim() || '');
  assert.ok((await page.locator('.kb-ann-stats').innerText()).match(/[1-9]\d* \/ \d+ ont confirmé/), 'confirmation comptée');
  if (demoName) assert.ok(!(await page.locator('.card-body').last().innerText()).includes('Pas encore confirmé : ' + demoName));
  // Nettoyage : retrait.
  await page.click('form[action$="/withdraw"] button');
  await page.click('.modal.show button:has-text("Retirer")');
  await page.waitForSelector('text=Annonce retirée.');

  await browser.close();
  assert.deepStrictEqual(problems, [], 'erreurs navigateur : ' + problems.join(' | '));
  console.log('Parcours annonces OK');
})().catch(e => { console.error(e); process.exit(1); });
