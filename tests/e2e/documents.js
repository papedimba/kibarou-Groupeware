// Parcours des documents (Playwright) : créer un dossier, envoyer un gros fichier découpé (9 Mo, au-delà de la limite
// d'envoi direct), nouvelle version, rétablissement, recherche, corbeille et restauration ; mise en page sur téléphone
// (personne de démonstration de la direction). La lecture seule est vérifiée par DocumentPagesTest.
// Usage : KB_URL=... KB_EMAIL=... KB_PASSWORD=... KB_DEMO_EMAIL=... KB_DEMO_PASSWORD=... node tests/e2e/documents.js
const { chromium, devices } = require('playwright');
const assert = require('assert');
const fs = require('fs');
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
  return p.evaluate(() => [...document.querySelectorAll('.kb-content button, .kb-content .btn, .kb-content input:not([type=hidden]):not([type=checkbox]), .kb-content select, .kb-docs-spaces a')]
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
  const dir = fs.mkdtempSync(path.join(os.tmpdir(), 'kb-docs-'));
  const pdf = (extra) => Buffer.concat([Buffer.from('%PDF-1.4\n1 0 obj<<>>endobj\n'), extra, Buffer.from('\ntrailer<<>>\n%%EOF\n')]);
  const big = path.join(dir, `plan-general-${stamp}.pdf`);
  fs.writeFileSync(big, pdf(Buffer.alloc(9 * 1024 * 1024, 37))); // 9 Mo : 3 morceaux
  const v2 = path.join(dir, `plan-general-${stamp}.pdf`.replace('.pdf', '-v2.pdf'));
  fs.writeFileSync(v2, pdf(Buffer.from('% version 2')));

  const browser = await chromium.launch();
  const problems = [];
  const watch = p => { p.on('pageerror', e => problems.push(e.message)); p.on('console', m => { if (m.type() === 'error') problems.push(m.text()); }); };
  const page = await (await browser.newContext({ viewport: { width: 1366, height: 900 } })).newPage();
  watch(page);

  // Espace Entreprise (géré par l'administrateur) : nouveau dossier.
  await login(page, base, process.env.KB_EMAIL, process.env.KB_PASSWORD);
  await page.goto(base + '/documents');
  await page.click('.kb-docs-spaces a:has-text("Entreprise")');
  const folder = 'Procédures ' + stamp;
  await page.click('summary:has-text("Nouveau dossier")');
  await page.fill('#folder-name', folder);
  await page.click('button:has-text("Créer")');
  await page.waitForSelector('text=Dossier créé.');
  const folderUrl = page.url();

  // Gros fichier : envoi découpé avec progression, puis rechargement.
  let chunks = 0;
  page.on('request', r => { if (r.url().includes('/chunk?offset=')) chunks++; });
  await page.setInputFiles('#doc-files', big);
  await page.click('.kb-doc-drop button[type=submit]');
  await page.waitForSelector(`.kb-doc-list a:has-text("plan-general-${stamp}.pdf")`, { timeout: 60000 });
  assert.strictEqual(chunks, 3, 'envoyé en 3 morceaux');
  if (shots) await page.screenshot({ path: shots + '/docs-folder.png', fullPage: true });
  assert.ok(await noHScroll(page), 'pas de défilement horizontal (dossier)');

  // Fiche : nouvelle version découpée avec note, puis rétablissement de la version 1.
  await page.click(`.kb-doc-list a:has-text("plan-general-${stamp}.pdf")`);
  await page.waitForSelector('h1');
  const fileUrl = page.url();
  await page.setInputFiles('#v-file', v2);
  await page.fill('#v-note', 'indice B');
  await page.click('button:has-text("Déposer")');
  await page.waitForSelector('text=indice B');
  assert.ok(await page.locator('.kb-doc-version', { hasText: 'Version 2' }).locator('text=Actuelle').count() === 1);
  assert.ok(await page.locator('h1', { hasText: `plan-general-${stamp}.pdf` }).count() === 1, 'le nom du fichier ne change pas');
  await page.locator('.kb-doc-version', { hasText: 'Version 1' }).locator('button:has-text("Rétablir")').click();
  await page.click('.modal.show button:has-text("Rétablir")');
  await page.waitForSelector('text=Version rétablie');
  assert.ok(await page.locator('.kb-doc-version', { hasText: 'Version 3' }).locator('text=Actuelle').count() === 1);
  // Téléchargement de la version courante : même taille que le gros fichier.
  const [download] = await Promise.all([page.waitForEvent('download'), page.click('a.btn:has-text("Télécharger")')]);
  assert.strictEqual(fs.statSync(await download.path()).size, fs.statSync(big).size);
  if (shots) await page.screenshot({ path: shots + '/docs-file.png', fullPage: true });

  // Recherche, corbeille et restauration.
  await page.fill('#doc-q', 'plan-general-' + stamp);
  await page.press('#doc-q', 'Enter');
  await page.waitForSelector(`.kb-doc-list a:has-text("plan-general-${stamp}.pdf")`);
  await page.goto(fileUrl);
  await page.click('form[action$="/delete"] button');
  await page.click('.modal.show button:has-text("Mettre à la corbeille")');
  await page.waitForSelector('text=Fichier mis à la corbeille.');
  assert.ok(page.url().startsWith(folderUrl.split('?')[0]));
  await page.click('a:has-text("Corbeille")');
  await page.locator('.kb-doc-row', { hasText: `plan-general-${stamp}.pdf` }).locator('button:has-text("Restaurer")').click();
  await page.waitForSelector('text=Élément restauré.');
  await page.goto(fileUrl);
  assert.ok(await page.locator('h1', { hasText: `plan-general-${stamp}.pdf` }).count() === 1, 'fichier restauré');

  // Téléphone, personne de démonstration (direction) : dossier et fiche sans défilement horizontal, cibles de 44 px.
  const phone = await (await browser.newContext({ ...devices['iPhone 13'] })).newPage();
  watch(phone);
  await login(phone, base, process.env.KB_DEMO_EMAIL, process.env.KB_DEMO_PASSWORD);
  await phone.goto(folderUrl);
  await phone.waitForSelector(`.kb-doc-list a:has-text("plan-general-${stamp}.pdf")`);
  assert.strictEqual(await phone.locator('#doc-files').count(), 1, 'direction : envoi possible dans l\'espace Entreprise');
  assert.ok(await noHScroll(phone), 'pas de défilement horizontal (téléphone)');
  const smallPhone = await smallTargets(phone);
  assert.deepStrictEqual(smallPhone, [], 'cibles de 44 px (téléphone) : ' + smallPhone.join(', '));
  await phone.goto(fileUrl);
  assert.ok(await noHScroll(phone), 'pas de défilement horizontal (fiche, téléphone)');
  if (shots) await phone.screenshot({ path: shots + '/docs-phone.png', fullPage: true });

  await browser.close();
  fs.rmSync(dir, { recursive: true, force: true });
  assert.deepStrictEqual(problems, [], 'erreurs navigateur : ' + problems.join(' | '));
  console.log('Parcours documents OK');
})().catch(e => { console.error(e); process.exit(1); });
