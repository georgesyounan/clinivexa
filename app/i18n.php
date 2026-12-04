<?php
// Clinivexa lightweight per-user interface localization.
function supported_languages(): array {
    return [
        'en'=>'English','es'=>'Español','fr'=>'Français','it'=>'Italiano',
        'el'=>'Ελληνικά','ar'=>'العربية','pt'=>'Português'
    ];
}
function requested_language(): string {
    $requested=(string)($_GET['lang'] ?? $_POST['lang'] ?? '');
    return ($requested!=='' && array_key_exists($requested,supported_languages())) ? $requested : '';
}
function persist_requested_language(?PDO $pdo=null): void {
    $lang=requested_language();
    if($lang==='') return;
    $_SESSION['language']=$lang;
    $_SESSION['language_explicit']=1;
    $secure=(!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS']!=='off');
    setcookie('clinivexa_lang',$lang,[
        'expires'=>time()+31536000,
        'path'=>'/',
        'secure'=>$secure,
        'httponly'=>false,
        'samesite'=>'Lax'
    ]);
    $u=auth_user();
    if($u && isset($u['id'])){
        $_SESSION['user']['language']=$lang;
        if($pdo){
            try{$pdo->prepare('UPDATE users SET language=? WHERE id=?')->execute([$lang,(int)$u['id']]);}catch(Throwable $e){}
        }
    }
}
function current_language(): string {
    // A language selected in the UI is session-wide. Authenticated users also persist it in the database.
    $requested=requested_language();
    if($requested!=='') return $requested;
    $session=(string)($_SESSION['language'] ?? '');
    if($session!=='' && array_key_exists($session,supported_languages())) return $session;
    $user=(string)(auth_user()['language'] ?? '');
    if($user!=='' && array_key_exists($user,supported_languages())) return $user;
    $cookie=(string)($_COOKIE['clinivexa_lang'] ?? '');
    if($cookie!=='' && array_key_exists($cookie,supported_languages())) return $cookie;
    return 'en';
}
function language_dir(?string $lang=null): string { return ($lang??current_language())==='ar'?'rtl':'ltr'; }
function i18n_dictionary(string $lang): array {
    static $cache=[];
    if(array_key_exists($lang,$cache)) return $cache[$lang];
    $d=[];
    $base=[
'Dashboard'=>['es'=>'Panel','fr'=>'Tableau de bord','it'=>'Dashboard','el'=>'Πίνακας ελέγχου','ar'=>'لوحة التحكم','pt'=>'Painel'],
'Appointments'=>['es'=>'Citas','fr'=>'Rendez-vous','it'=>'Appuntamenti','el'=>'Ραντεβού','ar'=>'المواعيد','pt'=>'Consultas'],
'New appointment'=>['es'=>'Nueva cita','fr'=>'Nouveau rendez-vous','it'=>'Nuovo appuntamento','el'=>'Νέο ραντεβού','ar'=>'موعد جديد','pt'=>'Nova consulta'],
'Booking links'=>['es'=>'Enlaces de reserva','fr'=>'Liens de réservation','it'=>'Link di prenotazione','el'=>'Σύνδεσμοι κράτησης','ar'=>'روابط الحجز','pt'=>'Links de agendamento'],
'Contracts & e-sign'=>['es'=>'Contratos y firma electrónica','fr'=>'Contrats et signature électronique','it'=>'Contratti e firma elettronica','el'=>'Συμβάσεις και ηλεκτρονική υπογραφή','ar'=>'العقود والتوقيع الإلكتروني','pt'=>'Contratos e assinatura eletrônica'],
'Patients'=>['es'=>'Pacientes','fr'=>'Patients','it'=>'Pazienti','el'=>'Ασθενείς','ar'=>'المرضى','pt'=>'Pacientes'],
'Professionals'=>['es'=>'Profesionales','fr'=>'Professionnels','it'=>'Professionisti','el'=>'Επαγγελματίες','ar'=>'المختصون','pt'=>'Profissionais'],
'Services'=>['es'=>'Servicios','fr'=>'Services','it'=>'Servizi','el'=>'Υπηρεσίες','ar'=>'الخدمات','pt'=>'Serviços'],
'Clinical'=>['es'=>'Clínico','fr'=>'Clinique','it'=>'Clinica','el'=>'Κλινικά','ar'=>'السريري','pt'=>'Clínico'],
'Sales'=>['es'=>'Ventas','fr'=>'Ventes','it'=>'Vendite','el'=>'Πωλήσεις','ar'=>'المبيعات','pt'=>'Vendas'],
'Checkout'=>['es'=>'Cobro','fr'=>'Encaissement','it'=>'Cassa','el'=>'Ταμείο','ar'=>'الدفع','pt'=>'Pagamento'],
'Packages'=>['es'=>'Paquetes','fr'=>'Forfaits','it'=>'Pacchetti','el'=>'Πακέτα','ar'=>'الباقات','pt'=>'Pacotes'],
'Financial'=>['es'=>'Finanzas','fr'=>'Finances','it'=>'Finanze','el'=>'Οικονομικά','ar'=>'المالية','pt'=>'Financeiro'],
'Locations'=>['es'=>'Ubicaciones','fr'=>'Emplacements','it'=>'Sedi','el'=>'Τοποθεσίες','ar'=>'الفروع','pt'=>'Locais'],
'Rooms'=>['es'=>'Salas','fr'=>'Salles','it'=>'Stanze','el'=>'Αίθουσες','ar'=>'الغرف','pt'=>'Salas'],
'Staff schedule'=>['es'=>'Horario del personal','fr'=>'Horaire du personnel','it'=>'Orario del personale','el'=>'Πρόγραμμα προσωπικού','ar'=>'جدول الموظفين','pt'=>'Horário da equipe'],
'Notifications'=>['es'=>'Notificaciones','fr'=>'Notifications','it'=>'Notifiche','el'=>'Ειδοποιήσεις','ar'=>'الإشعارات','pt'=>'Notificações'],
'Clinic settings'=>['es'=>'Configuración de clínica','fr'=>'Paramètres de la clinique','it'=>'Impostazioni clinica','el'=>'Ρυθμίσεις κλινικής','ar'=>'إعدادات العيادة','pt'=>'Configurações da clínica'],
'Subscription'=>['es'=>'Suscripción','fr'=>'Abonnement','it'=>'Abbonamento','el'=>'Συνδρομή','ar'=>'الاشتراك','pt'=>'Assinatura'],
'Users'=>['es'=>'Usuarios','fr'=>'Utilisateurs','it'=>'Utenti','el'=>'Χρήστες','ar'=>'المستخدمون','pt'=>'Usuários'],
'Audit log'=>['es'=>'Registro de auditoría','fr'=>'Journal d’audit','it'=>'Registro di controllo','el'=>'Αρχείο ελέγχου','ar'=>'سجل التدقيق','pt'=>'Log de auditoria'],
'My account'=>['es'=>'Mi cuenta','fr'=>'Mon compte','it'=>'Il mio account','el'=>'Ο λογαριασμός μου','ar'=>'حسابي','pt'=>'Minha conta'],
'Sign out'=>['es'=>'Cerrar sesión','fr'=>'Déconnexion','it'=>'Esci','el'=>'Αποσύνδεση','ar'=>'تسجيل الخروج','pt'=>'Sair'],
'Online Booking'=>['es'=>'Reservas en línea','fr'=>'Réservation en ligne','it'=>'Prenotazione online','el'=>'Ηλεκτρονικές κρατήσεις','ar'=>'الحجز عبر الإنترنت','pt'=>'Agendamento online'],
'Booking Links'=>['es'=>'Enlaces de reserva','fr'=>'Liens de réservation','it'=>'Link di prenotazione','el'=>'Σύνδεσμοι κράτησης','ar'=>'روابط الحجز','pt'=>'Links de agendamento'],
'Smart Waitlist'=>['es'=>'Lista de espera inteligente','fr'=>'Liste d’attente intelligente','it'=>'Lista d’attesa intelligente','el'=>'Έξυπνη λίστα αναμονής','ar'=>'قائمة الانتظار الذكية','pt'=>'Lista de espera inteligente'],
'Forms & Intake'=>['es'=>'Formularios e ingreso','fr'=>'Formulaires et admission','it'=>'Moduli e accettazione','el'=>'Φόρμες και λήψη στοιχείων','ar'=>'النماذج والاستقبال','pt'=>'Formulários e cadastro'],
'Sales & Invoices'=>['es'=>'Ventas y facturas','fr'=>'Ventes et factures','it'=>'Vendite e fatture','el'=>'Πωλήσεις και τιμολόγια','ar'=>'المبيعات والفواتير','pt'=>'Vendas e faturas'],
'Financial Dashboard'=>['es'=>'Panel financiero','fr'=>'Tableau de bord financier','it'=>'Dashboard finanziaria','el'=>'Οικονομικός πίνακας','ar'=>'لوحة المعلومات المالية','pt'=>'Painel financeiro'],
'Rooms & Equipment'=>['es'=>'Salas y equipo','fr'=>'Salles et équipement','it'=>'Stanze e attrezzature','el'=>'Αίθουσες και εξοπλισμός','ar'=>'الغرف والمعدات','pt'=>'Salas e equipamentos'],
'Staff Schedule'=>['es'=>'Horario del personal','fr'=>'Horaire du personnel','it'=>'Orario del personale','el'=>'Πρόγραμμα προσωπικού','ar'=>'جدول الموظفين','pt'=>'Horário da equipe'],
'Clinic Settings'=>['es'=>'Configuración de clínica','fr'=>'Paramètres de la clinique','it'=>'Impostazioni clinica','el'=>'Ρυθμίσεις κλινικής','ar'=>'إعدادات العيادة','pt'=>'Configurações da clínica'],
'User Accounts'=>['es'=>'Cuentas de usuario','fr'=>'Comptes utilisateurs','it'=>'Account utenti','el'=>'Λογαριασμοί χρηστών','ar'=>'حسابات المستخدمين','pt'=>'Contas de usuário'],
'Audit Log'=>['es'=>'Registro de auditoría','fr'=>'Journal d’audit','it'=>'Registro di controllo','el'=>'Αρχείο ελέγχου','ar'=>'سجل التدقيق','pt'=>'Log de auditoria'],
'My Account'=>['es'=>'Mi cuenta','fr'=>'Mon compte','it'=>'Il mio account','el'=>'Ο λογαριασμός μου','ar'=>'حسابي','pt'=>'Minha conta'],
'Sign Out'=>['es'=>'Cerrar sesión','fr'=>'Déconnexion','it'=>'Esci','el'=>'Αποσύνδεση','ar'=>'تسجيل الخروج','pt'=>'Sair'],
'SaaS Dashboard'=>['es'=>'Panel SaaS','fr'=>'Tableau SaaS','it'=>'Dashboard SaaS','el'=>'Πίνακας SaaS','ar'=>'لوحة SaaS','pt'=>'Painel SaaS'],
'Subscription Plans'=>['es'=>'Planes de suscripción','fr'=>'Forfaits d’abonnement','it'=>'Piani di abbonamento','el'=>'Πλάνα συνδρομής','ar'=>'خطط الاشتراك','pt'=>'Planos de assinatura'],
'SaaS Billing'=>['es'=>'Facturación SaaS','fr'=>'Facturation SaaS','it'=>'Fatturazione SaaS','el'=>'Χρέωση SaaS','ar'=>'فوترة SaaS','pt'=>'Faturamento SaaS'],
'Platform Settings'=>['es'=>'Configuración de plataforma','fr'=>'Paramètres de la plateforme','it'=>'Impostazioni piattaforma','el'=>'Ρυθμίσεις πλατφόρμας','ar'=>'إعدادات المنصة','pt'=>'Configurações da plataforma'],

'SaaS dashboard'=>['es'=>'Panel SaaS','fr'=>'Tableau SaaS','it'=>'Dashboard SaaS','el'=>'Πίνακας SaaS','ar'=>'لوحة SaaS','pt'=>'Painel SaaS'],
'Clinics'=>['es'=>'Clínicas','fr'=>'Cliniques','it'=>'Cliniche','el'=>'Κλινικές','ar'=>'العيادات','pt'=>'Clínicas'],
'Plans'=>['es'=>'Planes','fr'=>'Forfaits','it'=>'Piani','el'=>'Πλάνα','ar'=>'الخطط','pt'=>'Planos'],
'Subscriptions'=>['es'=>'Suscripciones','fr'=>'Abonnements','it'=>'Abbonamenti','el'=>'Συνδρομές','ar'=>'الاشتراكات','pt'=>'Assinaturas'],
'Billing'=>['es'=>'Facturación','fr'=>'Facturation','it'=>'Fatturazione','el'=>'Χρέωση','ar'=>'الفوترة','pt'=>'Faturamento'],
'Platform settings'=>['es'=>'Configuración de plataforma','fr'=>'Paramètres de la plateforme','it'=>'Impostazioni piattaforma','el'=>'Ρυθμίσεις πλατφόρμας','ar'=>'إعدادات المنصة','pt'=>'Configurações da plataforma'],
'New checkout'=>['es'=>'Nuevo cobro','fr'=>'Nouvel encaissement','it'=>'Nuovo pagamento','el'=>'Νέα χρέωση','ar'=>'دفع جديد','pt'=>'Novo pagamento'],
'Patient & visit'=>['es'=>'Paciente y visita','fr'=>'Patient et visite','it'=>'Paziente e visita','el'=>'Ασθενής και επίσκεψη','ar'=>'المريض والزيارة','pt'=>'Paciente e visita'],
'Payment'=>['es'=>'Pago','fr'=>'Paiement','it'=>'Pagamento','el'=>'Πληρωμή','ar'=>'الدفع','pt'=>'Pagamento'],
'Payment method'=>['es'=>'Método de pago','fr'=>'Mode de paiement','it'=>'Metodo di pagamento','el'=>'Τρόπος πληρωμής','ar'=>'طريقة الدفع','pt'=>'Método de pagamento'],
'Cash'=>['es'=>'Efectivo','fr'=>'Comptant','it'=>'Contanti','el'=>'Μετρητά','ar'=>'نقداً','pt'=>'Dinheiro'],
'Physical card'=>['es'=>'Tarjeta física','fr'=>'Carte physique','it'=>'Carta fisica','el'=>'Φυσική κάρτα','ar'=>'بطاقة عبر الجهاز','pt'=>'Cartão físico'],
'Physical card · Terminal'=>['es'=>'Tarjeta física · Terminal','fr'=>'Carte physique · Terminal','it'=>'Carta fisica · Terminale','el'=>'Φυσική κάρτα · Τερματικό','ar'=>'بطاقة فعلية · جهاز الدفع','pt'=>'Cartão físico · Terminal'],
'Online card'=>['es'=>'Tarjeta en línea','fr'=>'Carte en ligne','it'=>'Carta online','el'=>'Online κάρτα','ar'=>'بطاقة عبر الإنترنت','pt'=>'Cartão online'],
'Online credit/debit card'=>['es'=>'Tarjeta de crédito/débito en línea','fr'=>'Carte de crédit/débit en ligne','it'=>'Carta di credito/debito online','el'=>'Online πιστωτική/χρεωστική κάρτα','ar'=>'بطاقة ائتمان/خصم عبر الإنترنت','pt'=>'Cartão de crédito/débito online'],
'Create checkout'=>['es'=>'Crear cobro','fr'=>'Créer l’encaissement','it'=>'Crea pagamento','el'=>'Δημιουργία χρέωσης','ar'=>'إنشاء عملية دفع','pt'=>'Criar pagamento'],
'Add payment'=>['es'=>'Agregar pago','fr'=>'Ajouter un paiement','it'=>'Aggiungi pagamento','el'=>'Προσθήκη πληρωμής','ar'=>'إضافة دفعة','pt'=>'Adicionar pagamento'],
'Payment history'=>['es'=>'Historial de pagos','fr'=>'Historique des paiements','it'=>'Storico pagamenti','el'=>'Ιστορικό πληρωμών','ar'=>'سجل المدفوعات','pt'=>'Histórico de pagamentos'],
'Amount'=>['es'=>'Importe','fr'=>'Montant','it'=>'Importo','el'=>'Ποσό','ar'=>'المبلغ','pt'=>'Valor'],
'Amount to pay now'=>['es'=>'Importe a pagar ahora','fr'=>'Montant à payer maintenant','it'=>'Importo da pagare ora','el'=>'Ποσό για πληρωμή τώρα','ar'=>'المبلغ المطلوب دفعه الآن','pt'=>'Valor a pagar agora'],
'Balance'=>['es'=>'Saldo','fr'=>'Solde','it'=>'Saldo','el'=>'Υπόλοιπο','ar'=>'الرصيد','pt'=>'Saldo'],
'Total'=>['es'=>'Total','fr'=>'Total','it'=>'Totale','el'=>'Σύνολο','ar'=>'الإجمالي','pt'=>'Total'],
'Paid'=>['es'=>'Pagado','fr'=>'Payé','it'=>'Pagato','el'=>'Πληρωμένο','ar'=>'مدفوع','pt'=>'Pago'],
'Pending'=>['es'=>'Pendiente','fr'=>'En attente','it'=>'In attesa','el'=>'Σε αναμονή','ar'=>'قيد الانتظار','pt'=>'Pendente'],
'Awaiting online payment'=>['es'=>'Esperando pago en línea','fr'=>'En attente du paiement en ligne','it'=>'In attesa del pagamento online','el'=>'Αναμονή online πληρωμής','ar'=>'بانتظار الدفع عبر الإنترنت','pt'=>'Aguardando pagamento online'],
'Generate payment link'=>['es'=>'Generar enlace de pago','fr'=>'Générer le lien de paiement','it'=>'Genera link di pagamento','el'=>'Δημιουργία συνδέσμου πληρωμής','ar'=>'إنشاء رابط دفع','pt'=>'Gerar link de pagamento'],
'Copy payment link'=>['es'=>'Copiar enlace de pago','fr'=>'Copier le lien de paiement','it'=>'Copia link di pagamento','el'=>'Αντιγραφή συνδέσμου πληρωμής','ar'=>'نسخ رابط الدفع','pt'=>'Copiar link de pagamento'],
'Open payment page'=>['es'=>'Abrir página de pago','fr'=>'Ouvrir la page de paiement','it'=>'Apri pagina di pagamento','el'=>'Άνοιγμα σελίδας πληρωμής','ar'=>'فتح صفحة الدفع','pt'=>'Abrir página de pagamento'],
'Change password'=>['es'=>'Cambiar contraseña','fr'=>'Changer le mot de passe','it'=>'Cambia password','el'=>'Αλλαγή κωδικού','ar'=>'تغيير كلمة المرور','pt'=>'Alterar senha'],
'Current password'=>['es'=>'Contraseña actual','fr'=>'Mot de passe actuel','it'=>'Password attuale','el'=>'Τρέχων κωδικός','ar'=>'كلمة المرور الحالية','pt'=>'Senha atual'],
'New password'=>['es'=>'Nueva contraseña','fr'=>'Nouveau mot de passe','it'=>'Nuova password','el'=>'Νέος κωδικός','ar'=>'كلمة مرور جديدة','pt'=>'Nova senha'],
'Confirm new password'=>['es'=>'Confirmar nueva contraseña','fr'=>'Confirmer le nouveau mot de passe','it'=>'Conferma nuova password','el'=>'Επιβεβαίωση νέου κωδικού','ar'=>'تأكيد كلمة المرور الجديدة','pt'=>'Confirmar nova senha'],
'Interface language'=>['es'=>'Idioma de la interfaz','fr'=>'Langue de l’interface','it'=>'Lingua dell’interfaccia','el'=>'Γλώσσα διεπαφής','ar'=>'لغة الواجهة','pt'=>'Idioma da interface'],
'Language'=>['es'=>'Idioma','fr'=>'Langue','it'=>'Lingua','el'=>'Γλώσσα','ar'=>'اللغة','pt'=>'Idioma'],
'Save language'=>['es'=>'Guardar idioma','fr'=>'Enregistrer la langue','it'=>'Salva lingua','el'=>'Αποθήκευση γλώσσας','ar'=>'حفظ اللغة','pt'=>'Salvar idioma'],
'Your interface will use this language after saving.'=>['es'=>'La interfaz usará este idioma después de guardar.','fr'=>'L’interface utilisera cette langue après l’enregistrement.','it'=>'L’interfaccia userà questa lingua dopo il salvataggio.','el'=>'Η διεπαφή θα χρησιμοποιεί αυτή τη γλώσσα μετά την αποθήκευση.','ar'=>'ستستخدم الواجهة هذه اللغة بعد الحفظ.','pt'=>'A interface usará este idioma após salvar.'],
'Personal login and security.'=>['es'=>'Inicio de sesión personal, seguridad e idioma.','fr'=>'Connexion personnelle, sécurité et langue.','it'=>'Accesso personale, sicurezza e lingua.','el'=>'Προσωπική σύνδεση, ασφάλεια και γλώσσα.','ar'=>'تسجيل الدخول الشخصي والأمان واللغة.','pt'=>'Login pessoal, segurança e idioma.'],
'Save'=>['es'=>'Guardar','fr'=>'Enregistrer','it'=>'Salva','el'=>'Αποθήκευση','ar'=>'حفظ','pt'=>'Salvar'],
'Cancel'=>['es'=>'Cancelar','fr'=>'Annuler','it'=>'Annulla','el'=>'Ακύρωση','ar'=>'إلغاء','pt'=>'Cancelar'],
'Edit'=>['es'=>'Editar','fr'=>'Modifier','it'=>'Modifica','el'=>'Επεξεργασία','ar'=>'تعديل','pt'=>'Editar'],
'Delete'=>['es'=>'Eliminar','fr'=>'Supprimer','it'=>'Elimina','el'=>'Διαγραφή','ar'=>'حذف','pt'=>'Excluir'],
'Open'=>['es'=>'Abrir','fr'=>'Ouvrir','it'=>'Apri','el'=>'Άνοιγμα','ar'=>'فتح','pt'=>'Abrir'],
'Back'=>['es'=>'Volver','fr'=>'Retour','it'=>'Indietro','el'=>'Πίσω','ar'=>'رجوع','pt'=>'Voltar'],
'Print'=>['es'=>'Imprimir','fr'=>'Imprimer','it'=>'Stampa','el'=>'Εκτύπωση','ar'=>'طباعة','pt'=>'Imprimir'],
'Name'=>['es'=>'Nombre','fr'=>'Nom','it'=>'Nome','el'=>'Όνομα','ar'=>'الاسم','pt'=>'Nome'],
'Email'=>['es'=>'Correo electrónico','fr'=>'Courriel','it'=>'Email','el'=>'Email','ar'=>'البريد الإلكتروني','pt'=>'E-mail'],
'Phone'=>['es'=>'Teléfono','fr'=>'Téléphone','it'=>'Telefono','el'=>'Τηλέφωνο','ar'=>'الهاتف','pt'=>'Telefone'],
'Status'=>['es'=>'Estado','fr'=>'Statut','it'=>'Stato','el'=>'Κατάσταση','ar'=>'الحالة','pt'=>'Status'],
'Date'=>['es'=>'Fecha','fr'=>'Date','it'=>'Data','el'=>'Ημερομηνία','ar'=>'التاريخ','pt'=>'Data'],
'Notes'=>['es'=>'Notas','fr'=>'Notes','it'=>'Note','el'=>'Σημειώσεις','ar'=>'ملاحظات','pt'=>'Notas'],
'Patient'=>['es'=>'Paciente','fr'=>'Patient','it'=>'Paziente','el'=>'Ασθενής','ar'=>'المريض','pt'=>'Paciente'],
'Professional'=>['es'=>'Profesional','fr'=>'Professionnel','it'=>'Professionista','el'=>'Επαγγελματίας','ar'=>'المختص','pt'=>'Profissional'],
'Service'=>['es'=>'Servicio','fr'=>'Service','it'=>'Servizio','el'=>'Υπηρεσία','ar'=>'الخدمة','pt'=>'Serviço'],
'Location'=>['es'=>'Ubicación','fr'=>'Emplacement','it'=>'Sede','el'=>'Τοποθεσία','ar'=>'الفرع','pt'=>'Local'],
'Username'=>['es'=>'Usuario','fr'=>'Nom d’utilisateur','it'=>'Nome utente','el'=>'Όνομα χρήστη','ar'=>'اسم المستخدم','pt'=>'Usuário'],
'Role'=>['es'=>'Rol','fr'=>'Rôle','it'=>'Ruolo','el'=>'Ρόλος','ar'=>'الدور','pt'=>'Função'],
'Active'=>['es'=>'Activo','fr'=>'Actif','it'=>'Attivo','el'=>'Ενεργό','ar'=>'نشط','pt'=>'Ativo'],
'Inactive'=>['es'=>'Inactivo','fr'=>'Inactif','it'=>'Inattivo','el'=>'Ανενεργό','ar'=>'غير نشط','pt'=>'Inativo'],
'English'=>['es'=>'Inglés','fr'=>'Anglais','it'=>'Inglese','el'=>'Αγγλικά','ar'=>'الإنجليزية','pt'=>'Inglês'],
'Spanish'=>['es'=>'Español','fr'=>'Espagnol','it'=>'Spagnolo','el'=>'Ισπανικά','ar'=>'الإسبانية','pt'=>'Espanhol'],
'French'=>['es'=>'Francés','fr'=>'Français','it'=>'Francese','el'=>'Γαλλικά','ar'=>'الفرنسية','pt'=>'Francês'],
'Italian'=>['es'=>'Italiano','fr'=>'Italien','it'=>'Italiano','el'=>'Ιταλικά','ar'=>'الإيطالية','pt'=>'Italiano'],
'Greek'=>['es'=>'Griego','fr'=>'Grec','it'=>'Greco','el'=>'Ελληνικά','ar'=>'اليونانية','pt'=>'Grego'],
'Arabic'=>['es'=>'Árabe','fr'=>'Arabe','it'=>'Arabo','el'=>'Αραβικά','ar'=>'العربية','pt'=>'Árabe'],
'Portuguese'=>['es'=>'Portugués','fr'=>'Portugais','it'=>'Portoghese','el'=>'Πορτογαλικά','ar'=>'البرتغالية','pt'=>'Português'],
'Monday'=>['es'=>'Lunes','fr'=>'Lundi','it'=>'Lunedì','el'=>'Δευτέρα','ar'=>'الاثنين','pt'=>'Segunda-feira'],
'Tuesday'=>['es'=>'Martes','fr'=>'Mardi','it'=>'Martedì','el'=>'Τρίτη','ar'=>'الثلاثاء','pt'=>'Terça-feira'],
'Wednesday'=>['es'=>'Miércoles','fr'=>'Mercredi','it'=>'Mercoledì','el'=>'Τετάρτη','ar'=>'الأربعاء','pt'=>'Quarta-feira'],
'Thursday'=>['es'=>'Jueves','fr'=>'Jeudi','it'=>'Giovedì','el'=>'Πέμπτη','ar'=>'الخميس','pt'=>'Quinta-feira'],
'Friday'=>['es'=>'Viernes','fr'=>'Vendredi','it'=>'Venerdì','el'=>'Παρασκευή','ar'=>'الجمعة','pt'=>'Sexta-feira'],
'Saturday'=>['es'=>'Sábado','fr'=>'Samedi','it'=>'Sabato','el'=>'Σάββατο','ar'=>'السبت','pt'=>'Sábado'],
'Sunday'=>['es'=>'Domingo','fr'=>'Dimanche','it'=>'Domenica','el'=>'Κυριακή','ar'=>'الأحد','pt'=>'Domingo'],
'January'=>['es'=>'Enero','fr'=>'Janvier','it'=>'Gennaio','el'=>'Ιανουάριος','ar'=>'يناير','pt'=>'Janeiro'],
'February'=>['es'=>'Febrero','fr'=>'Février','it'=>'Febbraio','el'=>'Φεβρουάριος','ar'=>'فبراير','pt'=>'Fevereiro'],
'March'=>['es'=>'Marzo','fr'=>'Mars','it'=>'Marzo','el'=>'Μάρτιος','ar'=>'مارس','pt'=>'Março'],
'April'=>['es'=>'Abril','fr'=>'Avril','it'=>'Aprile','el'=>'Απρίλιος','ar'=>'أبريل','pt'=>'Abril'],
'May'=>['es'=>'Mayo','fr'=>'Mai','it'=>'Maggio','el'=>'Μάιος','ar'=>'مايو','pt'=>'Maio'],
'June'=>['es'=>'Junio','fr'=>'Juin','it'=>'Giugno','el'=>'Ιούνιος','ar'=>'يونيو','pt'=>'Junho'],
'July'=>['es'=>'Julio','fr'=>'Juillet','it'=>'Luglio','el'=>'Ιούλιος','ar'=>'يوليو','pt'=>'Julho'],
'August'=>['es'=>'Agosto','fr'=>'Août','it'=>'Agosto','el'=>'Αύγουστος','ar'=>'أغسطس','pt'=>'Agosto'],
'September'=>['es'=>'Septiembre','fr'=>'Septembre','it'=>'Settembre','el'=>'Σεπτέμβριος','ar'=>'سبتمبر','pt'=>'Setembro'],
'October'=>['es'=>'Octubre','fr'=>'Octobre','it'=>'Ottobre','el'=>'Οκτώβριος','ar'=>'أكتوبر','pt'=>'Outubro'],
'November'=>['es'=>'Noviembre','fr'=>'Novembre','it'=>'Novembre','el'=>'Νοέμβριος','ar'=>'نوفمبر','pt'=>'Novembro'],
'December'=>['es'=>'Diciembre','fr'=>'Décembre','it'=>'Dicembre','el'=>'Δεκέμβριος','ar'=>'ديسمبر','pt'=>'Dezembro'],
    ];
    if($lang==='en') return [];
    foreach($base as $en=>$vals) if(isset($vals[$lang])) $d[$en]=$vals[$lang];
    // v9: comprehensive translation memory for the complete Clinivexa interface.
    $extraFile=__DIR__.'/languages/full_interface.json';
    if(is_file($extraFile)){
        $extra=json_decode((string)file_get_contents($extraFile),true);
        if(is_array($extra)) foreach($extra as $en=>$vals) if(is_array($vals)&&isset($vals[$lang])) $d[$en]=(string)$vals[$lang];
    }
    $uiFile=__DIR__.'/languages/interface_v7.json';
    if(is_file($uiFile)){
        $ui=json_decode((string)file_get_contents($uiFile),true);
        if(is_array($ui)) foreach($ui as $en=>$vals) if(isset($vals[$lang])) $d[$en]=(string)$vals[$lang];
    }
    $experienceFile=__DIR__.'/languages/interface_v8.json';
    if(is_file($experienceFile)){
        $experience=json_decode((string)file_get_contents($experienceFile),true);
        if(is_array($experience)) foreach($experience as $en=>$vals) if(isset($vals[$lang])) $d[$en]=(string)$vals[$lang];
    }
    $extra=json_decode((string)@file_get_contents(__DIR__.'/languages/interface_v39.json'),true);if(is_array($extra))foreach($extra as $key=>$values)if(isset($values[$lang]))$d[$key]=$values[$lang];
    $mfa=json_decode((string)@file_get_contents(__DIR__.'/languages/interface_v40.json'),true);if(is_array($mfa))foreach($mfa as $key=>$values)if(isset($values[$lang]))$d[$key]=$values[$lang];
    return $cache[$lang]=$d;
}
function translate_plain_text(string $text,string $lang): string {
    if($lang==='en'||trim($text)==='')return $text;
    $d=i18n_dictionary($lang);$core=trim($text);
    $lead=substr($text,0,strlen($text)-strlen(ltrim($text)));$trail=substr($text,strlen(rtrim($text)));
    if(isset($d[$core]))return $lead.$d[$core].$trail;
    static $folded=[];if(!isset($folded[$lang])){foreach($d as $key=>$value)$folded[$lang][mb_strtolower((string)$key,'UTF-8')]=$value;}
    $lower=mb_strtolower($core,'UTF-8');if(isset($folded[$lang][$lower]))return $lead.$folded[$lang][$lower].$trail;
    $keys=[];foreach($d as $key=>$value)if($key!==''&&str_contains($core,(string)$key))$keys[]=(string)$key;
    if(!$keys)return $text;usort($keys,fn($a,$b)=>strlen($b)<=>strlen($a));
    $pattern='~(?<![\\p{L}\\p{N}_])(?:'.implode('|',array_map(fn($s)=>preg_quote($s,'~'),$keys)).')(?![\\p{L}\\p{N}_])~u';
    // Match only phrases present in this source string; one pass avoids translation cascades.
    $out=preg_replace_callback($pattern,fn($m)=>$d[$m[0]]??$m[0],$core);
    return $lead.($out??$core).$trail;
}
function i18n_client_script(string $lang): string {
    if($lang==='en')return '';
    $json=json_encode(i18n_dictionary($lang),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE);
    return '<script id="clinivexa-i18n-data" type="application/json">'.$json.'</script><script src="assets/localization-v39.js?v=20260915-39"></script>';
}

function translate_html_output(string $html): string {
    $lang=current_language();
    // Preserve script bodies, patient-provided content, identifiers and form values.
    if($lang!=='en'){
        $tokens=preg_split('/(<script\\b[^>]*>.*?<\\/script>|<style\\b[^>]*>.*?<\\/style>|<!--.*?-->|<[^>]+>)/is',$html,-1,PREG_SPLIT_DELIM_CAPTURE);
        $stack=[];$void=['area','base','br','col','embed','hr','img','input','link','meta','param','source','track','wbr'];
        foreach($tokens as &$part){
            if(preg_match('/^<!doctype\\b/i',$part))continue;
            if(preg_match('/^<(script|style)\\b/i',$part)||str_starts_with($part,'<!--'))continue;
            if(preg_match('/^<\\/([a-z0-9]+)/i',$part,$m)){for($i=count($stack)-1;$i>=0;$i--){$entry=array_pop($stack);if($entry[0]===strtolower($m[1]))break;}continue;}
            $skip=$stack?end($stack)[1]:false;
            if(preg_match('/^<([a-z0-9]+)/i',$part,$m)){
                $tag=strtolower($m[1]);$skip=$skip||preg_match('/\\bdata-i18n-skip\\b/i',$part)||in_array($tag,['textarea','code','pre'],true);
                if(!$skip)$part=preg_replace_callback('/\\b(placeholder|title|aria-label|alt)=("|\')([^"\']*)(\\2)/iu',fn($a)=>$a[1].'='.$a[2].htmlspecialchars(translate_plain_text(html_entity_decode($a[3],ENT_QUOTES|ENT_HTML5,'UTF-8'),$lang),ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8').$a[4],$part);
                if(!in_array($tag,$void,true)&&!str_ends_with($part,'/>'))$stack[]=[$tag,$skip];
            }elseif(!$skip&&trim($part)!=='')$part=htmlspecialchars(translate_plain_text(html_entity_decode($part,ENT_QUOTES|ENT_HTML5,'UTF-8'),$lang),ENT_NOQUOTES|ENT_SUBSTITUTE,'UTF-8');
        }unset($part);$html=implode('',$tokens);
    }
    if(stripos($html,'</body>')!==false)$html=preg_replace_callback('~</body>~i',fn()=>i18n_client_script($lang).'</body>',$html,1);
    return $html;
}

function i18n_start(): void { if(current_language()!=='en') ob_start('translate_html_output'); }
