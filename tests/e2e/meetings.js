// Parcours des réunions (Playwright). Prérequis : serveur lancé (voir smoke.js).
// Usage : KB_URL=... KB_EMAIL=... KB_PASSWORD=... KB_DEMO_EMAIL=... KB_DEMO_PASSWORD=... node tests/e2e/meetings.js
const { chromium, devices } = require('playwright');
const assert = require('assert');
const fs = require('fs');

async function login(page, base, email, password) {
  await page.goto(base + '/login');
  await page.fill('#email', email);
  await page.fill('#password', password);
  await page.click('button[type=submit]');
  await page.waitForURL(u => !u.pathname.endsWith('/login'));
}
async function confirm(page) {
  const ok = page.locator('#kb-confirm [data-kb-confirm-ok]');
  await ok.waitFor({ state: 'visible' });
  await ok.click();
}
async function smallTargets(p) {
  return p.evaluate(() => [...document.querySelectorAll('.kb-content button, .kb-content .btn, .kb-content input:not([type=hidden]):not([type=checkbox]):not(.btn-check), .kb-content select')]
    .filter(el => { const r = el.getBoundingClientRect(); return r.width > 0 && r.height > 0; })
    .filter(el => el.getBoundingClientRect().height < 44)
    .map(el => `${el.tagName.toLowerCase()}${el.id ? '#' + el.id : ''} "${(el.innerText || el.value || '').trim().slice(0, 20)}" ${Math.round(el.getBoundingClientRect().height)}px`));
}

(async () => {
  const base = process.env.KB_URL || 'http://127.0.0.1:8080';
  if (!process.env.KB_DEMO_EMAIL) { console.log('KB_DEMO_EMAIL absent : parcours ignoré.'); return; }
  const shots = process.env.KB_SHOTS || '';
  const browser = await chromium.launch();
  const ctx = await browser.newContext({ viewport: { width: 1366, height: 900 } });
  const page = await ctx.newPage();
  const problems = [];
  page.on('pageerror', e => problems.push(e.message));
  page.on('console', m => { if (m.type() === 'error') problems.push(m.text()); });

  await login(page, base, process.env.KB_EMAIL, process.env.KB_PASSWORD);
  const title = 'Comité e2e ' + Date.now();
  await page.goto(base + '/meetings');
  await page.click('text=Nouvelle réunion');
  assert.match(await page.locator('h1').innerText(), /Nouvelle réunion/);
  const start = new Date(Date.now() - 20 * 60000), end = new Date(Date.now() + 40 * 60000);
  const local = d => new Date(d.getTime() - d.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
  await page.fill('#title', title);
  await page.fill('#start', local(start));
  await page.fill('#end', local(end));
  const demoLabel = page.locator('label', { hasText: 'Awa' }).first();
  await demoLabel.click();
  await page.click('form.card button[type=submit]');
  await page.waitForURL(/\/meetings\/\d+\/agenda$/);
  const id = page.url().match(/meetings\/(\d+)/)[1];

  await page.fill('#title-0', 'Sécurité du chantier');
  await page.fill('#duration-0', '15');
  await page.fill('#title-1', 'Avancement');
  await page.selectOption('#presenter-1', { label: await page.locator('#presenter-1 option', { hasText: 'Awa' }).first().innerText() });
  if (shots) await page.screenshot({ path: shots + '/agenda.png', fullPage: true });
  await page.click('button:has-text("Enregistrer")');
  await page.waitForURL(base + '/meetings/' + id);
  await page.click('button:has-text("Envoyer la convocation")');
  await confirm(page);
  await page.waitForSelector('text=Convocation envoyée');

  await page.click('text=Rédiger le compte rendu');
  await page.waitForURL(/\/minutes$/);
  await page.locator('textarea[name^="notes["]').first().fill('Port du casque rappelé à tous.');
  await page.locator('label', { hasText: 'Présent' }).first().click();
  await page.fill('#dec-0', 'Contrôle des EPI chaque lundi');
  await page.fill('#act-0', 'Commander des casques');
  await page.fill('#act-due-0', new Date(Date.now() + 3 * 86400000).toISOString().slice(0, 10));
  await page.selectOption('#act-who-0', { label: await page.locator('#act-who-0 option', { hasText: 'Awa' }).first().innerText() });
  if (shots) await page.screenshot({ path: shots + '/minutes.png', fullPage: true });
  await page.click('button:has-text("Enregistrer le brouillon")');
  await page.waitForSelector('text=Brouillon enregistré');
  assert.strictEqual(await page.inputValue('#act-0'), 'Commander des casques');
  await page.click('button:has-text("Enregistrer et diffuser")');
  await confirm(page); // la confirmation doit garder le bouton « diffuser »
  await page.waitForURL(base + '/meetings/' + id, { timeout: 5000 }).catch(async () => {
    throw new Error('Diffusion : resté sur ' + page.url() + ' — ' + (await page.locator('.alert').allInnerTexts()).join(' | '));
  });
  await page.waitForSelector('.kb-badge:has-text("Compte rendu diffusé")');
  for (const t of ['Port du casque', 'Contrôle des EPI', 'Commander des casques']) {
    assert.ok(await page.locator(`text=${t}`).count() > 0, t);
  }
  if (shots) await page.screenshot({ path: shots + '/show.png', fullPage: true });
  await page.emulateMedia({ media: 'print' });
  assert.strictEqual(await page.locator('.kb-sidebar').isVisible(), false, 'menu masqué à l\'impression');
  assert.strictEqual(await page.locator('button:has-text("Imprimer")').isVisible(), false, 'boutons masqués à l\'impression');
  await page.emulateMedia({ media: 'screen' });

  // Le participant voit son action et la marque faite, sur téléphone.
  const phone = await browser.newContext({ ...devices['Pixel 7'] });
  const p2 = await phone.newPage();
  p2.on('pageerror', e => problems.push(e.message));
  await login(p2, base, process.env.KB_DEMO_EMAIL, process.env.KB_DEMO_PASSWORD);
  // L'action diffusée est devenue une tâche : on l'ouvre depuis la réunion et on la termine.
  await p2.goto(base + '/tasks?source=meeting');
  await p2.locator('.kb-task', { hasText: 'Commander des casques' }).first().waitFor();
  const noScroll = await p2.evaluate(() => document.documentElement.scrollWidth <= innerWidth);
  assert.ok(noScroll, 'pas de défilement horizontal sur téléphone');
  const small = await smallTargets(p2);
  assert.deepStrictEqual(small, [], 'cibles tactiles ≥ 44 px');
  if (shots) await p2.screenshot({ path: shots + '/actions-phone.png', fullPage: true });
  await p2.goto(base + '/meetings/' + id);
  await p2.click('.kb-action-title a:has-text("Commander des casques")');
  await p2.waitForURL(/\/tasks\/\d+$/);
  await p2.click('.kb-task-states button[value=done]');
  await p2.waitForSelector('text=Tâche : terminée');
  await p2.goto(base + '/meetings/' + id);
  assert.ok(await p2.locator('.kb-action-done', { hasText: 'Commander des casques' }).count() > 0, 'action faite côté réunion');
  await p2.goto(base + '/meetings/' + id + '/minutes');
  assert.ok(await p2.locator('text=Le compte rendu est diffusé').count() > 0);
  await p2.goto(base + '/meetings/' + id);
  if (shots) await p2.screenshot({ path: shots + '/show-phone.png', fullPage: true });
  assert.ok(await p2.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'réunion sans défilement horizontal');

  await browser.close();
  assert.deepStrictEqual(problems, [], 'aucune erreur JavaScript');
  console.log('Parcours réunions OK');
})().catch(e => { console.error(e); process.exit(1); });
