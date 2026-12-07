// Double authentification (Playwright, téléphone) : la personne de démonstration l'active (QR code affiché, code calculé
// comme le ferait l'application), se reconnecte avec un code, puis avec un code de secours, et la désactive à la fin.
// Usage : KB_URL=... KB_DEMO_EMAIL=... KB_DEMO_PASSWORD=... node tests/e2e/two-factor.js
const { chromium, devices } = require('playwright');
const crypto = require('crypto');
const assert = require('assert');

function totp(secret, offset = 0) {
  const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
  let bits = '';
  for (const c of secret) bits += alphabet.indexOf(c).toString(2).padStart(5, '0');
  const key = Buffer.from(bits.match(/.{8}/g).map(b => parseInt(b, 2)));
  const counter = Buffer.alloc(8);
  counter.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30000) + offset));
  const h = crypto.createHmac('sha1', key).update(counter).digest();
  const o = h[19] & 15;
  return String((h.readUInt32BE(o) & 0x7fffffff) % 1000000).padStart(6, '0');
}

(async () => {
  const base = process.env.KB_URL || 'http://127.0.0.1:8080';
  if (!process.env.KB_DEMO_EMAIL) { console.log('KB_DEMO_EMAIL absent : parcours ignoré.'); return; }
  const shots = process.env.KB_SHOTS || '';
  const browser = await chromium.launch();
  const context = await browser.newContext({ ...devices['iPhone 13'] });
  const page = await context.newPage();
  const problems = [];
  page.on('pageerror', e => problems.push(e.message));
  page.on('console', m => { if (m.type() === 'error') problems.push(m.text()); });
  const password = async () => {
    await page.goto(base + '/login');
    await page.fill('#email', process.env.KB_DEMO_EMAIL);
    await page.fill('#password', process.env.KB_DEMO_PASSWORD);
    await page.click('button[type=submit]');
  };

  await password();
  await page.waitForURL(u => !u.pathname.endsWith('/login'));
  await page.goto(base + '/profile/security');
  const qr = await page.$eval('img[data-qr]', img => ({ src: img.src.slice(0, 15), w: img.naturalWidth }));
  assert.ok(qr.src.startsWith('data:image/gif') && qr.w > 100, 'QR code dessiné');
  if (shots) await page.screenshot({ path: shots + '/2fa-setup.png', fullPage: true });
  const secret = (await page.$eval('[data-totp-secret]', el => el.textContent)).replace(/\s/g, '');
  await page.fill('#code', totp(secret));
  await page.fill('#enable_password', process.env.KB_DEMO_PASSWORD);
  await page.click('form[action$="/profile/security/enable"] button');
  await page.waitForSelector('[data-recovery-codes]');
  const codes = await page.$$eval('[data-recovery-codes] code', els => els.map(e => e.textContent));
  assert.strictEqual(codes.length, 10);
  if (shots) await page.screenshot({ path: shots + '/2fa-codes.png', fullPage: true });
  const small = await page.evaluate(() => [...document.querySelectorAll('.kb-content button, .kb-content .btn, .kb-content input:not([type=hidden])')]
    .filter(el => el.getBoundingClientRect().height > 0 && el.getBoundingClientRect().height < 44).map(el => el.outerHTML.slice(0, 60)));
  assert.deepStrictEqual(small, [], 'cibles de 44 px');

  // Reconnexion : code de l'application (pas suivant : celui de l'activation est déjà utilisé).
  await page.click('[data-logout] button, form[action$="/logout"] button').catch(async () => {
    await page.evaluate(() => document.querySelector('form[action$="/logout"]').submit());
  });
  await page.waitForURL(u => u.pathname.endsWith('/login'));
  await password();
  await page.waitForURL(u => u.pathname.endsWith('/login/code'));
  if (shots) await page.screenshot({ path: shots + '/2fa-login.png' });
  await page.fill('#code', totp(secret, 1));
  await page.click('button[type=submit]');
  await page.waitForSelector('.kb-content');

  // Reconnexion avec un code de secours.
  await page.evaluate(() => document.querySelector('form[action$="/logout"]').submit());
  await page.waitForURL(u => u.pathname.endsWith('/login'));
  await password();
  await page.waitForURL(u => u.pathname.endsWith('/login/code'));
  await page.fill('#code', codes[0]);
  await page.click('button[type=submit]');
  await page.waitForSelector('.kb-content');

  // Désactivation (remet le compte de démonstration dans son état).
  await page.goto(base + '/profile/security');
  assert.ok((await page.textContent('.kb-content')).includes('9 sur 10'));
  await page.fill('#disable_password', process.env.KB_DEMO_PASSWORD);
  await page.fill('#disable_code', codes[1]);
  await page.click('form[action$="/profile/security/disable"] button');
  await page.waitForSelector('img[data-qr]');
  assert.deepStrictEqual(problems, []);
  await browser.close();
  console.log('Double authentification : OK');
})().catch(e => { console.error(e); process.exit(1); });
