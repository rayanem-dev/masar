'use strict';
(function () {
const $ = (s) => document.querySelector(s);
let langue = 'fr', moi = null, info = null, ref = {};
const IDX = { fr: -1, en: 0, ar: 1 };
const T = (fr) => (IDX[langue] < 0 ? fr : (window.TR[fr] || [fr, fr])[IDX[langue]]);
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const ltr = (s) => `<bdi dir="ltr">${esc(s)}</bdi>`;
const da = (c) => `<bdi>${(Number(c || 0) / 100).toLocaleString('fr-FR', { maximumFractionDigits: 2 })} ${T('DA')}</bdi>`;
const dj = (d) => (d ? ltr(String(d).slice(8, 10) + '/' + String(d).slice(5, 7) + '/' + String(d).slice(0, 4)) : '');
const dh = (d) => ltr(`${d.slice(8, 10)}/${d.slice(5, 7)} ${d.slice(11, 16)}`);
const creneau = (a, b) => ltr(`${a.slice(8, 10)}/${a.slice(5, 7)} ${a.slice(11, 16)}–${b.slice(11, 16)}`);   // d'un seul bloc : lisible aussi en arabe
const iso = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
const e = (c, t) => `<span class="e ${c}">${t}</span>`;
const li = (a, b = '', fin = '') => `<div class="l"><div>${a}<div class="d">${b}</div></div><div class="act">${fin}</div></div>`;
const liste = (l) => l.join('') || `<p class="d">${T('Rien pour le moment.')}</p>`;
const carte = (titre, h) => `<section class="c">${titre ? `<h2>${titre}</h2>` : ''}${h}</section>`;
const gs = () => moi && moi.role !== 'moniteur';
const gerant = () => moi && moi.role === 'gerant';

/* ---------- Actions déclarées dans le HTML (data-do) ---------- */
let actions = [];
const bouton = (texte, fn, cls = '') => `<button type="button" class="b ${cls}" data-do="${actions.push(fn) - 1}">${texte}</button>`;
document.addEventListener('click', (ev) => {
  const b = ev.target.closest('[data-do]');
  if (b) Promise.resolve(actions[+b.dataset.do](b)).catch(erreur);
});

/* ---------- API ---------- */
const ERREURS = { identifiants_invalides: 'Identifiant ou mot de passe incorrect.', trop_essais: 'Trop d’essais. Réessayez dans quelques minutes.', champ_requis: 'Un champ obligatoire est vide.', valeur_invalide: 'Valeur non valide.', horaire_invalide: 'Horaire non valide.', conflit_moniteur: 'Conflit : le moniteur est déjà occupé.', moniteur_indisponible: 'Le moniteur est indisponible.', conflit_vehicule: 'Conflit : le véhicule est déjà réservé.', vehicule_indisponible: 'Véhicule indisponible (hors service, assurance ou visite).', conflit_candidat: 'Conflit : le candidat est déjà occupé.', conflit_salle: 'Conflit : la salle est déjà prise.', utilise: 'Élément utilisé : suppression impossible.', identifiant_pris: 'Cet identifiant est déjà pris.', mot_de_passe_court: '8 caractères au moins pour le mot de passe.', limite_utilisateurs: 'Nombre maximal d’utilisateurs atteint.', interdit_demo: 'Indisponible en démonstration.', fichier_refuse: 'Fichier refusé (photo ou PDF, 5 Mo au plus).', licence_expire: 'Licence expirée ou suspendue. Contactez masar@jawladev.com.', licence_suspendu: 'Licence expirée ou suspendue. Contactez masar@jawladev.com.', lecture_seule: 'Licence expirée : lecture seule pendant le délai de grâce.', lien_invalide: 'Ce lien n’est plus valable.', mauvais_espace: 'Ce fichier appartient à une autre auto-école.', fichier_invalide: 'Fichier de sauvegarde non valide.', confirmation: 'Le nom saisi ne correspond pas.', ligne_invalide: 'Ligne non valide dans le fichier : ', interdit: 'Accès refusé.' };
async function api(a, corps) {
  const form = corps instanceof FormData;
  const r = await fetch('api.php?a=' + a, corps === undefined ? {} : { method: 'POST', headers: { 'X-Masar': '1', ...(form ? {} : { 'Content-Type': 'application/json' }) }, body: form ? corps : JSON.stringify(corps) });
  const d = await r.json().catch(() => ({}));
  if (!r.ok || !d.ok) {
    if (d.err === 'non_connecte' && moi) { moi = null; rendre(); }
    const x = new Error(d.err || 'erreur'); x.d = d; throw x;
  }
  return d;
}
let minuterie;
function dire(t) { const n = $('#toast'); n.textContent = t; n.hidden = false; (document.querySelector('dialog[open]') || document.body).append(n); clearTimeout(minuterie); minuterie = setTimeout(() => { n.hidden = true; }, 4500); }
function erreur(x) { if (!x.d) console.error(x); dire(T(ERREURS[x.message] || 'Une erreur est survenue.') + (x.d && x.d.ligne ? x.d.ligne : '')); }

/* ---------- Formulaires ---------- */
const STATUTS = { inscrit: 'Inscrit', code: 'Code', conduite: 'Conduite', examen: 'Examen', obtenu: 'Obtenu', abandon: 'Abandon' };
const TYPES = { code: 'Code', creneau: 'Créneau', conduite: 'Conduite' };
const RESULTATS = { attente: 'En attente', admis: 'Admis', ajourne: 'Ajourné', absent: 'Absent' };
const LECONS = { planifiee: 'Planifiée', faite: 'Faite', absent: 'Absent', annulee: 'Annulée' };
const MODES = { especes: 'Espèces', ccp: 'CCP / Baridimob', virement: 'Virement', cheque: 'Chèque' };
const ROLES = { gerant: 'Gérant', secretaire: 'Secrétaire', moniteur: 'Moniteur' };
const opts = (o) => Object.entries(o).map(([v, t]) => [v, T(t)]);
const nomCat = (c) => (c ? `${c.code} · ${(langue === 'ar' && c.nom_ar) || (langue === 'en' && c.nom_en) || c.nom_fr}` : '');
const parId = (nom, id) => (ref[nom] || []).find((x) => x.id === id);
const nomC = (id) => { const c = parId('candidats', id); return c ? `${esc(c.prenom)} ${esc(c.nom)}` : '—'; };
const nomM = (id) => esc(parId('utilisateurs', id)?.nom || '—');
const nomV = (id) => ltr(parId('vehicules', id)?.immatriculation || '—');
const choix = {
  categories: () => (ref.categories || []).filter((c) => c.actif).map((c) => [c.id, nomCat(c)]),
  moniteurs: () => (ref.utilisateurs || []).filter((u) => u.actif && u.role !== 'secretaire').map((u) => [u.id, u.nom]),
  candidats: () => (ref.candidats || []).filter((c) => !c.archive).map((c) => [c.id, `${c.prenom} ${c.nom}`]),
  vehicules: () => (ref.vehicules || []).map((v) => [v.id, `${v.immatriculation} ${v.modele || ''}`]),
  groupes: () => (ref.groupes || []).map((g) => [g.id, g.nom]),
};
/* champs : [nom, libellé, type, options] ; type = text|number|money|date|datetime|select|textarea|checkbox|file|password|email|tel */
function formulaire(titre, champs, valeurs, valider, extra = '') {
  const dlg = $('#dlg');
  const html = champs.map(([n, lib, type = 'text', o]) => {
    let v = valeurs[n] ?? '';
    if (type === 'checkbox') return `<label class="case"><input type="checkbox" name="${n}" ${Number(valeurs[n] ?? 1) ? 'checked' : ''}> ${T(lib)}</label>`;
    if (type === 'select') { const l = typeof o === 'string' ? [['', '—'], ...choix[o]()] : o; return `<label>${T(lib)}<select name="${n}">${l.map(([k, t]) => `<option value="${esc(k)}" ${String(k) === String(v) ? 'selected' : ''}>${esc(t)}</option>`).join('')}</select></label>`; }
    if (type === 'textarea') return `<label>${T(lib)}<textarea name="${n}" rows="3" dir="auto">${esc(v)}</textarea></label>`;
    if (type === 'money') { v = v === '' ? '' : v / 100; return `<label>${T(lib)}<input name="${n}" type="number" min="0" step="0.01" inputmode="decimal" value="${esc(v)}" data-money></label>`; }
    if (type === 'datetime') v = String(v).slice(0, 16).replace(' ', 'T');
    return `<label>${T(lib)}<input name="${n}" type="${type === 'datetime' ? 'datetime-local' : type}" value="${esc(v)}" ${type === 'file' ? 'accept="image/*,application/pdf"' : 'dir="auto"'}></label>`;
  }).join('');
  dlg.innerHTML = `<form><h2>${titre}</h2>${html}${extra}<div class="row"><button class="b p">${T('Enregistrer')}</button><button type="button" class="b" data-fermer>${T('Annuler')}</button></div></form>`;
  dlg.querySelector('[data-fermer]').onclick = () => dlg.close();
  dlg.querySelector('form').onsubmit = async (ev) => {
    ev.preventDefault();
    const f = ev.target, d = {};
    for (const [n, , type] of champs) {
      const c = f.elements[n];
      d[n] = type === 'checkbox' ? (c.checked ? 1 : 0) : type === 'file' ? c.files[0] : type === 'money' && c.value !== '' ? Math.round(Number(c.value) * 100) : c.value;
    }
    try { await valider(d, f); if (dlg.open && dlg.contains(f)) dlg.close(); dire(T('Enregistré.')); await rendre(); } catch (x) { erreur(x); }
  };
  if (!dlg.open) dlg.showModal();
}
const CHAMPS = {
  candidats: [['nom', 'Nom'], ['prenom', 'Prénom'], ['nom_ar', 'Nom en arabe'], ['categorie_id', 'Catégorie', 'select', 'categories'], ['telephone', 'Téléphone', 'tel'], ['email', 'E-mail', 'email'], ['naissance', 'Date de naissance', 'date'], ['adresse', 'Adresse'], ['tuteur', 'Tuteur (si mineur)'], ['moniteur_id', 'Moniteur référent', 'select', 'moniteurs'], ['statut', 'Statut', 'select', () => opts(STATUTS)], ['inscrit_le', "Date d'inscription", 'date'], ['prix', 'Prix de la formation (DA)', 'money'], ['h_code_reprise', 'Heures de code déjà faites', 'number'], ['h_conduite_reprise', 'Heures de conduite déjà faites', 'number'], ['notes', 'Notes', 'textarea']],
  lecons: [['candidat_id', 'Candidat', 'select', 'candidats'], ['moniteur_id', 'Moniteur', 'select', 'moniteurs'], ['vehicule_id', 'Véhicule', 'select', 'vehicules'], ['debut', 'Début', 'datetime'], ['fin', 'Fin', 'datetime'], ['statut', 'Statut', 'select', () => opts(LECONS)], ['observation', 'Observation', 'textarea']],
  seances: [['groupe_id', 'Groupe', 'select', 'groupes'], ['formateur_id', 'Formateur', 'select', 'moniteurs'], ['salle', 'Salle'], ['theme', 'Thème'], ['debut', 'Début', 'datetime'], ['fin', 'Fin', 'datetime']],
  groupes: [['nom', 'Nom'], ['categorie_id', 'Catégorie', 'select', 'categories'], ['actif', 'Actif', 'checkbox']],
  examens: [['candidat_id', 'Candidat', 'select', 'candidats'], ['type', 'Épreuve', 'select', () => opts(TYPES)], ['date_examen', 'Date', 'date'], ['heure', 'Heure', 'time'], ['lieu', 'Lieu'], ['numero', 'Numéro de passage'], ['resultat', 'Résultat', 'select', () => opts(RESULTATS)], ['remarque', 'Remarque']],
  vehicules: [['immatriculation', 'Immatriculation'], ['modele', 'Modèle'], ['categorie_id', 'Catégorie', 'select', 'categories'], ['actif', 'En service', 'checkbox'], ['assurance_fin', 'Fin d’assurance', 'date'], ['visite_fin', 'Fin de visite technique', 'date'], ['vidange_le', 'Dernière vidange', 'date']],
  indispos: [['moniteur_id', 'Moniteur', 'select', 'moniteurs'], ['vehicule_id', 'Véhicule', 'select', 'vehicules'], ['debut', 'Début', 'datetime'], ['fin', 'Fin', 'datetime'], ['motif', 'Motif']],
  categories: [['code', 'Code (lettre)'], ['nom_fr', 'Libellé en français'], ['nom_en', 'Libellé en anglais'], ['nom_ar', 'Libellé en arabe'], ['h_code', 'Heures de code', 'number'], ['h_conduite', 'Heures de conduite', 'number'], ['tarif', 'Tarif (DA)', 'money'], ['actif', 'Actif', 'checkbox']],
  echeances: [['montant', 'Montant (DA)', 'money'], ['prevue_le', 'Prévue le', 'date']],
  frais: [['libelle', 'Libellé'], ['montant', 'Montant (DA)', 'money'], ['date_frais', 'Date', 'date']],
};
function editer(entite, titre, ligne = {}, fixes = {}) {
  const champs = CHAMPS[entite].map(([n, l, t, o]) => [n, l, t, typeof o === 'function' ? o() : o]);
  formulaire(T(titre), champs, ligne, (d) => api('enregistrer', { entite, id: ligne.id, ...fixes, ...d }));
}
async function supprimer(entite, id, verbe = 'Supprimer') {
  if (!confirm(T(verbe) + ' — ' + T('Confirmer ?'))) return;
  await api('supprimer', { entite, id }); dire(T('Enregistré.')); await rendre();
}
const boutonsLigne = (entite, titre, x, suppr = true) => bouton(T('Modifier'), () => editer(entite, titre, x), 's') + (suppr ? bouton(T('Supprimer'), () => supprimer(entite, x.id), 's') : '');

async function charger(...noms) {
  await Promise.all(noms.map(async (n) => { ref[n] = (await api(n === 'utilisateurs' ? n : 'liste&entite=' + n)).lignes; }));
}

/* ---------- Écrans ---------- */
const semaine = { debut: null, moniteur: '', vehicule: '' };
function lundiSemaine() { const d = new Date(); d.setDate(d.getDate() - ((d.getDay() + 1) % 7)); return d; } // semaine algérienne : samedi → vendredi
const nomJour = (d) => new Intl.DateTimeFormat({ fr: 'fr-DZ', en: 'en-GB', ar: 'ar-DZ' }[langue], { weekday: 'long', day: 'numeric', month: 'short' }).format(d);
const lienExamen = (x) => `${T(TYPES[x.type])} · ${dj(x.date_examen)}${x.heure ? ' ' + ltr(x.heure) : ''}`;
const etatExamen = (r) => e(r === 'admis' ? 'ok' : r === 'attente' ? 'al' : 'no', T(RESULTATS[r]));
function ligneLecon(l) {
  return li(`${creneau(l.debut, l.fin)} · ${nomC(l.candidat_id)}`, `${nomM(l.moniteur_id)} · ${nomV(l.vehicule_id)}${l.observation ? ' · ' + esc(l.observation) : ''}`,
    e(l.statut === 'faite' ? 'ok' : l.statut === 'planifiee' ? 'al' : 'no', T(LECONS[l.statut])) + (gs() ? boutonsLigne('lecons', 'Leçon', l)
      : bouton(T('Modifier'), () => formulaire(T('Leçon'), [['statut', 'Statut', 'select', opts(LECONS)], ['observation', 'Observation', 'textarea']], l, (d) => api('enregistrer', { entite: 'lecons', id: l.id, ...d })), 's')));
}

const ECRANS = {
  tableau: { titre: 'Tableau de bord', roles: ['gerant', 'secretaire'], async rendu() {
    const auj = iso(new Date());
    const [t, l] = await Promise.all([api('tableau'), api(`liste&entite=lecons&du=${auj}&au=${auj}`), charger('candidats', 'vehicules', 'utilisateurs')]);
    const k = [[t.lecons, "Leçons aujourd'hui", '#/planning'], [t.examens, 'Examens à venir', '#/examens'], [t.retards, 'Échéances en retard', '#/rappels'], [t.incomplets, 'Dossiers incomplets', '#/rappels']];
    return `<div class="g k">${k.map(([v, n, h]) => `<a class="c b" href="${h}"><b>${v}</b><span class="d">${T(n)}</span></a>`).join('')}${t.reussite === null ? '' : `<div class="c"><b>${ltr(t.reussite + ' %')}</b><span class="d">${T('Taux de réussite')}</span></div>`}</div>`
      + carte(T("Aujourd'hui"), liste(l.lignes.reverse().map(ligneLecon)));
  } },
  candidats: { titre: 'Candidats', roles: ['gerant', 'secretaire', 'moniteur'], async rendu() {
    await charger('candidats', 'categories', 'utilisateurs');
    const ligne = (c) => `<div class="cand" data-s="${c.statut}" data-a="${c.archive}" data-t="${esc(`${c.prenom} ${c.nom} ${c.nom_ar || ''} ${c.telephone || ''}`.toLowerCase())}">`
      + li(`<a href="#/candidat/${c.id}">${esc(c.prenom)} ${esc(c.nom)}</a>`, `${esc(nomCat(parId('categories', c.categorie_id)))} · ${T(STATUTS[c.statut])}`,
        (c.solde && c.solde.retard > 0 ? e('no', T('En retard')) : '') + (gs() && c.incomplet ? e('al', T('Incomplet')) : '')) + '</div>';
    return (gs() ? `<div class="row">${bouton(T('Nouveau candidat'), () => editer('candidats', 'Nouveau candidat', { statut: 'inscrit', inscrit_le: iso(new Date()) }), 'p')}${bouton(T('Importer (CSV)'), importer)}${gerant() ? `<a class="b" href="api.php?a=export">${T('Exporter (CSV)')}</a>` : ''}</div>` : '')
      + `<div class="row"><input id="q" type="search" placeholder="${T('Rechercher…')}" aria-label="${T('Rechercher…')}"><select id="fs" aria-label="${T('Statut')}"><option value="">${T('Tous les statuts')}</option>${opts(STATUTS).map(([v, t]) => `<option value="${v}">${t}</option>`).join('')}<option value="archive">${T('Archivés')}</option></select></div>`
      + carte('', liste(ref.candidats.map(ligne)));
  }, apres() {
    const f = () => { const q = $('#q').value.toLowerCase(), s = $('#fs').value; document.querySelectorAll('.cand').forEach((n) => { n.hidden = !(n.dataset.t.includes(q) && (s === 'archive' ? n.dataset.a === '1' : n.dataset.a === '0' && (!s || n.dataset.s === s))); }); };
    $('#q').oninput = f; $('#fs').onchange = f; f();
  } },
  candidat: { titre: 'Candidat', roles: ['gerant', 'secretaire', 'moniteur'], cache: true, async rendu(id) {
    const [d] = await Promise.all([api('fiche&id=' + Number(id)), charger('candidats', 'categories', 'utilisateurs', 'vehicules')]);
    const c = d.candidat, cat = parId('categories', c.categorie_id);
    const barre = (n, v, max) => `${T(n)} — ${ltr(max ? `${v}/${max}` : v)} ${T('h')}<progress value="${v}" max="${max || Math.max(v, 1)}"></progress>`;
    let h = `<p class="d">${esc(nomCat(cat))} · ${T(STATUTS[c.statut])} · ${dj(c.inscrit_le)}${c.telephone ? ' · ' + ltr(c.telephone) : ''}${c.nom_ar ? ' · ' + esc(c.nom_ar) : ''}</p>`;
    if (gs()) h += `<div class="row">${bouton(T('Modifier'), () => editer('candidats', 'Candidat', c), 'p')}${c.archive ? '' : bouton(T('Archiver'), () => supprimer('candidats', c.id, 'Archiver'))}</div>`;
    let cartes = carte(T('Progression'), barre('Code', d.heures.code, cat?.h_code) + barre('Conduite', d.heures.conduite, cat?.h_conduite) + (c.notes ? `<p class="d">${esc(c.notes)}</p>` : ''));
    if (gs()) {
      const champsPiece = [['statut', 'Statut', 'select', opts({ fournie: 'Fournie', manquante: 'Manquante', expiree: 'Expirée' })], ['validite', 'Valable jusqu’au', 'date'], ['fichier', 'Fichier (photo ou PDF, 5 Mo)', 'file']];
      const envoyer = (base) => (v) => { const f = new FormData(); Object.entries({ ...base, ...v }).forEach(([k, x]) => { if (x !== undefined) f.set(k, x); }); return api('piece', f); };
      cartes += carte(T('Dossier'), liste(d.pieces.map((p) => li(esc(p.type), p.validite ? dj(p.validite) : '', e(p.statut === 'fournie' ? 'ok' : 'no', T({ fournie: 'Fournie', manquante: 'Manquante', expiree: 'Expirée' }[p.statut])) + (p.joint ? `<a class="b s" href="api.php?a=piece_fichier&id=${p.id}">${T('Voir')}</a>` : '') + bouton(T('Modifier'), () => formulaire(esc(p.type), champsPiece, p, envoyer({ id: p.id })), 's'))))
        + bouton(T('Ajouter'), () => formulaire(T('Pièce'), [['type', 'Pièce'], ...champsPiece], { statut: 'manquante' }, envoyer({ candidat_id: c.id })), 's'));
      const s = d.solde;
      cartes += carte(T('Paiements'), li(T('Total dû'), '', da(s.du)) + li(T('Payé'), '', da(s.paye)) + li(T('Reste'), '', da(s.reste)) + (s.retard ? li(T('Retard'), '', e('no', da(s.retard))) : '')
        + `<div class="row">${bouton(T('Encaisser'), () => encaisser(c.id), 'p')}</div>` + d.paiements.map((p) => lignePaiement(p)).join(''));
      cartes += carte(T('Échéancier'), liste(d.echeances.map((x) => li(dj(x.prevue_le), da(x.montant), boutonsLigne('echeances', 'Échéance', x)))) + bouton(T('Ajouter'), () => editer('echeances', 'Échéance', {}, { candidat_id: c.id }), 's'));
      cartes += carte(T('Frais supplémentaires'), liste(d.frais.map((x) => li(esc(x.libelle), `${dj(x.date_frais)} · ${da(x.montant)}`, boutonsLigne('frais', 'Frais supplémentaires', x)))) + bouton(T('Ajouter'), () => editer('frais', 'Frais supplémentaires', { date_frais: iso(new Date()) }, { candidat_id: c.id }), 's'));
      const n = {};
      const tentative = {}; [...d.examens].reverse().forEach((x) => { n[x.type] = (n[x.type] || 0) + 1; tentative[x.id] = n[x.type]; });
      cartes += carte(T('Examens'), liste(d.examens.map((x) => li(lienExamen(x), `${T('tentative')} ${tentative[x.id]}${x.lieu ? ' · ' + esc(x.lieu) : ''}`, etatExamen(x.resultat) + boutonsLigne('examens', 'Examen', x)))) + bouton(T('Ajouter'), () => editer('examens', 'Nouvel examen', { candidat_id: c.id, resultat: 'attente' }), 's'));
      cartes += carte(T('Accès candidat'), (d.lien_actif ? `<p class="d">${T('Un lien est actif. En créer un nouveau remplace l’ancien.')}</p>` : '') + `<div id="qr"></div><div class="row">${bouton(T('Créer le lien / QR'), () => creerLien(c.id), 'p')}${d.lien_actif ? bouton(T('Révoquer'), async () => { await api('lien', { id: c.id, revoquer: true }); await rendre(); }) : ''}</div>`);
    }
    return { titre: `${esc(c.prenom)} ${esc(c.nom)}`, html: h + `<div class="g">${cartes}</div>` + carte(T('Planning'), liste(d.lecons.map(ligneLecon))) };
  } },
  planning: { titre: 'Planning', roles: ['gerant', 'secretaire', 'moniteur'], async rendu() {
    semaine.debut ||= lundiSemaine();
    const jours = [...Array(7)].map((_, i) => { const d = new Date(semaine.debut); d.setDate(d.getDate() + i); return d; });
    const p = `&du=${iso(jours[0])}&au=${iso(jours[6])}`;
    const [l, s] = await Promise.all([api('liste&entite=lecons' + p), api('liste&entite=seances' + p), charger('candidats', 'vehicules', 'utilisateurs', 'groupes')]);
    const deplacer = (n) => { semaine.debut.setDate(semaine.debut.getDate() + n); return rendre(); };
    const nouvelle = () => { const fin = 540 + Number(info.reglages.duree_lecon || 60), hm = (n) => String(Math.floor(n / 60)).padStart(2, '0') + ':' + String(n % 60).padStart(2, '0');
      editer('lecons', 'Nouvelle leçon', { statut: 'planifiee', debut: `${iso(new Date())} 09:00`, fin: `${iso(new Date())} ${hm(fin)}` }); };
    const filtre = (x) => (!semaine.moniteur || String(x.moniteur_id ?? x.formateur_id) === semaine.moniteur) && (!semaine.vehicule || String(x.vehicule_id) === semaine.vehicule);
    const tout = [...l.lignes, ...s.lignes].filter(filtre).sort((a, b) => a.debut.localeCompare(b.debut));
    const sel = (id, libelle, o, v) => `<select id="${id}" aria-label="${libelle}"><option value="">${libelle}</option>${o.map(([k, t]) => `<option value="${k}" ${String(k) === v ? 'selected' : ''}>${esc(t)}</option>`).join('')}</select>`;
    return `<div class="row">${gs() ? bouton(T('Nouvelle leçon'), nouvelle, 'p') + bouton(T('Indisponibilité'), () => editer('indispos', 'Indisponibilité')) : ''}${bouton(T('Semaine précédente'), () => deplacer(-7))}${bouton(T('Cette semaine'), () => { semaine.debut = null; return rendre(); })}${bouton(T('Semaine suivante'), () => deplacer(7))}</div>`
      + (gs() ? `<div class="row">${sel('fm', T('Tous les moniteurs'), choix.moniteurs(), semaine.moniteur)}${sel('fv', T('Tous les véhicules'), choix.vehicules(), semaine.vehicule)}</div>` : '')
      + jours.map((j) => carte(esc(nomJour(j)), liste(tout.filter((x) => x.debut.startsWith(iso(j))).map((x) => (x.groupe_id
        ? li(`${creneau(x.debut, x.fin)} · ${esc(parId('groupes', x.groupe_id)?.nom)}`, `${T('Code')}${x.theme ? ' · ' + esc(x.theme) : ''}${x.salle ? ' · ' + esc(x.salle) : ''}`, bouton(T('Présences'), () => presences(x.id), 's'))
        : ligneLecon(x)))))).join('');
  }, apres() { for (const [id, k] of [['fm', 'moniteur'], ['fv', 'vehicule']]) { const n = $('#' + id); if (n) n.onchange = () => { semaine[k] = n.value; rendre(); }; } } },
  code: { titre: 'Code', roles: ['gerant', 'secretaire', 'moniteur'], async rendu() {
    await charger('groupes', 'seances', 'categories', 'utilisateurs', 'candidats');
    return (gs() ? `<div class="row">${bouton(T('Nouvelle séance'), () => editer('seances', 'Nouvelle séance'), 'p')}${bouton(T('Nouveau groupe'), () => editer('groupes', 'Nouveau groupe', { actif: 1 }))}</div>` : '')
      + `<div class="g">${carte(T('Groupes'), liste(ref.groupes.map((g) => li(esc(g.nom), esc(nomCat(parId('categories', g.categorie_id))), gs() ? bouton(T('Membres'), () => membres(g), 's') + boutonsLigne('groupes', 'Groupe', g) : ''))))}`
      + carte(T('Séances'), liste(ref.seances.map((s) => li(`${dh(s.debut)} · ${esc(parId('groupes', s.groupe_id)?.nom)}`, `${esc(s.theme)} ${esc(s.salle)} ${s.formateur_id ? '· ' + nomM(s.formateur_id) : ''}`, bouton(T('Présences'), () => presences(s.id), 's') + (gs() ? boutonsLigne('seances', 'Séances', s) : ''))))) + '</div>';
  } },
  examens: { titre: 'Examens', roles: ['gerant', 'secretaire'], async rendu() {
    await charger('examens', 'candidats');
    const sessions = {};
    ref.examens.forEach((x) => { (sessions[`${x.date_examen}|${x.type}`] ||= []).push(x); });
    return `<div class="row">${bouton(T('Nouvel examen'), () => editer('examens', 'Nouvel examen', { resultat: 'attente' }), 'p')}${bouton(T('Imprimer'), () => window.print())}</div>`
      + `<div class="g">${liste(Object.values(sessions).map((l) => carte(lienExamen({ ...l[0], heure: '' }), l.map((x) => li(`<a href="#/candidat/${x.candidat_id}">${nomC(x.candidat_id)}</a>`, `${x.heure ? ltr(x.heure) + ' · ' : ''}${esc(x.lieu)} ${x.numero ? '· ' + ltr(x.numero) : ''}`, etatExamen(x.resultat) + boutonsLigne('examens', 'Examen', x))).join(''))))}</div>`;
  } },
  paiements: { titre: 'Paiements', roles: ['gerant', 'secretaire'], async rendu() {
    const [d] = await Promise.all([api('paiements'), charger('candidats')]);
    return `<div class="g k"><div class="c"><b>${da(d.caisse)}</b><span class="d">${T('Caisse du jour')}</span></div><div class="c"><b>${da(d.reste)}</b><span class="d">${T('Reste à encaisser')}</span></div></div>`
      + `<div class="row">${bouton(T('Encaisser'), () => encaisser(), 'p')}</div>` + carte('', liste(d.lignes.map((p) => lignePaiement(p, `${esc(p.prenom)} ${esc(p.nom)}`))));
  } },
  moyens: { titre: 'Moyens', roles: ['gerant', 'secretaire'], async rendu() {
    await charger('vehicules', 'utilisateurs', 'indispos', 'categories');
    const auj = iso(new Date());
    return `<div class="row">${gerant() ? bouton(T('Ajouter') + ' · ' + T('Véhicule'), () => editer('vehicules', 'Véhicule', { actif: 1 }), 'p') : ''}${bouton(T('Indisponibilité'), () => editer('indispos', 'Indisponibilité'))}</div><div class="g">`
      + carte(T('Véhicules'), liste(ref.vehicules.map((v) => li(`${ltr(v.immatriculation)} ${esc(v.modele)}`, [v.assurance_fin && `${T('Fin d’assurance')} ${dj(v.assurance_fin)}`, v.visite_fin && `${T('Fin de visite technique')} ${dj(v.visite_fin)}`].filter(Boolean).join(' · '),
        (!v.actif || (v.assurance_fin && v.assurance_fin < auj) || (v.visite_fin && v.visite_fin < auj) ? e('no', '!') : e('ok', T('En service'))) + (gerant() ? boutonsLigne('vehicules', 'Véhicule', v) : '')))))
      + carte(T('Moniteurs'), liste(ref.utilisateurs.filter((u) => u.role === 'moniteur' && u.actif).map((u) => li(esc(u.nom), u.autorisation_fin ? `${T('Autorisation d’enseigner jusqu’au')} ${dj(u.autorisation_fin)}` : ''))))
      + carte(T('Indisponibilités'), liste(ref.indispos.map((i) => li(`${dh(i.debut)} → ${dh(i.fin)}`, `${i.moniteur_id ? nomM(i.moniteur_id) : nomV(i.vehicule_id)} ${esc(i.motif)}`, boutonsLigne('indispos', 'Indisponibilité', i))))) + '</div>';
  } },
  rappels: { titre: 'Rappels', roles: ['gerant', 'secretaire'], async rendu() {
    const d = await api('rappels');
    const noms = { lecon: 'Leçon', examen: 'Examen', echeance: 'Échéance', piece: 'Pièce' };
    const tel = (t) => String(t || '').replace(/\D/g, '').replace(/^0(?=\d{9}$)/, '213');
    return carte('', d.candidats.map((r) => li(`<a href="#/candidat/${r.candidat_id}">${esc(r.nom)}</a> · ${T(noms[r.sorte])} ${ltr(r.detail)}`, `<span dir="auto">${esc(r.message)}</span>`,
      (r.telephone ? `<a class="b s p" target="_blank" rel="noopener" href="https://wa.me/${tel(r.telephone)}?text=${encodeURIComponent(r.message)}">${T('WhatsApp')}</a><a class="b s" href="sms:${esc(r.telephone)}?body=${encodeURIComponent(r.message)}">SMS</a>` : '')
      + (r.email ? `<a class="b s" href="mailto:${esc(r.email)}?subject=Masar&body=${encodeURIComponent(r.message)}">${T('E-mail')}</a>` : ''))).join('') || `<p class="d">${T('Aucun rappel.')}</p>`)
      + (d.vehicules.length ? carte(T('Véhicules'), d.vehicules.map((v) => li(ltr(v.immatriculation), `${T('Fin d’assurance')} ${dj(v.assurance_fin) || '—'} · ${T('Fin de visite technique')} ${dj(v.visite_fin) || '—'}`)).join('')) : '');
  } },
  reglages: { titre: 'Réglages', roles: ['gerant'], async rendu() {
    await charger('categories', 'utilisateurs');
    const r = info.reglages;
    const champs = [['ecole_nom', 'Nom de l’auto-école'], ['ecole_adresse', 'Adresse'], ['ecole_telephone', 'Téléphone', 'tel'], ['duree_lecon', 'Durée d’une leçon (minutes)', 'number'], ['pieces', 'Pièces du dossier (une par ligne)', 'textarea'], ['msg_lecon', 'Message : leçon', 'textarea'], ['msg_examen', 'Message : examen', 'textarea'], ['msg_echeance', 'Message : échéance', 'textarea'], ['msg_piece', 'Message : pièce manquante', 'textarea']];
    const chUser = (u) => [['nom', 'Nom complet'], ['identifiant', 'Identifiant'], ['mot_de_passe', u.id ? 'Nouveau mot de passe' : 'Mot de passe', 'password'], ['role', 'Rôle', 'select', opts(ROLES)], ['telephone', 'Téléphone', 'tel'], ['categories', 'Catégories enseignées'], ['autorisation_fin', 'Autorisation d’enseigner jusqu’au', 'date'], ['actif', 'Actif', 'checkbox']];
    const editerUser = (u) => formulaire(T('Utilisateurs'), chUser(u), u, (d) => api('utilisateurs', { id: u.id, ...d }));
    let h = '<div class="g">' + carte(T('Auto-école'), li(esc(r.ecole_nom), esc(r.ecole_adresse), bouton(T('Modifier'), () => formulaire(T('Auto-école'), champs, r, async (d) => { await api('reglages', { reglages: d }); info = await api('moi'); }), 's')))
      + carte(T('Catégories et tarifs'), ref.categories.map((c) => li(esc(nomCat(c)), `${c.h_code} + ${c.h_conduite} ${T('h')} · ${da(c.tarif)}`, (c.actif ? e('ok', T('Actif')) : '') + boutonsLigne('categories', 'Catégorie', c))).join('') + bouton(T('Ajouter'), () => editer('categories', 'Catégorie', { actif: 1 }), 's'));
    if (!info.demo) {
      const s = (await api('sauvegardes')).lignes;
      const sortes = { auto: 'automatique', manuelle: 'manuelle', avant_restauration: 'avant restauration' };
      const restaurer = (id) => formulaire(T('Restaurer'), [...(id ? [] : [['fichier', 'Restaurer depuis un fichier', 'file']]), ['confirme', 'Retapez le nom de l’auto-école pour confirmer']], {}, async (d) => {
        const f = new FormData(); f.set('confirme', d.confirme); if (id) f.set('id', id); else if (d.fichier) f.set('fichier', d.fichier); await api('restaurer', f); info = await api('moi'); }, `<p class="d">${esc(r.ecole_nom)}</p>`);
      const fichierLibre = () => { restaurer(''); $('#dlg input[type=file]').removeAttribute('accept'); };
      h += carte(T('Utilisateurs'), ref.utilisateurs.map((u) => li(esc(u.nom), `${ltr(u.identifiant)} · ${T(ROLES[u.role])}`, (u.actif ? e('ok', T('Actif')) : '') + bouton(T('Modifier'), () => editerUser(u), 's'))).join('') + bouton(T('Nouvel utilisateur'), () => editerUser({ role: 'moniteur', actif: 1 }), 's'))
        + carte(T('Sauvegardes'), `<div class="row">${bouton(T('Sauvegarder maintenant'), async () => { await api('sauvegarde_creer', {}); await rendre(); }, 'p')}${bouton(T('Restaurer depuis un fichier'), fichierLibre)}</div>`
          + liste(s.map((x) => li(dh(x.date.replace('T', ' ')), `${T(sortes[x.type])} · ${ltr(Math.ceil(x.taille / 1024) + ' Ko')}`, `<a class="b s" href="api.php?a=sauvegarde_fichier&id=${x.id}">${T('Télécharger')}</a>` + bouton(T('Restaurer'), () => restaurer(x.id), 's')))));
    }
    return h + '</div>';
  } },
  compte: { titre: 'Mon compte', roles: ['gerant', 'secretaire', 'moniteur'], cache: true, async rendu() {
    return carte('', `<p>${esc(moi.nom)} · ${ltr(moi.identifiant)} · ${T(ROLES[moi.role])}</p><div class="row">${info.demo ? '' : bouton(T('Changer mon mot de passe'), () => formulaire(T('Changer mon mot de passe'), [['ancien', 'Ancien mot de passe', 'password'], ['nouveau', 'Nouveau mot de passe', 'password']], {}, (d) => api('mot_de_passe', d)))}${bouton(T('Se déconnecter'), async () => { await api('deconnexion', {}); moi = null; ref = {}; location.hash = '#/'; await rendre(); }, 'p')}</div>`);
  } },
  aide: { titre: 'Aide', roles: ['gerant', 'secretaire', 'moniteur'], public: true, async rendu(id) {
    const kb = await (await fetch('naim-kb.json', { cache: 'no-cache' })).json();
    return kb.passages.filter((p) => p.langue === langue).map((p) => `<section class="c" id="aide-${esc(p.id)}" ${p.id === id ? 'data-cible' : ''}><h2>${esc(p.titre)}</h2><p>${esc(p.texte)}</p></section>`).join('');
  }, apres() { $('[data-cible]')?.scrollIntoView(); } },
  nouveautes: { titre: 'Nouveautés', roles: ['gerant', 'secretaire', 'moniteur'], public: true, cache: true, async rendu() {
    const n = await (await fetch('nouveautes.json', { cache: 'no-cache' })).json();
    return n.versions.map((v) => carte(`${ltr(v.version)} · ${dj(v.date)}`, `<ul>${v[langue].map((x) => `<li>${esc(x)}</li>`).join('')}</ul>`)).join('');
  } },
};

/* ---------- Dialogues métier ---------- */
function lignePaiement(p, qui = '') {
  return li(`${T('Reçu')} ${ltr(String(p.numero).padStart(4, '0'))}${qui ? ' · ' + qui : ''}`, `${dj(p.date_paiement)} · ${da(p.montant)} · ${T(MODES[p.mode])}${p.montant < 0 ? ' · ' + T('Remboursement') : ''}${p.annule_le ? ' · ' + esc(p.annule_motif) : ''}`,
    (p.annule_le ? e('no', T('Annulé')) : (gerant() ? bouton(T('Annuler le reçu'), () => formulaire(T('Annuler le reçu'), [['motif', 'Motif']], {}, (d) => api('annuler_paiement', { id: p.id, ...d })), 's') : '')) + bouton(T('Imprimer'), () => recu(p.id), 's'));
}
function encaisser(candidat) {
  formulaire(T('Encaisser'), [['candidat_id', 'Candidat', 'select', 'candidats'], ['montant', 'Montant (DA)', 'money'], ['mode', 'Mode', 'select', opts(MODES)], ['date_paiement', 'Date', 'date'], ['note', 'Remarque'], ...(gerant() ? [['remboursement', 'Remboursement', 'checkbox']] : [])],
    { candidat_id: candidat, date_paiement: iso(new Date()), remboursement: 0 }, (d) => api('paiement', d));
}
async function recu(id) {
  const { paiement: p, solde: s } = await api('recu&id=' + id);
  const r = info.reglages;
  $('#vue').innerHTML = `<section class="c etroit"><h2>${esc(r.ecole_nom)}</h2><p class="d">${esc(r.ecole_adresse)} ${ltr(r.ecole_telephone)}</p><h1>${T('Reçu')} ${ltr(String(p.numero).padStart(4, '0'))}</h1>${p.annule_le ? e('no', T('Annulé')) : ''}<table class="tab">${[[T('Date'), dj(p.date_paiement)], [T('Candidat'), `${esc(p.prenom)} ${esc(p.nom)} ${esc(p.nom_ar)}`], [T('Montant (DA)'), da(p.montant)], [T('Mode'), T(MODES[p.mode])], [T('Reste'), da(s.reste)]].map(([a, b]) => `<tr><td>${a}</td><td>${b}</td></tr>`).join('')}</table><p>${T('Signature')} :</p><br><br><div class="row no-print">${bouton(T('Imprimer'), () => window.print(), 'p')}${bouton(T('Fermer'), rendre)}</div></section>`;
}
async function creerLien(id) {
  const { jeton } = await api('lien', { id });
  const url = location.origin + location.pathname + '#/moi/' + jeton;
  const q = window.qrcode(0, 'M'); q.addData(url); q.make();
  $('#qr').innerHTML = `<img class="qr" alt="QR" src="${q.createDataURL(6, 0)}"><p class="d" style="overflow-wrap:anywhere">${ltr(url)}</p>${bouton(T('Copier le lien'), async () => { await navigator.clipboard.writeText(url); dire(T('Lien copié.')); }, 's')}`;
}
async function membres(g) {
  const d = await api('groupe&id=' + g.id);
  const champs = choix.candidats().map(([id, n]) => ['m' + id, n, 'checkbox']);
  const valeurs = Object.fromEntries(choix.candidats().map(([id]) => ['m' + id, d.membres.includes(id) ? 1 : 0]));
  // noms propres : pas de traduction
  formulaire(esc(g.nom), champs, valeurs, (v) => api('groupe&id=' + g.id, { membres: choix.candidats().filter(([id]) => v['m' + id]).map(([id]) => id) }));
}
async function presences(id) {
  const d = await api('presences&id=' + id);
  const o = [['', '—'], ...opts({ present: 'Présent', absent: 'Absent', excuse: 'Excusé' })];
  formulaire(T('Présences'), d.membres.map((m) => ['p' + m.id, `${esc(m.prenom)} ${esc(m.nom)}`, 'select', o]), Object.fromEntries(d.membres.map((m) => ['p' + m.id, m.etat || ''])),
    (v) => api('presences&id=' + id, { presences: Object.fromEntries(d.membres.filter((m) => v['p' + m.id]).map((m) => [m.id, v['p' + m.id]])) }));
}
function importer() {
  formulaire(T('Importer (CSV)'), [['csv', 'Importer', 'textarea']], {}, async (d) => { const r = await api('import', d); setTimeout(() => dire(`${r.nombre} ${T('candidats importés')}`), 50); }, `<p class="d">${T('Une ligne par candidat : nom;prenom;telephone;categorie;heures_code;heures_conduite;reste_DA')}</p>`);
}

/* ---------- Pages sans connexion ---------- */
function connexion() {
  return `<div class="etroit c"><img class="logo" src="icons/icon-512.png" alt="Masar مسار"><form id="cx"><label>${T('Identifiant')}<input name="identifiant" autocomplete="username" required></label><label>${T('Mot de passe')}<input name="mot_de_passe" type="password" autocomplete="current-password" required></label><button class="b p" style="width:100%">${T('Se connecter')}</button></form><p class="d" style="text-align:center;margin-top:12px"><a href="https://jawladev.com/#masar/essai">${T('Pas encore client ? Essayer gratuitement')}</a></p></div>`;
}
function invitation(jeton) {
  setTimeout(() => { $('#inv').onsubmit = async (ev) => { ev.preventDefault(); try { await api('invitation', { jeton, mot_de_passe: ev.target.mot_de_passe.value }); dire(T('Compte prêt. Connectez-vous.')); location.hash = '#/'; } catch (x) { erreur(x); } }; });
  return `<form id="inv" class="etroit c"><label>${T('Choisissez votre mot de passe (8 caractères au moins)')}<input name="mot_de_passe" type="password" autocomplete="new-password" minlength="8" required></label><button class="b p">${T('Valider')}</button></form>`;
}
async function parcours(jeton) {
  const d = await api('candidat_public', { jeton });
  const c = d.categorie || {};
  const barre = (n, v, max) => `${T(n)} — ${ltr(max ? `${v}/${max}` : v)} ${T('h')}<progress value="${v}" max="${max || Math.max(v, 1)}"></progress>`;
  return `<div class="etroit"><h1>${T('Mon parcours')} · ${esc(d.prenom)}</h1><p class="d">${esc(d.ecole.nom)} ${d.ecole.telephone ? '· ' + ltr(d.ecole.telephone) : ''} ${esc(d.ecole.adresse)}</p>`
    + carte(T('Progression'), barre('Code', d.heures.code, c.h_code) + barre('Conduite', d.heures.conduite, c.h_conduite))
    + carte(T('Prochains rendez-vous'), liste([...d.lecons.map((l) => li(dh(l.debut), T('Conduite'))), ...d.seances.map((s) => li(dh(s.debut), `${T('Code')} ${esc(s.theme)}`))]))
    + carte(T('Mes épreuves'), liste(d.examens.map((x) => li(lienExamen(x), esc(x.lieu), etatExamen(x.resultat)))))
    + carte(T('Mon solde'), li(T('Reste'), d.prochaine_echeance ? `${T('Prochaine échéance')} : ${dj(d.prochaine_echeance)}` : '', da(d.solde.reste)) + (d.solde.retard ? li(T('Retard'), '', e('no', da(d.solde.retard))) : ''))
    + (d.pieces.length ? carte(T('Pièces à fournir'), d.pieces.map((p) => li(esc(p.type))).join('')) : '') + '</div>';
}

/* ---------- Routage et rendu ---------- */
let tour = 0;
async function rendre() {
  const mien = ++tour;
  const [, nom = '', arg] = location.hash.split('/');
  const vue = $('#vue');
  if ($('#dlg').open) $('#dlg').close();
  actions = [];
  let html = '', ecran = null, menu = '', compte = '', bandeau = '', titre = '';
  try {
    if (nom === 'moi' && arg) html = await parcours(arg);
    else if (nom === 'invitation' && arg) html = invitation(arg);
    else {
      if (!moi) { try { info = await api('moi'); moi = info.moi; } catch (x) { if (x.message !== 'non_connecte') throw x; } }
      if (!moi) { const p = ECRANS[nom]; if (p?.public) { ecran = p; titre = T(p.titre); html = await p.rendu(arg); } else html = connexion(); }
      else {
        const dispo = Object.entries(ECRANS).filter(([, x]) => x.roles.includes(moi.role));
        let cle = ECRANS[nom]?.roles.includes(moi.role) ? nom : (moi.role === 'moniteur' ? 'planning' : 'tableau');
        ecran = ECRANS[cle];
        menu = dispo.filter(([, x]) => !x.cache).map(([k, x]) => `<a href="#/${k}" ${k === cle || (cle === 'candidat' && k === 'candidats') ? 'aria-current="page"' : ''}>${T(x.titre)}</a>`).join('');
        compte = `<a class="b" href="#/compte">${esc(moi.nom)}</a>`;
        bandeau = info.demo ? T('Démonstration : données fictives, remises à zéro chaque jour.') : info.etat === 'grace' ? T('Licence expirée : lecture seule pendant le délai de grâce.') : info.etat === 'essai' ? `${T('Essai gratuit jusqu’au')} ${dj(info.fin)}` : '';
        const r = await ecran.rendu(arg);
        titre = r.titre || T(ecran.titre); html = r.html ?? r;
      }
    }
  } catch (x) { html = `<div class="c">${T(ERREURS[x.message] || 'Une erreur est survenue.')}</div>`; if (!x.d) console.error(x); if (/^licence_/.test(x.message)) { await api('deconnexion', {}).catch(() => {}); moi = null; } }
  if (mien !== tour) return;
  $('#nav').innerHTML = menu; $('#nav').hidden = !menu;
  $('#compte').innerHTML = compte;
  $('#bandeau').innerHTML = bandeau; $('#bandeau').hidden = !bandeau;
  $('#marque').textContent = T('Masar');
  vue.innerHTML = (titre ? `<h1>${titre}</h1>` : '') + html;
  ecran?.apres?.();
  const cx = $('#cx');
  if (cx) cx.onsubmit = async (ev) => { ev.preventDefault(); try { await api('connexion', { identifiant: cx.identifiant.value, mot_de_passe: cx.mot_de_passe.value }); location.hash = '#/'; await rendre(); } catch (x) { erreur(x); } };
}

/* ---------- Briques communes ---------- */
function changerLangue(code) {
  langue = code in IDX ? code : 'fr';
  document.documentElement.lang = langue;
  window.BoutonInstaller.maj({ langue });
  window.ThemeDynamique?.maj({ langue });
  $('#toast').hidden = true;
  window.BasDePage.maj({ copyright: T('© 2026 JawlaDev — Tous droits réservés') });
  rendre();
}
fetch('version.json', { cache: 'no-cache' }).then((r) => r.json()).then(({ version }) => {
  window.BasDePage.monter({ nom: 'Masar', version, versionLien: '#/nouveautes', comparer: { urlSite: 'version.json' }, copyright: '© 2026 JawlaDev — Tous droits réservés',
    copyrightLien: { texte: 'JawlaDev', href: 'https://jawladev.com/' }, liens: [{ label: 'Aide', href: '#/aide' }], cle: 'masar', actualiser: () => rendre(), t: (x) => (window.TR[x] ? T(x) : x),
    surLangue: (c) => { if (c !== langue) changerLangue(c); } });
  let l = 'fr'; try { l = localStorage.getItem('masar-lang') || 'fr'; } catch (x) {}
  window.BoutonInstaller.monter({ cible: '#installer', icone: 'icons/icon-192.png', serviceWorker: 'sw.js', langue: l });
  window.ThemeDynamique.monter({ langue: l, mode: 'travail', entete: '#entete' });
  window.Naim.monter({ app: 'masar', nomApp: 'Masar' });
  changerLangue(l);
  addEventListener('hashchange', () => { rendre(); $('#vue').focus({ preventScroll: true }); scrollTo(0, 0); });
});
})();
