// Tests de l'API sur le serveur local (tests/serveur.sh). node --test tests/api.test.js
const test = require('node:test'), assert = require('node:assert'), crypto = require('node:crypto');
const BASE = process.env.BASE || 'http://127.0.0.1:8765';

function client() {
  let cookie = '';
  return async (a, corps, plus = {}) => {
    const post = corps !== undefined, form = corps instanceof FormData;
    const r = await fetch(`${BASE}/api.php?a=${a}`, { method: post ? 'POST' : 'GET',
      headers: { cookie, ...(post ? { 'X-Masar': '1', ...(form ? {} : { 'Content-Type': 'application/json' }) } : {}), ...plus },
      body: post ? (form ? corps : JSON.stringify(corps)) : undefined });
    const c = r.headers.get('set-cookie'); if (c) cookie = c.split(';')[0];
    const t = await r.text();
    let d; try { d = JSON.parse(t); } catch { d = { brut: t }; }
    return { code: r.status, ...d };
  };
}
const CLE = 'cle-console-de-test-0123456789abcdef0123';
async function console_(methode, route, corps = '', idem = crypto.randomBytes(16).toString('hex'), nonce = crypto.randomBytes(16).toString('hex')) {
  const chemin = `/jawla-admin/v1/${route}`, t = Math.floor(Date.now() / 1000), b = corps ? JSON.stringify(corps) : '';
  const sig = crypto.createHmac('sha256', CLE).update([methode, chemin, t, nonce, crypto.createHash('sha256').update(b).digest('hex')].join('\n')).digest('hex');
  const r = await fetch(BASE + chemin, { method: methode, headers: { 'X-JD-Time': t, 'X-JD-Nonce': nonce, 'X-JD-Sig': sig, 'X-JD-Idem': idem }, body: b || undefined });
  const brut = Buffer.from(await r.arrayBuffer());
  let d; try { d = JSON.parse(brut); } catch { d = { brut }; }
  return { code: r.status, ...d };
}
const jour = (n) => new Intl.DateTimeFormat('sv-SE', { timeZone: 'Africa/Algiers' }).format(Date.now() + n * 864e5);

const g = client(), s = client(), m = client(), demo = client(), autre = client();
let cid, cid2, cand, veh, moniteur, paiement;

test('console : signature, rejeu, création de deux essais idempotente', async () => {
  assert.equal((await fetch(`${BASE}/jawla-admin/v1/ping`)).status, 401);
  const nonce = 'a'.repeat(32);
  assert.equal((await console_('GET', 'ping', '', undefined, nonce)).code, 200);
  assert.equal((await console_('GET', 'ping', '', undefined, nonce)).code, 401);
  const idem = 'b'.repeat(32);
  const a = await console_('POST', 'evaluation', { nom: 'École Une', contact_email: 'une@exemple.test', jours: 14 }, idem);
  assert.equal(a.code, 200, JSON.stringify(a)); assert.equal(a.client.licence.statut, 'essai');
  const a2 = await console_('POST', 'evaluation', { nom: 'École Une', contact_email: 'une@exemple.test', jours: 14 }, idem);
  assert.equal(a2.client.id, a.client.id);
  const b = await console_('POST', 'evaluation', { nom: 'École Deux', contact_email: 'deux@exemple.test', jours: 14 });
  cid = +a.client.id; cid2 = +b.client.id;
  assert.equal((await console_('GET', 'clients')).clients.length, 2);
  assert.ok(!JSON.stringify(await console_('GET', 'clients')).includes('hash'));
});

test('invitation puis connexion', async () => {
  const sql = (q) => require('node:child_process').execSync(`mysql -N masar_test -e "${q}"`).toString().trim();
  for (const [c, id, mail] of [[g, cid, 'une@exemple.test'], [autre, cid2, 'deux@exemple.test']]) {
    const jeton = crypto.randomBytes(32).toString('hex');
    sql(`UPDATE m_invitations SET jeton='${crypto.createHash('sha256').update(jeton).digest('hex')}' WHERE client_id=${id}`);
    assert.equal((await c('invitation', { jeton, mot_de_passe: 'court' })).err, 'mot_de_passe_court');
    assert.equal((await c('invitation', { jeton, mot_de_passe: 'motdepasse-1' })).identifiant, mail);
    assert.equal((await c('invitation', { jeton, mot_de_passe: 'motdepasse-1' })).code, 404);
    assert.equal((await c('connexion', { identifiant: mail, mot_de_passe: 'faux' })).code, 401);
    assert.equal((await c('connexion', { identifiant: mail, mot_de_passe: 'motdepasse-1' })).code, 200);
  }
});

test('équipe, véhicule, candidat, isolation entre auto-écoles', async () => {
  assert.equal((await g('enregistrer', { entite: 'vehicules', immatriculation: 'X' }, { 'X-Masar': '' })).code, 403);
  const u = await g('utilisateurs', { nom: 'Sec', identifiant: 'sec@une', role: 'secretaire', mot_de_passe: 'motdepasse-2' });
  assert.equal(u.code, 200, JSON.stringify(u));
  moniteur = (await g('utilisateurs', { nom: 'Mon', identifiant: 'mon@une', role: 'moniteur', mot_de_passe: 'motdepasse-3' })).id;
  assert.equal((await autre('utilisateurs', { nom: 'x', identifiant: 'mon@une', role: 'moniteur', mot_de_passe: 'motdepasse-3' })).err, 'identifiant_pris');
  await s('connexion', { identifiant: 'sec@une', mot_de_passe: 'motdepasse-2' });
  await m('connexion', { identifiant: 'mon@une', mot_de_passe: 'motdepasse-3' });
  const cat = (await g('liste&entite=categories')).lignes.find((c) => c.code === 'B').id;
  veh = (await g('enregistrer', { entite: 'vehicules', immatriculation: 'T-1', categorie_id: cat })).id;
  assert.equal((await s('enregistrer', { entite: 'vehicules', immatriculation: 'T-2' })).code, 403);
  const c = await s('enregistrer', { entite: 'candidats', nom: 'Test', prenom: 'Un', categorie_id: cat, moniteur_id: moniteur, prix: 3000000 });
  assert.equal(c.code, 200, JSON.stringify(c)); cand = c.id;
  assert.equal((await s('enregistrer', { entite: 'candidats', nom: 'Y' })).err, 'champ_requis');
  assert.equal((await s('enregistrer', { entite: 'candidats', id: cand, naissance: '2026-02-31' })).err, 'valeur_invalide');
  assert.equal((await s('fiche&id=' + cand)).pieces.length, 5);
  assert.equal((await autre('fiche&id=' + cand)).code, 404);
  assert.equal((await autre('liste&entite=candidats')).lignes.length, 0);
});

test('planning sans conflit ; droits du moniteur', async () => {
  const lecon = { entite: 'lecons', candidat_id: cand, moniteur_id: moniteur, vehicule_id: veh, debut: `${jour(1)} 09:00`, fin: `${jour(1)} 10:00` };
  const l = await s('enregistrer', lecon); assert.equal(l.code, 200, JSON.stringify(l));
  assert.equal((await s('enregistrer', lecon)).err, 'conflit_moniteur');
  assert.equal((await s('enregistrer', { ...lecon, debut: `${jour(1)} 11:00`, fin: `${jour(1)} 10:00` })).err, 'horaire_invalide');
  await g('enregistrer', { entite: 'vehicules', id: veh, visite_fin: jour(0) });
  assert.equal((await s('enregistrer', { ...lecon, debut: `${jour(2)} 09:00`, fin: `${jour(2)} 10:00` })).err, 'vehicule_indisponible');
  assert.equal((await m('enregistrer', { entite: 'lecons', id: l.id, statut: 'faite', observation: 'ok' })).code, 200);
  assert.equal((await m('enregistrer', lecon)).code, 403);
  assert.equal((await m('paiements')).code, 403);
  const f = await m('fiche&id=' + cand);
  assert.equal(f.heures.conduite, 1); assert.equal(f.solde, undefined); assert.equal(f.candidat.prix, undefined);
});

test('paiements : reçus numérotés, annulation, retard, remboursement réservé au gérant', async () => {
  await s('enregistrer', { entite: 'echeances', candidat_id: cand, montant: 1000000, prevue_le: jour(-2) });
  assert.equal((await s('fiche&id=' + cand)).solde.retard, 1000000);
  paiement = await s('paiement', { candidat_id: cand, montant: 400000, mode: 'especes' });
  assert.equal(paiement.numero, 1);
  assert.equal((await s('annuler_paiement', { id: paiement.id, motif: 'erreur' })).code, 403);
  assert.equal((await s('paiement', { candidat_id: cand, montant: 100, remboursement: true })).code, 403);
  assert.equal((await g('annuler_paiement', { id: paiement.id, motif: 'erreur' })).code, 200);
  assert.equal((await s('paiement', { candidat_id: cand, montant: 1000000 })).numero, 2);
  const f = await s('fiche&id=' + cand);
  assert.equal(f.solde.paye, 1000000); assert.equal(f.solde.retard, 0); assert.equal(f.solde.reste, 2000000);
  assert.equal(f.paiements.length, 2);
  assert.equal((await s('recu&id=' + paiement.id)).paiement.numero, 1);
});

test('examens, séances, présences, rappels, tableau', async () => {
  const gr = (await s('enregistrer', { entite: 'groupes', nom: 'G1' })).id;
  assert.equal((await s('groupe&id=' + gr, { membres: [cand] })).code, 200);
  const se = await s('enregistrer', { entite: 'seances', groupe_id: gr, formateur_id: moniteur, debut: `${jour(1)} 09:30`, fin: `${jour(1)} 10:30` });
  assert.equal(se.err, 'conflit_moniteur');
  const ok = await s('enregistrer', { entite: 'seances', groupe_id: gr, formateur_id: moniteur, debut: `${jour(1)} 14:00`, fin: `${jour(1)} 16:00` });
  assert.equal((await m('presences&id=' + ok.id, { presences: { [cand]: 'present' } })).code, 200);
  assert.equal((await s('fiche&id=' + cand)).heures.code, 2);
  await s('enregistrer', { entite: 'examens', candidat_id: cand, type: 'code', date_examen: jour(1) });
  const r = await s('rappels');
  assert.ok(r.candidats.some((x) => x.sorte === 'examen' && x.message.includes('Un Test')));
  assert.ok(r.candidats.some((x) => x.sorte === 'piece'));
  const t = await s('tableau'); assert.equal(t.examens, 1); assert.equal(t.incomplets, 1);
});

test('pièce jointe, lien candidat, import et export', async () => {
  const piece = (await s('fiche&id=' + cand)).pieces[0].id;
  const f = new FormData(); f.set('id', piece); f.set('fichier', new Blob(['%PDF-1.4\n%test\n'], { type: 'application/pdf' }), 'a.pdf');
  assert.equal((await s('piece', f)).code, 200);
  assert.ok((await s('piece_fichier&id=' + piece)).brut.startsWith('%PDF'));
  assert.equal((await m('piece_fichier&id=' + piece)).code, 403);
  const faux = new FormData(); faux.set('id', piece); faux.set('fichier', new Blob(['<?php ?>']), 'x.php');
  assert.equal((await s('piece', faux)).err, 'fichier_refuse');
  const jeton = (await s('lien', { id: cand })).jeton, anonyme = client();
  const pub = await anonyme('candidat_public', { jeton });
  assert.equal(pub.prenom, 'Un'); assert.equal(pub.solde.reste, 2000000); assert.ok(!('nom' in pub));
  await s('lien', { id: cand, revoquer: true });
  assert.equal((await anonyme('candidat_public', { jeton })).code, 404);
  assert.equal((await s('import', { csv: 'nom;prenom;telephone;categorie;h_code;h_conduite;reste\nImport;Deux;;B;5;3;15000\n' })).nombre, 1);
  assert.equal((await s('import', { csv: 'A;B;;Z\n' })).err, 'ligne_invalide');
  await s('enregistrer', { entite: 'candidats', nom: '=1+1', prenom: 'x', categorie_id: (await s('liste&entite=categories')).lignes[0].id });
  assert.ok((await g('export')).brut.includes("'=1+1"));
  assert.equal((await s('export')).code, 403);
});

test('sauvegarde, restauration, refus vers un autre espace', async () => {
  const sv = await g('sauvegarde_creer', {}); assert.equal(sv.code, 200, JSON.stringify(sv));
  const nb = (await g('liste&entite=candidats')).lignes.length;
  await g('supprimer', { entite: 'candidats', id: cand });
  await g('enregistrer', { entite: 'groupes', nom: 'Après' });
  assert.equal((await g('restaurer', { id: sv.sauvegarde.id, confirme: 'faux' })).err, 'confirmation');
  const r = await g('restaurer', { id: sv.sauvegarde.id, confirme: 'École Une' }); assert.equal(r.code, 200, JSON.stringify(r));
  assert.equal((await g('liste&entite=candidats')).lignes.length, nb);
  assert.equal((await g('liste&entite=groupes')).lignes.length, 1);
  const fichier = await g('sauvegarde_fichier&id=' + sv.sauvegarde.id);
  assert.ok(!fichier.brut.includes('Test'));
  const liste = await console_('GET', 'sauvegardes');
  const brut = (await console_('GET', `sauvegardes/${sv.sauvegarde.id}/fichier`)).brut;
  const fd = new FormData(); fd.set('confirme', 'École Deux'); fd.set('fichier', new Blob([brut]), 'a.msr');
  assert.equal((await autre('restaurer', fd)).err, 'mauvais_espace');
  assert.ok(liste.sauvegardes.length >= 2);
  assert.equal((await console_('POST', 'sauvegarde', { espace: 'tous' })).sauvegardes.length, 2);
});

test('démo, licences : grâce en lecture seule, suspension', async () => {
  assert.equal((await demo('connexion', { identifiant: 'demo', mot_de_passe: 'demo' })).code, 200);
  assert.ok((await demo('liste&entite=candidats')).lignes.length >= 6);
  assert.equal((await demo('sauvegardes')).err, 'interdit_demo');
  assert.equal((await console_('GET', 'clients')).clients.length, 2);
  assert.equal((await console_('POST', 'licence', { id: cid, action: 'fin', date: jour(-2) })).client.licence.statut, 'grace');
  assert.equal((await g('enregistrer', { entite: 'groupes', nom: 'Z' })).err, 'lecture_seule');
  assert.equal((await g('liste&entite=groupes')).code, 200);
  await console_('POST', 'licence', { id: cid, action: 'suspendre' });
  assert.equal((await g('liste&entite=groupes')).err, 'licence_suspendu');
  await console_('POST', 'licence', { id: cid, action: 'reactiver' });
  assert.equal((await console_('POST', 'licence', { id: cid, action: 'convertir', type: 'annuel', fin: jour(365), limite_utilisateurs: 3 })).client.licence.type, 'annuel');
  assert.equal((await g('utilisateurs', { nom: 'D', identifiant: 'd@une', role: 'moniteur', mot_de_passe: 'motdepasse-4' })).err, 'limite_utilisateurs');
});
