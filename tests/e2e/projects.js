// Parcours des projets (Playwright) : créer un projet avec un membre et un jalon, une tâche depuis le projet,
// la terminer sur téléphone, voir l'avancement bouger, atteindre le jalon.
// Usage : KB_URL=... KB_EMAIL=... KB_PASSWORD=... KB_DEMO_EMAIL=... KB_DEMO_PASSWORD=... node tests/e2e/projects.js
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
  return p.evaluate(() => [...document.querySelectorAll('.kb-content button, .kb-content .btn, .kb-content input:not([type=hidden]):not([type=checkbox]):not(.btn-check), .kb-content select')]
    .filter(el => { const r = el.getBoundingClientRect(); return r.width > 0 && r.height > 0; })
    .filter(el => el.getBoundingClientRect().height < 44)
    .map(el => `${el.tagName.toLowerCase()}${el.id ? '#' + el.id : ''} "${(el.innerText || el.value || '').trim().slice(0, 20)}" ${Math.round(el.getBoundingClientRect().height)}px`));
}
const noHScroll = p => p.evaluate(() => document.documentElement.scrollWidth <= innerWidth);

(async () => {
  const base = process.env.KB_URL || 'http://127.0.0.1:8080';
  if (!process.env.KB_DEMO_EMAIL) { console.log('KB_DEMO_EMAIL absent : parcours ignoré.'); return; }
  const shots = process.env.KB_SHOTS || '';
  const browser = await chromium.launch();
  const problems = [];
  const watch = p => { p.on('pageerror', e => problems.push(e.message)); p.on('console', m => { if (m.type() === 'error') problems.push(m.text()); }); };
  const page = await (await browser.newContext({ viewport: { width: 1366, height: 900 } })).newPage();
  watch(page);

  // Création du projet avec la personne de démonstration comme membre.
  await login(page, base, process.env.KB_EMAIL, process.env.KB_PASSWORD);
  const stamp = Date.now();
  const name = 'Projet e2e ' + stamp;
  await page.goto(base + '/projects');
  await page.click('text=Nouveau projet');
  await page.fill('#name', name);
  await page.fill('#code', 'E2E-' + String(stamp).slice(-6));
  await page.selectOption('#status', 'active');
  await page.fill('#people-filter', 'Diallo');
  await page.locator('#project-people label:visible', { hasText: 'Diallo' }).first().locator('input').check();
  await page.click('button:has-text("Créer le projet")');
  await page.waitForSelector('text=Projet créé.');
  const projectUrl = page.url().replace(/\?.*$/, '');
  assert.ok(await page.locator('text=Pas encore de tâche').count() > 0);

  // Jalon puis tâche créée depuis le projet, confiée à la personne de démonstration.
  await page.goto(projectUrl + '?tab=milestones');
  await page.fill('#milestone-title', 'Fondations coulées');
  await page.fill('#milestone-due', new Date(Date.now() + 10 * 86400000).toISOString().slice(0, 10));
  await page.click('button:has-text("Ajouter")');
  await page.waitForSelector('text=Jalon ajouté.');
  await page.goto(projectUrl);
  await page.click('a:has-text("Nouvelle tâche")');
  await page.fill('#title', 'Coffrer les semelles ' + stamp);
  const demo = await page.locator('#assignee option', { hasText: 'Diallo' }).first().getAttribute('value');
  await page.selectOption('#assignee', demo);
  await page.selectOption('#milestone', await page.locator('#milestone optgroup[label*="' + name + '"] option').first().getAttribute('value'));
  await page.click('button:has-text("Créer la tâche")');
  await page.waitForLoadState();
  assert.ok(page.url().includes('tab=tasks'), 'tâche créée : ' + page.url() + ' ' + (await page.locator('.invalid-feedback, .alert').allInnerTexts()).join(' | '));
  assert.ok(page.url().includes('tab=tasks'), 'retour sur les tâches du projet');
  assert.ok(await page.locator('.kb-task', { hasText: 'Coffrer les semelles ' + stamp }).count() === 1);
  if (shots) await page.screenshot({ path: shots + '/project-tasks.png', fullPage: true });

  // Téléphone : le membre voit le projet, termine sa tâche, l'avancement passe à 100 %.
  const p2 = await (await browser.newContext({ ...devices['Pixel 7'] })).newPage();
  watch(p2);
  await login(p2, base, process.env.KB_DEMO_EMAIL, process.env.KB_DEMO_PASSWORD);
  await p2.goto(base + '/projects');
  await p2.locator('.kb-project', { hasText: name }).waitFor();
  assert.ok(await noHScroll(p2), 'liste des projets sans défilement horizontal');
  assert.deepStrictEqual(await smallTargets(p2), [], 'cibles ≥ 44 px (liste)');
  if (shots) await p2.screenshot({ path: shots + '/projects-phone.png', fullPage: true });
  await p2.click(`.kb-project-name:has-text("${name}")`);
  assert.ok(await p2.locator('text=0 %').count() > 0, 'avancement à 0 %');
  assert.ok(await noHScroll(p2), 'projet sans défilement horizontal');
  assert.deepStrictEqual(await smallTargets(p2), [], 'cibles ≥ 44 px (projet)');
  if (shots) await p2.screenshot({ path: shots + '/project-phone.png', fullPage: true });
  await p2.goto(projectUrl + '?tab=tasks');
  await p2.click(`.kb-task-title:has-text("Coffrer les semelles ${stamp}")`);
  await p2.click('.kb-task-states button[value=done]');
  await p2.waitForSelector('text=Tâche : terminée');
  assert.ok(await p2.locator('text=Fondations coulées').count() > 0, 'jalon affiché sur la tâche');
  await p2.goto(projectUrl);
  assert.ok(await p2.locator('text=100 %').count() > 0, 'avancement à 100 %');
  assert.strictEqual(await p2.locator('a:has-text("Modifier")').count(), 0, 'un membre ne gère pas le projet');

  // Le chef de projet marque le jalon atteint.
  await page.goto(projectUrl + '?tab=milestones');
  await page.click('button:has-text("Atteint")');
  await page.waitForSelector('text=Jalon atteint.');
  assert.ok(await page.locator('.kb-milestone-done', { hasText: 'Fondations coulées' }).count() === 1);
  if (shots) await page.screenshot({ path: shots + '/project-milestones.png', fullPage: true });
  await page.goto(projectUrl);
  if (shots) await page.screenshot({ path: shots + '/project-desktop.png', fullPage: true });

  assert.deepStrictEqual(problems, [], 'aucune erreur JavaScript');
  await browser.close();
  console.log('Parcours projets OK');
})().catch(e => { console.error(e); process.exit(1); });
