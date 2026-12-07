// Parcours des demandes (Playwright) : la personne de démonstration demande un congé sur ordinateur ;
// l'administrateur (direction) le valide sur téléphone ; la demandeuse voit la décision puis annule ce congé à venir.
// Usage : KB_URL=... KB_EMAIL=... KB_PASSWORD=... KB_DEMO_EMAIL=... KB_DEMO_PASSWORD=... node tests/e2e/workflows.js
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
const iso = d => d.toISOString().slice(0, 10);

(async () => {
  const base = process.env.KB_URL || 'http://127.0.0.1:8080';
  if (!process.env.KB_DEMO_EMAIL) { console.log('KB_DEMO_EMAIL absent : parcours ignoré.'); return; }
  const shots = process.env.KB_SHOTS || '';
  const browser = await chromium.launch();
  const problems = [];
  const watch = p => { p.on('pageerror', e => problems.push(e.message)); p.on('console', m => { if (m.type() === 'error') problems.push(m.text()); }); };
  // Congé de 2 jours dans 3 semaines (lundi-mardi) : moins de 5 jours ouvrés, une seule étape.
  const start = new Date(Date.now() + 21 * 86400000);
  start.setUTCDate(start.getUTCDate() + ((8 - start.getUTCDay()) % 7));
  const from = iso(start), to = iso(new Date(start.getTime() + 86400000));

  // Demande sur ordinateur.
  const page = await (await browser.newContext({ viewport: { width: 1366, height: 900 } })).newPage();
  watch(page);
  await login(page, base, process.env.KB_DEMO_EMAIL, process.env.KB_DEMO_PASSWORD);
  await page.goto(base + '/workflows/new');
  if (shots) await page.screenshot({ path: shots + '/wf-choose.png', fullPage: true });
  await page.click('a:has-text("Congé / absence")');
  await page.fill('#wf-f1-from', from);
  await page.fill('#wf-f1-to', to);
  await page.selectOption('#wf-f2', 'Congé annuel');
  await page.fill('#wf-f3', 'Démarches administratives.');
  await page.click('button:has-text("Envoyer la demande")');
  await page.waitForSelector('text=Demande envoyée.');
  const url = page.url();
  assert.ok(/\/workflows\/\d+$/.test(url), 'page de la demande');
  assert.ok(await page.locator('.kb-wf-steps .is-current').count() === 1, 'étape en cours');
  if (shots) await page.screenshot({ path: shots + '/wf-request.png', fullPage: true });

  // Validation sur téléphone par la direction.
  const phone = await (await browser.newContext({ ...devices['iPhone 13'] })).newPage();
  watch(phone);
  await login(phone, base, process.env.KB_EMAIL, process.env.KB_PASSWORD);
  await phone.goto(base + '/');
  await phone.locator('.kb-wf-todo a:has-text("Voir")').click();
  await phone.locator('.kb-ann-title', { hasText: 'Congé / absence' }).first().waitFor();
  await phone.goto(url);
  await phone.waitForSelector('text=Votre décision');
  assert.ok(await phone.locator('.kb-wf-data dd:has-text("Congé annuel")').count() === 1, 'réponses affichées');
  assert.ok(await noHScroll(phone), 'pas de défilement horizontal (demande)');
  const small = await smallTargets(phone);
  assert.deepStrictEqual(small, [], 'cibles de 44 px : ' + small.join(', '));
  if (shots) await phone.screenshot({ path: shots + '/wf-decide-phone.png', fullPage: true });
  await phone.fill('#comment', 'Bon congé.');
  await phone.click('button:has-text("Approuver")');
  await phone.waitForSelector('text=Décision enregistrée : approuvée.');
  await phone.goto(base + '/workflows/new/1');
  assert.ok(await noHScroll(phone), 'pas de défilement horizontal (formulaire)');
  assert.deepStrictEqual(await smallTargets(phone), [], 'cibles de 44 px (formulaire)');

  // Demandeuse : approuvée, historique, puis annulation du congé à venir.
  await page.reload();
  await page.waitForSelector('.kb-badge:has-text("Approuvée")');
  assert.ok(await page.locator('text=Bon congé.').count() === 1, 'commentaire dans l\'historique');
  await page.click('button:has-text("Annuler la demande")');
  await page.locator('#kb-confirm [data-kb-confirm-ok]').click();
  await page.waitForSelector('text=Demande annulée.');

  await browser.close();
  assert.deepStrictEqual(problems, [], 'erreurs JavaScript : ' + problems.join(' | '));
  console.log('Parcours demandes OK');
})().catch(e => { console.error(e); process.exit(1); });
