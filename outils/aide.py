#!/usr/bin/env python3
"""Source de l'aide : génère web/naim-kb.json (même version que web/version.json). python3 outils/aide.py"""
import json, pathlib
WEB = pathlib.Path(__file__).resolve().parent.parent / 'web'
# (id, audience, {langue: (titre, texte)})
A = [
 ('connexion', 'utilisateur', {
  'fr': ('Comment me connecter ?', "Saisissez votre identifiant et votre mot de passe sur la page d'accueil. Le gérant crée les comptes de son équipe dans les réglages et peut en changer le mot de passe."),
  'en': ('How do I sign in?', 'Type your username and password on the home page. The manager creates the team accounts in Settings and can change their passwords.'),
  'ar': ('كيف أسجل الدخول؟', 'أدخل اسم المستخدم وكلمة السر في الصفحة الأولى. ينشئ المسير حسابات فريقه من الإعدادات ويمكنه تغيير كلمات السر.')}),
 ('candidat-ajouter', 'utilisateur', {
  'fr': ('Comment inscrire un candidat ?', "Ouvrez Candidats puis Nouveau candidat. Saisissez le nom, le prénom et la catégorie de permis puis enregistrez. La liste des pièces du dossier est créée automatiquement."),
  'en': ('How do I enrol a candidate?', 'Open Candidates then New candidate. Enter the last name, first name and licence category, then save. The list of required documents is created automatically.'),
  'ar': ('كيف أسجل مترشحا؟', 'افتح المترشحين ثم مترشح جديد. أدخل اللقب والاسم وصنف الرخصة ثم احفظ. تنشأ قائمة وثائق الملف تلقائيا.')}),
 ('candidats-importer', 'utilisateur', {
  'fr': ('Comment reprendre les candidats déjà en formation ?', "Dans Candidats, choisissez Importer (CSV). Une ligne par candidat : nom, prénom, téléphone, lettre de catégorie, heures de code faites, heures de conduite faites et reste à payer, séparés par des points-virgules."),
  'en': ('How do I bring in candidates already in training?', 'In Candidates, choose Import (CSV). One line per candidate: last name, first name, phone, category letter, theory hours done, driving hours done and remaining balance, separated by semicolons.'),
  'ar': ('كيف أضيف المترشحين الذين بدؤوا التكوين؟', 'في المترشحين اختر استيراد (CSV). سطر لكل مترشح: اللقب والاسم والهاتف وحرف الصنف وساعات القانون وساعات السياقة والمبلغ المتبقي، مفصولة بفاصلة منقوطة.')}),
 ('planning', 'utilisateur', {
  'fr': ('Comment planifier une leçon de conduite ?', "Ouvrez Planning puis Nouvelle leçon : choisissez le candidat, le moniteur, le véhicule et l'horaire. L'enregistrement est refusé si l'un des trois est déjà occupé ou si le véhicule n'est pas en règle."),
  'en': ('How do I book a driving lesson?', 'Open Schedule then New lesson: choose the candidate, instructor, vehicle and time. Saving is refused if one of the three is already booked or the vehicle documents have expired.'),
  'ar': ('كيف أبرمج درس سياقة؟', 'افتح البرنامج ثم درس جديد: اختر المترشح والمدرب والمركبة والتوقيت. يرفض الحفظ إذا كان أحدهم مشغولا أو كانت وثائق المركبة منتهية.')}),
 ('moniteur', 'utilisateur', {
  'fr': ('Que voit un moniteur ?', "Le moniteur voit son planning et ses candidats. Après une leçon, il choisit Modifier pour indiquer si elle est faite ou si le candidat était absent, et ajoute une observation. Il ne voit pas les paiements."),
  'en': ('What does an instructor see?', 'Instructors see their schedule and their candidates. After a lesson they choose Edit to mark it done or the candidate absent, and add a note. They do not see payments.'),
  'ar': ('ماذا يرى المدرب؟', 'يرى المدرب برنامجه ومترشحيه. بعد الدرس يختار تعديل ليحدد هل أنجز أو غاب المترشح ويضيف ملاحظة. لا يرى المدفوعات.')}),
 ('code', 'utilisateur', {
  'fr': ('Comment suivre les cours de code ?', "Dans Code, créez un groupe, ajoutez ses membres, puis créez les séances. Le bouton Présences permet de noter qui était présent : les heures de code du candidat sont calculées à partir des présences."),
  'en': ('How do I track theory classes?', 'In Theory, create a group, add its members, then create the classes. Attendance records who was present: the candidate theory hours are calculated from attendance.'),
  'ar': ('كيف أتابع دروس قانون المرور؟', 'في قانون المرور أنشئ فوجا وأضف أعضاءه ثم أنشئ الحصص. زر الحضور يسجل الحاضرين وتحسب ساعات المترشح من الحضور.')}),
 ('examens', 'utilisateur', {
  'fr': ('Comment suivre les examens ?', "Dans Examens ou sur la fiche du candidat, ajoutez l'épreuve (code, créneau ou conduite), la date et le lieu. Après l'épreuve, saisissez le résultat. Une nouvelle présentation compte comme une nouvelle tentative."),
  'en': ('How do I track exams?', 'In Exams or on the candidate file, add the test (theory, manoeuvres or road), date and place. After the test, enter the result. Sitting again counts as a new attempt.'),
  'ar': ('كيف أتابع الامتحانات؟', 'في الامتحانات أو في ملف المترشح أضف الاختبار (القانون أو المناورات أو السياقة) والتاريخ والمكان. بعد الامتحان أدخل النتيجة. كل إعادة تعد محاولة جديدة.')}),
 ('paiements', 'utilisateur', {
  'fr': ('Comment encaisser un paiement par tranches ?', "Sur la fiche du candidat, créez l'échéancier puis utilisez Encaisser à chaque versement. Un reçu numéroté est créé et peut être imprimé. Les tranches non réglées à la date prévue apparaissent en retard."),
  'en': ('How do I record instalment payments?', 'On the candidate file, create the instalment schedule, then use Record payment each time. A numbered receipt is created and can be printed. Unpaid instalments past their date show as overdue.'),
  'ar': ('كيف أسجل الدفع بالأقساط؟', 'في ملف المترشح أنشئ جدول الأقساط ثم استعمل تسجيل دفعة عند كل دفع. ينشأ وصل مرقم يمكن طباعته. تظهر الأقساط غير المدفوعة في موعدها كمتأخرة.')}),
 ('recu-annuler', 'responsable', {
  'fr': ('Comment corriger un reçu erroné ?', "Un reçu n'est jamais supprimé. Le gérant choisit Annuler le reçu et indique le motif : le reçu reste visible avec la mention Annulé et son montant ne compte plus. Saisissez ensuite le bon paiement."),
  'en': ('How do I correct a wrong receipt?', 'A receipt is never deleted. The manager chooses Void receipt and gives a reason: the receipt stays visible marked Voided and no longer counts. Then record the correct payment.'),
  'ar': ('كيف أصحح وصلا خاطئا؟', 'لا يحذف الوصل أبدا. يختار المسير إلغاء الوصل ويذكر السبب: يبقى الوصل ظاهرا مع عبارة ملغى ولا يحتسب مبلغه. ثم سجل الدفعة الصحيحة.')}),
 ('rappels', 'utilisateur', {
  'fr': ('Comment envoyer un rappel ?', "La page Rappels liste les leçons proches, les examens, les retards de paiement et les pièces manquantes. Les boutons WhatsApp, SMS et E-mail ouvrent un message prérédigé que vous envoyez vous-même."),
  'en': ('How do I send a reminder?', 'The Reminders page lists upcoming lessons, exams, overdue payments and missing documents. The WhatsApp, SMS and Email buttons open a prepared message that you send yourself.'),
  'ar': ('كيف أرسل تذكيرا؟', 'تعرض صفحة التذكيرات الدروس القريبة والامتحانات والمتأخرات والوثائق الناقصة. أزرار واتساب وSMS والبريد تفتح رسالة جاهزة ترسلها بنفسك.')}),
 ('lien-candidat', 'utilisateur', {
  'fr': ('Comment le candidat suit-il son parcours ?', "Sur sa fiche, choisissez Créer le lien / QR et donnez-le au candidat. Il voit sans mot de passe ses rendez-vous, ses examens, son solde et les pièces à fournir. Vous pouvez révoquer le lien à tout moment."),
  'en': ('How does a candidate follow their progress?', 'On the candidate file choose Create link / QR and give it to the candidate. Without a password they see appointments, exams, balance and missing documents. You can revoke the link at any time.'),
  'ar': ('كيف يتابع المترشح مساره؟', 'في ملفه اختر إنشاء الرابط / QR وسلمه للمترشح. يرى بدون كلمة سر مواعيده وامتحاناته ورصيده والوثائق المطلوبة. يمكنك إلغاء الرابط في أي وقت.')}),
 ('reglages', 'responsable', {
  'fr': ('Que régler au démarrage ?', "Dans Réglages, complétez le nom et l'adresse de l'auto-école, vérifiez les catégories, les heures et vos tarifs, la liste des pièces du dossier, puis créez les comptes de l'équipe. Ajoutez les véhicules dans Moyens."),
  'en': ('What should I set up first?', 'In Settings, fill in the school name and address, check categories, hours and your fees and the list of required documents, then create the team accounts. Add vehicles under Resources.'),
  'ar': ('ماذا أضبط في البداية؟', 'في الإعدادات أكمل اسم المدرسة وعنوانها وراجع الأصناف والساعات وأسعارك وقائمة وثائق الملف ثم أنشئ حسابات الفريق. أضف المركبات في الوسائل.')}),
 ('sauvegardes', 'responsable', {
  'fr': ('Comment sauvegarder et restaurer mes données ?', "Dans Réglages, le gérant peut sauvegarder, télécharger et restaurer les données de son auto-école. Avant une restauration, une copie de l'état actuel est faite et il faut retaper le nom de l'auto-école."),
  'en': ('How do I back up and restore my data?', 'In Settings, the manager can back up, download and restore the school data. Before a restore, a copy of the current data is made and the school name must be retyped.'),
  'ar': ('كيف أحفظ بياناتي وأسترجعها؟', 'في الإعدادات يمكن للمسير نسخ بيانات مدرسته وتحميلها واسترجاعها. قبل الاسترجاع تؤخذ نسخة من الحالة الحالية ويجب إعادة كتابة اسم المدرسة.')}),
]
version = json.loads((WEB / 'version.json').read_text())['version']
passages = [{'id': i, 'langue': l, 'titre': t[l][0], 'texte': t[l][1], 'url': f'#/aide/{i}', 'audience': a} for i, a, t in A for l in ('fr', 'en', 'ar')]
(WEB / 'naim-kb.json').write_text(json.dumps({'schema': 1, 'appli': 'masar', 'version': version, 'passages': passages}, ensure_ascii=False, indent=1) + '\n', encoding='utf-8')
print(len(passages), 'passages')
