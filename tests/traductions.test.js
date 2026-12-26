// Aucun texte d'interface sans traduction anglaise et arabe.
const test = require('node:test'), assert = require('node:assert'), fs = require('node:fs'), path = require('node:path');
const WEB = path.join(__dirname, '../web');
global.window = {}; require(path.join(WEB, 'traductions.js'));
const src = fs.readFileSync(path.join(WEB, 'app.js'), 'utf8');

test('chaque texte utilisé est traduit', () => {
  const cles = new Set();
  const ajoute = (re, groupe = 1) => { for (const m of src.matchAll(re)) cles.add(m[groupe]); };
  ajoute(/\bT\('((?:[^'\\]|\\.)*)'\)/g); ajoute(/\bT\("([^"]*)"\)/g);
  ajoute(/\[\s*'[a-z_0-9]+', (?:u\.id \? )?'([^']+)'/g);              // champs de formulaire
  ajoute(/u\.id \? '[^']+' : '([^']+)'/g); ajoute(/titre: '([^']+)'/g);
  for (const m of src.matchAll(/const (STATUTS|TYPES|RESULTATS|LECONS|MODES|ROLES|ERREURS|noms|sortes)\b = \{([^}]*)\}/g)) for (const v of m[2].matchAll(/: '([^']*)'/g)) cles.add(v[1]);
  const manquantes = [...cles].filter((k) => !/^[a-z_]+$/.test(k) && !window.TR[k]);
  assert.deepStrictEqual(manquantes, []);
  for (const [k, v] of Object.entries(window.TR)) assert.ok(v[0] && v[1], k);
});

test('aide et nouveautés dans les trois langues, même version', () => {
  const lire = (f) => JSON.parse(fs.readFileSync(path.join(WEB, f), 'utf8'));
  const v = lire('version.json').version, kb = lire('naim-kb.json'), n = lire('nouveautes.json').versions[0];
  assert.strictEqual(kb.version, v); assert.strictEqual(n.version, v);
  for (const l of ['fr', 'en', 'ar']) { assert.ok(n[l].length); assert.strictEqual(kb.passages.filter((p) => p.langue === l).length, kb.passages.length / 3); }
  for (const p of kb.passages) assert.ok(p.texte.length >= 40 && p.texte.length <= 1200 && p.titre.length <= 120, p.id);
});
