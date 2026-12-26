// Kit commercial FR / EN / AR (sans prix ni numéro). node outils/kit.js
const fs = require('fs'), path = require('path'), vm = require('vm');
const R = path.join(__dirname, '..'), ADRESSE = 'https://masar.jawladev.com/';
const ctx = {}; vm.createContext(ctx); vm.runInContext(fs.readFileSync(R + '/web/briques/qrcode.js', 'utf8'), ctx);
const q = ctx.qrcode(0, 'M'); q.addData(ADRESSE); q.make(); const QR = q.createDataURL(6, 0);
const LOGO = 'data:image/png;base64,' + fs.readFileSync(R + '/web/icons/icon-512.png').toString('base64');
const kb = JSON.parse(fs.readFileSync(R + '/web/naim-kb.json', 'utf8'));
const T = {
  fr: { titre: 'Masar, la gestion de votre auto-école', accroche: 'Candidats, planning, examens et paiements au même endroit.', manuel: 'Manuel d’utilisation', essai: 'Essayez gratuitement', essaiTxt: 'Demandez votre évaluation gratuite sur jawladev.com.', objet: 'Masar : la gestion de votre auto-école', salut: 'Bonjour,', fin: 'Cordialement,',
    points: [['Candidats et dossiers', 'Fiche complète, pièces manquantes signalées.'], ['Planning sans conflit', 'Un moniteur, un véhicule et un candidat ne sont jamais réservés deux fois.'], ['Code et examens', 'Groupes, présences, résultats et tentatives.'], ['Paiements par tranches', 'Échéancier, reçus numérotés et retards visibles.'], ['Rappels', 'Messages WhatsApp, SMS ou e-mail prérédigés.'], ['Lien candidat', 'Chaque candidat suit son parcours par QR code.'], ['Trois langues', 'Français, anglais et arabe, sur ordinateur et téléphone.']] },
  en: { titre: 'Masar, management for your driving school', accroche: 'Candidates, schedule, exams and payments in one place.', manuel: 'User manual', essai: 'Try it for free', essaiTxt: 'Request your free trial on jawladev.com.', objet: 'Masar: management for your driving school', salut: 'Hello,', fin: 'Kind regards,',
    points: [['Candidates and documents', 'Complete file, missing documents flagged.'], ['Conflict-free schedule', 'An instructor, vehicle or candidate is never double-booked.'], ['Theory and exams', 'Groups, attendance, results and attempts.'], ['Instalment payments', 'Schedule, numbered receipts and visible arrears.'], ['Reminders', 'Ready-made WhatsApp, SMS or email messages.'], ['Candidate link', 'Each candidate follows their progress with a QR code.'], ['Three languages', 'French, English and Arabic, on computer and phone.']] },
  ar: { titre: 'مسار، لتسيير مدرسة السياقة', accroche: 'المترشحون والبرنامج والامتحانات والمدفوعات في مكان واحد.', manuel: 'دليل الاستعمال', essai: 'جرّب مجانا', essaiTxt: 'اطلب تجربتك المجانية على jawladev.com.', objet: 'مسار: لتسيير مدرسة السياقة', salut: 'السلام عليكم،', fin: 'مع خالص التحيات،',
    points: [['المترشحون والملفات', 'ملف كامل مع التنبيه بالوثائق الناقصة.'], ['برنامج بلا تعارض', 'لا يحجز المدرب أو المركبة أو المترشح مرتين.'], ['قانون المرور والامتحانات', 'الأفواج والحضور والنتائج والمحاولات.'], ['الدفع بالأقساط', 'جدول الأقساط ووصولات مرقمة ومتابعة المتأخرات.'], ['التذكيرات', 'رسائل جاهزة عبر واتساب أو SMS أو البريد.'], ['رابط المترشح', 'يتابع كل مترشح مساره برمز QR.'], ['ثلاث لغات', 'الفرنسية والإنجليزية والعربية، على الحاسوب والهاتف.']] },
};
const page = (l, titre, corps, css = '') => `<!doctype html><html lang="${l}" dir="${l === 'ar' ? 'rtl' : 'ltr'}"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>${titre}</title><style>body{font:14px/1.5 system-ui,Tahoma,sans-serif;color:#112a43;max-width:800px;margin:0 auto;padding:24px}h1,h2{color:#0673b5;line-height:1.25}img{max-width:100%}.t{text-align:center}section{break-inside:avoid}@media print{body{padding:0}}${css}</style>${corps}</html>`;
const logo = `<img src="${LOGO}" width="140" alt="Masar">`;
const contact = (d) => `<p class="t"><img src="${QR}" width="140" alt="QR"><br><a href="${ADRESSE}" dir="ltr">${ADRESSE}</a><br>masar@jawladev.com</p><p class="t"><b>${d.essai}</b><br>${d.essaiTxt}</p>`;
for (const [l, d] of Object.entries(T)) {
  const points = d.points.map(([a, b]) => `<section><h2>${a}</h2><p>${b}</p></section>`).join('');
  const ecrire = (n, c) => fs.writeFileSync(`${R}/kit/${n}-${l}.html`, c);
  ecrire('manuel', page(l, d.manuel, `<div class="t">${logo}<h1>${d.manuel}</h1></div>` + kb.passages.filter((p) => p.langue === l).map((p) => `<section><h2>${p.titre}</h2><p>${p.texte}</p></section>`).join('') + contact(d)));
  ecrire('presentation', page(l, d.titre, `<div class="d t">${logo}<h1>${d.titre}</h1><p>${d.accroche}</p></div>` + d.points.map(([a, b]) => `<div class="d t"><h1>${a}</h1><p>${b}</p></div>`).join('') + `<div class="d">${contact(d)}</div>`, '.d{min-height:90vh;display:flex;flex-direction:column;justify-content:center;align-items:center;break-after:page;font-size:20px}'));
  ecrire('flyer', page(l, d.titre, `<div class="t">${logo}<h1>${d.titre}</h1><p>${d.accroche}</p></div><ul>${d.points.map(([a]) => `<li>${a}</li>`).join('')}</ul>${contact(d)}`, '@page{size:A5;margin:10mm}'));
  ecrire('depliant', page(l, d.titre, `<div class="v"><div>${logo}<h1>${d.titre}</h1><p>${d.accroche}</p></div><div>${points}</div><div>${contact(d)}</div></div>`, '@page{size:A4 landscape;margin:10mm}body{max-width:1100px}.v{display:grid;grid-template-columns:repeat(auto-fit,minmax(260px,1fr));gap:24px}h2{font-size:14px;margin:6px 0 0}p{margin:2px 0}'));
  fs.writeFileSync(`${R}/kit/email-${l}.txt`, `${d.objet}\n\n${d.salut}\n\n${d.accroche}\n\n${d.points.map(([a, b]) => `• ${a} : ${b}`).join('\n')}\n\n${d.essaiTxt}\n${ADRESSE}\n\n${d.fin}\nJawlaDev — masar@jawladev.com\n`);
}
console.log('kit écrit');
