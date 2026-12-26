// Parcours de tous les écrans (démo + candidat), FR / EN / AR, clair / sombre, 390 et 1280 px :
// aucune erreur JavaScript, aucun appel refusé, aucun débordement, aucun bouton flottant superposé.
const { chromium } = require('playwright');
const BASE = process.env.BASE || 'http://127.0.0.1:8765', OUT = process.env.OUT || '';
(async () => {
  const b = await chromium.launch(), pb = [];
  let vues = 0;
  for (const largeur of [390, 1280]) {
    const ctx = await b.newContext({ viewport: { width: largeur, height: 844 } });
    await ctx.route((u) => u.hostname === 'naim.jawladev.com', (r) => r.abort());
    const p = await ctx.newPage();
    p.on('pageerror', (e) => pb.push('js ' + e.message));
    p.on('response', (r) => { if (r.status() >= 400 && !(r.status() === 401 && /a=moi/.test(r.url()))) pb.push(r.status() + ' ' + r.url()); });
    const controle = async (nom) => {
      await p.waitForLoadState('networkidle'); vues++;
      const d = await p.evaluate(() => {
        const W = document.documentElement.clientWidth, out = [];
        if (document.documentElement.scrollWidth > W + 1) out.push('débordement ' + [...document.querySelectorAll('body *')].filter((e) => e.getBoundingClientRect().right > W + 1 || e.getBoundingClientRect().left < -1).slice(0, 3).map((e) => e.tagName + '.' + e.className).join(' '));
        const tous = [...document.querySelectorAll('body *')].filter((e) => { if (e.closest('dialog')) return false; /* fenêtre modale : au-dessus de tout, voulu */ const s = getComputedStyle(e), r = e.getBoundingClientRect(); return (s.position === 'fixed' || s.position === 'sticky') && s.pointerEvents !== 'none' && s.visibility !== 'hidden' && r.width && r.height; });
        const f = tous.filter((e) => !tous.some((x) => x !== e && x.contains(e)));
        for (let i = 0; i < f.length; i++) for (let j = i + 1; j < f.length; j++) { const a = f[i].getBoundingClientRect(), c = f[j].getBoundingClientRect(); if (a.left < c.right && c.left < a.right && a.top < c.bottom && c.top < a.bottom) out.push(`superposition ${f[i].className} / ${f[j].className}`); }
        if (/undefined|\[object|NaN/.test(document.querySelector('main').innerText)) out.push('texte cassé');
        return out;
      });
      d.forEach((x) => pb.push(`${largeur} ${nom} : ${x}`));
    };
    const aller = async (h) => { await p.evaluate((x) => { location.hash = x; }, h); await p.waitForTimeout(60); await p.waitForLoadState('networkidle'); };
    const reglerLangue = async (l, th) => {   // par le sélecteur, comme un utilisateur
      await p.evaluate((t) => window.BasDePage.theme(t), th);
      await p.locator('select:has(option[value="ar"]):has(option[value="en"])').selectOption(l); await p.waitForTimeout(80); await p.waitForLoadState('networkidle');
      const titre = await p.evaluate(() => (document.querySelector('nav a') || document.querySelector('main label, main h2'))?.textContent || '');
      if (titre && l === 'ar' && !/[\u0600-\u06FF]/.test(titre)) pb.push(`titre non traduit en arabe : ${titre}`);
    };
    const photo = async (n) => { if (OUT) await p.screenshot({ path: `${OUT}/${n}.png` }); };

    await p.goto(BASE + '/'); await p.waitForSelector('#cx');
    await controle('connexion');
    if (largeur === 390) await photo('connexion');
    await p.fill('[name=identifiant]', 'demo'); await p.fill('[name=mot_de_passe]', 'demo'); await p.click('#cx button'); await p.waitForSelector('nav a');
    let jeton = '';
    for (const th of ['light', 'dark']) for (const l of ['fr', 'en', 'ar']) {
      await reglerLangue(l, th);
      for (const h of ['#/tableau', '#/candidats', '#/planning', '#/code', '#/examens', '#/paiements', '#/moyens', '#/rappels', '#/reglages', '#/compte', '#/aide', '#/nouveautes']) {
        await aller(h); await controle(`${l} ${th} ${h}`);
        if (largeur === 390 && l === 'fr' && th === 'light' && ['#/tableau', '#/planning'].includes(h)) await photo(h.slice(2));
      }
      await aller('#/candidats'); await p.click('.cand a'); await p.waitForSelector('#qr', { state: 'attached' }); await controle(`${l} ${th} fiche`);
      if (largeur === 390 && l === 'ar' && th === 'dark') await photo('fiche-ar');
      if (largeur === 1280 && l === 'fr' && th === 'light') await photo('fiche-bureau');
    }
    // Formulaire, erreur de conflit lisible, reçu, lien candidat
    await reglerLangue('fr', 'light'); await aller('#/candidats');
    await p.getByRole('button', { name: 'Nouveau candidat' }).click(); await controle('formulaire');
    await p.fill('dialog [name=nom]', 'Parcours'); await p.fill('dialog [name=prenom]', 'Test' + largeur); await p.selectOption('dialog [name=categorie_id]', { index: 1 });
    await p.click('dialog button.p'); await p.getByText('Test' + largeur + ' Parcours').waitFor();
    await aller('#/paiements'); await p.getByRole('button', { name: 'Imprimer' }).first().click(); await p.getByText('Signature').waitFor(); await controle('reçu');
    await aller('#/candidats'); await p.click('.cand a'); await p.getByRole('button', { name: 'Créer le lien / QR' }).click(); await p.waitForSelector('img.qr'); await controle('qr');
    jeton = (await p.locator('#qr p').innerText()).split('#/moi/')[1];
    for (const l of ['fr', 'ar']) { await aller('#/moi/' + jeton); await reglerLangue(l, 'light'); await aller('#/moi/' + jeton); await p.getByRole('heading', { level: 1 }).waitFor(); await controle('candidat ' + l); if (largeur === 390 && l === 'ar') await photo('candidat-ar'); }
    await ctx.close();
  }
  console.log(vues, 'vues ;', pb.length, 'problème(s)'); [...new Set(pb)].slice(0, 30).forEach((x) => console.log(' -', x));
  await b.close(); process.exit(pb.length ? 1 : 0);
})();
