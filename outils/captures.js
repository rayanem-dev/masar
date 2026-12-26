// Captures FR / AR de la démonstration (données fictives) dans kit/captures. tests/serveur.sh puis node outils/captures.js
const { chromium } = require('playwright'), path = require('path');
const BASE = process.env.BASE || 'http://127.0.0.1:8765', OUT = path.join(__dirname, '../kit/captures');
(async () => {
  const b = await chromium.launch();
  for (const [format, vp] of [['bureau', { width: 1280, height: 800 }], ['mobile', { width: 390, height: 844 }]]) for (const l of ['fr', 'ar']) {
    const ctx = await b.newContext({ viewport: vp, deviceScaleFactor: format === 'mobile' ? 2 : 1 });
    await ctx.route((u) => u.hostname === 'naim.jawladev.com', (r) => r.abort());
    await ctx.route('**/themedynamique.json', (r) => r.fulfill({ json: { actif: false } }));   // sans décor de fête
    await ctx.addInitScript((x) => localStorage.setItem('masar-lang', x), l);
    const p = await ctx.newPage();
    const calme = async () => { await p.waitForTimeout(250); await p.waitForLoadState('networkidle'); };
    const photo = async (n) => { await calme(); await p.screenshot({ path: `${OUT}/${n}-${format}-${l}.png` }); };
    await p.goto(BASE + '/'); await p.waitForSelector('#cx'); await photo('1-connexion');
    await p.fill('[name=identifiant]', 'demo'); await p.fill('[name=mot_de_passe]', 'demo'); await p.click('#cx button'); await p.waitForSelector('nav a');
    for (const [n, h] of [['2-tableau', 'tableau'], ['3-candidats', 'candidats'], ['5-planning', 'planning'], ['6-paiements', 'paiements']]) { await p.evaluate((x) => { location.hash = '#/' + x; }, h); await photo(n); }
    await p.evaluate(() => { location.hash = '#/candidats'; }); await calme(); await p.click('.cand a'); await p.waitForSelector('#qr', { state: 'attached' }); await photo('4-fiche');
    await p.locator('#qr + .row button').first().click(); await p.waitForSelector('img.qr');
    const jeton = (await p.locator('#qr p').innerText()).split('#/moi/')[1];
    await p.evaluate((j) => { location.hash = '#/moi/' + j; }, jeton); await photo('7-candidat');
    await ctx.close();
  }
  await b.close();
})();
