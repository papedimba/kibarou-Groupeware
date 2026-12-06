// Parcours des tâches (Playwright) : création, Kanban (glisser-déposer et menu), commentaire avec photo sur téléphone, terminer.
// Usage : KB_URL=... KB_EMAIL=... KB_PASSWORD=... KB_DEMO_EMAIL=... KB_DEMO_PASSWORD=... node tests/e2e/tasks.js
const { chromium, devices } = require('playwright');
const assert = require('assert');
const { execFileSync } = require('child_process');
const os = require('os');
const path = require('path');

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

(async () => {
  const base = process.env.KB_URL || 'http://127.0.0.1:8080';
  if (!process.env.KB_DEMO_EMAIL) { console.log('KB_DEMO_EMAIL absent : parcours ignoré.'); return; }
  const shots = process.env.KB_SHOTS || '';
  const browser = await chromium.launch();
  const problems = [];
  const ctx = await browser.newContext({ viewport: { width: 1366, height: 900 } });
  const page = await ctx.newPage();
  page.on('pageerror', e => problems.push(e.message));
  page.on('console', m => { if (m.type() === 'error') problems.push(m.text()); });

  // Création : confiée à la personne de démonstration.
  await login(page, base, process.env.KB_EMAIL, process.env.KB_PASSWORD);
  const title = 'Tâche e2e ' + Date.now();
  await page.goto(base + '/tasks');
  await page.click('text=Nouvelle tâche');
  await page.fill('#title', title);
  await page.fill('#description', 'Vérifier le stock de ciment.');
  const demo = await page.locator('#assignee option', { hasText: 'Diallo' }).first().getAttribute('value');
  await page.selectOption('#assignee', demo);
  await page.selectOption('#priority', 'high');
  await page.click('button:has-text("Créer la tâche")');
  await page.waitForSelector('text=Tâche créée.');
  const taskUrl = page.url();

  // Kanban : glisser de « À faire » à « En cours » par la poignée, puis menu « Déplacer » vers « En attente ».
  await page.goto(base + '/tasks?tab=delegated&view=board');
  const card = () => page.locator('.kb-task', { hasText: title });
  assert.strictEqual(await card().locator('xpath=ancestor::section').getAttribute('data-status'), 'todo');
  const grip = await card().locator('.kb-task-grip').boundingBox();
  const target = await page.locator('.kb-board-col[data-status=doing]').boundingBox();
  await page.mouse.move(grip.x + grip.width / 2, grip.y + grip.height / 2);
  await page.mouse.down();
  await page.mouse.move(target.x + target.width / 2, target.y + 80, { steps: 8 });
  await page.mouse.up();
  await page.waitForResponse(r => r.url().endsWith('/status'));
  await page.reload();
  assert.strictEqual(await card().locator('xpath=ancestor::section').getAttribute('data-status'), 'doing', 'glisser-déposer enregistré');
  if (shots) await page.screenshot({ path: shots + '/tasks-board.png', fullPage: true });
  await card().locator('summary').click();
  await card().locator('.kb-task-move-menu button[value=waiting]').click();
  await page.waitForSelector('text=Tâche : en attente');
  assert.strictEqual(await card().locator('xpath=ancestor::section').getAttribute('data-status'), 'waiting', 'menu Déplacer');

  // Téléphone : la responsable la voit, commente avec une photo et la termine.
  const jpg = path.join(os.tmpdir(), 'kb-e2e-photo.jpg');
  execFileSync('php', ['-r', '$i = imagecreatetruecolor(1200, 900); imagefill($i, 0, 0, imagecolorallocate($i, 200, 120, 40)); imagejpeg($i, $argv[1]);', jpg]);
  const phone = await browser.newContext({ ...devices['Pixel 7'] });
  const p2 = await phone.newPage();
  p2.on('pageerror', e => problems.push(e.message));
  p2.on('console', m => { if (m.type() === 'error') problems.push(m.text()); });
  await login(p2, base, process.env.KB_DEMO_EMAIL, process.env.KB_DEMO_PASSWORD);
  assert.ok(await p2.locator('#tasks-title').count() > 0, 'encart Mes tâches');
  await p2.goto(base + '/tasks?view=list');
  await p2.locator('.kb-task', { hasText: title }).waitFor();
  assert.ok(await p2.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'liste sans défilement horizontal');
  assert.deepStrictEqual(await smallTargets(p2), [], 'cibles tactiles ≥ 44 px (liste)');
  if (shots) await p2.screenshot({ path: shots + '/tasks-phone.png', fullPage: true });
  await p2.goto(base + '/tasks?view=board');
  assert.ok(await p2.evaluate(() => document.body.scrollWidth <= innerWidth), 'Kanban : défilement dans le tableau seulement');
  await p2.goto(taskUrl);
  await p2.fill('#body', 'Stock vérifié, photo jointe.');
  await p2.setInputFiles('#files', jpg);
  await p2.click('button:has-text("Publier")');
  await p2.waitForSelector('text=Commentaire ajouté.');
  await p2.locator('.kb-task-files img').waitFor();
  assert.ok(await p2.locator('.kb-task-files img').evaluate(img => img.complete && img.naturalWidth > 0), 'vignette affichée');
  assert.ok(await p2.evaluate(() => document.documentElement.scrollWidth <= innerWidth), 'fiche sans défilement horizontal');
  assert.deepStrictEqual(await smallTargets(p2), [], 'cibles tactiles ≥ 44 px (fiche)');
  if (shots) await p2.screenshot({ path: shots + '/task-phone.png', fullPage: true });
  await p2.click('.kb-task-states button[value=done]');
  await p2.waitForSelector('text=Tâche : terminée');

  // Le créateur voit l'historique complet.
  await page.goto(taskUrl);
  await page.click('.kb-task-history summary');
  for (const text of ['a créé la tâche', 'En cours', 'En attente', 'Terminée']) {
    assert.ok(await page.locator('.kb-task-history', { hasText: text }).count() > 0, 'historique : ' + text);
  }
  if (shots) await page.screenshot({ path: shots + '/task-desktop.png', fullPage: true });

  assert.deepStrictEqual(problems, [], 'aucune erreur JavaScript');
  await browser.close();
  console.log('Parcours tâches OK');
})().catch(e => { console.error(e); process.exit(1); });
