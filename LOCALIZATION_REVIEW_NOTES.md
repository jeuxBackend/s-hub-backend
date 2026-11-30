# Translation Review Notes

The translations in `lang/*.json` were drafted, not professionally translated. Below are the entries the translators were least sure about, per language, for a native speaker to check first. The English sentence is the key; edit the matching value in `lang/<code>.json`.

Terminology note: the French draft uses "directeur" for "principal" (school head). Portuguese is neutral with European/African spelling. Spanish is neutral international Spanish.

## French (`fr`)

Principal created and assigned successfully | "principal" rendered as "directeur" (school head); confirm preferred term
Only principals can sign up directly. | same "directeur" term
Rota applied successfully. | "rota" rendered as "rotation"; may need "roulement"
Rota preview generated successfully. | same
You can manage files only for classes assigned to you through the rota system. | rota -> "système de rotation"
Proxy session has expired. Only 15 minutes or less remaining. | "remplacement" for proxy; wording odd in source
Teacher not a school admin | terse source, translated literally
Noticeboard sent successfully | "Tableau d'affichage"
Sub-sub-admin created successfully | "Sous-sous-administrateur" is awkward but literal
Authorized pickup created successfully | "Personne autorisée à récupérer l'enfant"
Potential abduction alert raised successfully. | "Alerte de risque d'enlèvement"
Actual teacher could not be resolved from the proxy timetable assignment. | wording of "actual teacher" -> "enseignant réel"
Academic transcript uploaded successfully. | "Relevé de notes"
Class in-charge assigned successfully. | "Responsable de classe"
Only school admins have a position. | "poste" ambiguous
Invoice :number for :currency :amount is ready. | word order ":amount :currency" in French
:student in :class has low attendance of :attendance% ... | French ":absence%" spacing/typography
You have assigned :lecture in :class and marks student attendance also. | source grammar odd; interpreted as passive "vous avez été affecté"
Proxy Teacher Needs Attention | "remplaçant" for proxy
Abduction | "Enlèvement" as alert type label
:type alert ":title" has been resolved by :resolver. | :type is a lowercase/English value at runtime; "alerte :type" order
Your child :student is eligible for promotion ... | "poursuivre son parcours" wording
Teacher Birthday Tomorrow | fine but terse

## Portuguese (`pt`)

Authorized pickup created successfully - "Recolha autorizada" for pickup person/permission; wording uncertain
Rota applied successfully. - "Escala" chosen for rota; may differ from product term
Noticeboard sent successfully - "Aviso" chosen
Class in-charge assigned successfully. - "Diretor de turma"
Alert response saved successfully. - "guardada" (pt-PT) vs "salva"
Student fee assigned successfully - "Propina" for fee (pt-PT)
Proxy attendance marked successfully. Location verified. - "assiduidade por substituição"
Final result cannot be submitted until at least one completed term has an exam_marks record with score greater than zero for this class. - long; "período" for term
Potential abduction alert raised successfully. - "rapto" is strong; alternative "sequestro"
Principal created and assigned successfully - "Diretor" for principal
Guardian created successfully - "Encarregado de educação" for guardian, "pai/mãe" for parent
Assignment created successfully - "Trabalho" (homework) vs "atribuição"; ambiguous in source
Sub-sub-admin created successfully - "Sub-subadministrador"
Classroom created successfully - "Turma" used for classroom and class
Only admin, sub-admin and manager accounts can use this endpoint. - "endpoint" kept untranslated
[notif] :student was marked absent in :class on :date. - gender "marcado(a)" kept neutral
[notif] The promotion for :student has been approved by the parent. - "pai/mãe"
[notif] :school has been approved. - added "A escola" before placeholder; placeholder is a name
[notif] Abduction / abduction - "Rapto" strong term; used standalone and inline as :type
[notif] :type alert ":title" ... - :type inserted after "de"; grammar depends on runtime value
[notif] You have assigned :lecture in :class and marks student attendance also. - reworded for clarity
[notif] Your child :student is eligible for promotion ... - "educando" for child
[notif] Proxy Class Assignment - "aula de substituição"

## Spanish (`es`)

Submanager / Sub-sub-admin: terms kept as loose calques (submanager, sub-subadministrador)
Rota applied / Rota preview / rota system: rendered as "turnos"/"sistema de turnos"; "rota" is UK-specific
Class in-charge assigned successfully.: "Tutor de clase" (homeroom-style teacher)
Actual teacher / proxy teacher: "docente real" / "docente suplente"
Chat/other "Noticeboard sent successfully": "Tablón de anuncios"
Teacher not a school admin: literal rendering
Subject not found or does not have proxy settings enabled.: "configuración de suplencia"
Stripe onboarding URL generated successfully.: "incorporación" for onboarding
Admin managers list: "gerentes administrativos"
Authorized pickup: "persona autorizada para recoger"
Principal -> "director"; "Guardian" -> "tutor"; parent -> "padre/tutor"
Tuition paid and owed retrieved successfully: "Matrícula pagada y adeudada"
Final result ... completed term ... exam_marks: "término" used for term
Sign out of class: rendered "cerrar la sesión de la clase"/"salida"
Contact information updated. OTP verification may be required.
--- notif batch ---
:student was marked absent in :class...: gender-neutral "marcado/a"
Welcome: "Bienvenido/a"
Your child :student is eligible for promotion...: tone/wording
You have assigned :lecture in :class and marks student attendance also.: source grammar odd, interpreted loosely
Proxy Class Assignment / Proxy Class Reassigned: "suplente/suplencia"
:type alert ":title": placeholder :type must be grammatical after "de" (e.g. secuestro/emergencia)
Abduction / abduction: "Secuestro"/"secuestro"
Teacher Absent: literal

## Swahili (`sw`)

Academic performance filters retrieved successfully - 'kitaaluma' vs 'taaluma' consistency
Class in-charge assigned successfully. - 'Mwalimu mkuu wa darasa' wording
Rota applied successfully. - 'rota' kept as English term
Rota preview generated successfully. - 'rota' term
Sub-sub-admin created successfully - 'msimamizi msaidizi wa ngazi ya pili' invented
Sub-manager created successfully - 'meneja msaidizi'
Noticeboard sent successfully - 'ubao wa matangazo'
Potential abduction alert raised successfully. - 'utekaji nyara'
Authorized pickup created successfully - 'mtu aliyeidhinishwa kumchukua mwanafunzi'
Proxy session has expired. Only 15 minutes or less remaining. - meaning unclear in source
Alert resolved successfully. - 'tahadhari' for alert
Stripe onboarding URL generated successfully. - onboarding wording
Payment intent created successfully. - 'nia ya malipo' (Stripe term)
Tuition overview retrieved successfully - 'karo' vs 'ada'
Server Error - generic
Pagination failed - 'kugawanya kurasa'
Timetable entry lock state updated successfully. - 'kufunga' wording
Teacher availabilities synced successfully. - 'kusawazishwa'
Admin managers list - 'mameneja wa msimamizi'
Only school admins have a position. - 'nafasi ya cheo'
Proxy Teacher Needs Attention - 'Uangalizi' wording
You have assigned :lecture in :class and marks student attendance also. - awkward source
Abduction (type word) - 'utekaji nyara' used inside ':type alert' sentences; grammar agreement
Tuition Fee Payment Reminder - 'karo'
Your child :student is eligible for promotion ... - phrasing
Language updated successfully - not a notification, plain

## Greek (`el`)

Admin managers list - "manager" role kept as Greek "διαχειριστής (manager)"; distinct from admin/school admin
Already assigned to another sub-manager:  - sub-manager rendered "υποδιευθυντής (sub-manager)"; role unclear
Sub-sub-admin created successfully - "υπο-υποδιαχειριστής" is awkward but literal
Rota applied successfully. - "rota" rendered "πρόγραμμα εναλλαγής (rota)"; domain meaning uncertain
You can manage files only for classes assigned to you through the rota system. - same rota term
Authorized pickup created successfully - "εξουσιοδοτημένος παραλήπτης" for authorized pickup person
Academic transcript uploaded successfully. - "μεταγραφικό" vs "αναλυτική βαθμολογία"
Lecture not found - "lecture" rendered as "μάθημα" (lesson period) which may clash with "subject"
Student fee assigned successfully - "fee" rendered "δίδακτρα" (tuition); may be broader
Fee reminder schedule retrieved successfully. - "τελών" for fees
Noticeboard sent successfully - "ανακοίνωση στον πίνακα ανακοινώσεων"
Proxy session has expired. Only 15 minutes or less remaining. - "συνεδρία αναπλήρωσης"
Payment intent created successfully. - "πρόθεση πληρωμής" (Stripe term)
Class in-charge assigned successfully. - "υπεύθυνος τάξης"
Unauthenticated. - "Μη πιστοποιημένος χρήστης."
[notif] :student in :class has low attendance ... - gender-neutral "Ο/Η" used before placeholders
[notif] You have assigned :lecture in :class and marks student attendance also. - source grammar odd; interpreted as assignment notice
[notif] abduction / emergency / an authorized pickup contact - fragments embedded in sentences; Greek case (genitive/accusative) may not fit every sentence
[notif] :type alert ":title" has been resolved by :resolver. - :type is inserted as a word, case/gender agreement uncertain
[notif] A potential :type alert requires confirmation ... - same :type agreement issue
[notif] Your child :student is eligible for promotion ... - "institute" rendered as "ίδρυμα"
[notif] Proxy Class Assignment - "αναπληρωματικό μάθημα"
[notif] Happy Birthday, :name! - formal plural "Σας ευχόμαστε"

## Arabic (`ar`)

Sub-sub-admin (all variants): rendered as مسؤول المستوى الثالث; term may differ in product
Rota ...: rendered as جدول المناوبة / نظام المناوبة
Noticeboard sent successfully: لوحة الإعلانات
Potential abduction alert raised successfully.: tone/wording of محاولة اختطاف محتملة
Teacher not a school admin: literal rendering
Free teachers: المعلمون المتفرغون
Proxy teacher/session: المعلم البديل / جلسة البديل
This manager still has institutions assigned to them.: used الجهة المديرة then المدير; check
Payment intent created successfully.: نية الدفع (Stripe term)
Allow alert status updated: wording
Class vs classroom: الصف (class name/in-charge) vs الفصل (classroom); check consistency
Term: الفصل الدراسي conflicts with الفصل for classroom
Guardian: الوصي vs parent: ولي الأمر
Pagination failed: فشل ترقيم الصفحات
Already assigned to another sub-manager: / You cannot grant: trailing space kept

-- batch 2 --
Abduction / abduction: اختطاف (lowercase variant identical)
Proxy Class Assignment: تكليف بحصة بديلة
Authorized pickup (contact): جهة استلام مفوضة
:school was submitted for approval.: placeholder subject at start
A new assignment ... :subject: preposition placement
You have assigned :lecture ... (source grammar odd): rendered as passive تم تكليفك
Your child ... continue their journey: rendered literally
Teacher Absent / Student Marked Absent: wording
