<?php
// Presentation helpers only. Permissions and database operations remain in lib.php.
function workspace_parent_page(string $page): string {
    $parents = [
        'appointment_form'=>'appointments', 'patient_form'=>'patients', 'patient_clinical'=>'patients',
        'consent_form'=>'consultations', 'consultation_form'=>'consultations',
        'booking_link_form'=>'booking_links', 'contract_form'=>'contracts', 'contract_view'=>'contracts',
        'form_template_form'=>'forms', 'form_request'=>'forms', 'form_submission'=>'forms',
        'professional_form'=>'professionals', 'service_form'=>'services', 'location_form'=>'locations',
        'room_form'=>'rooms', 'sale_view'=>'sales', 'receipt'=>'sales', 'user_form'=>'users',
        'payment_settings'=>'clinic_settings', 'saas_clinic'=>'saas_clinics',
        'saas_plan_form'=>'saas_plans', 'saas_subscription_edit'=>'saas_subscriptions',
    ];
    return $parents[$page] ?? $page;
}

function workspace_navigation(): array {
    if (is_super_admin()) {
        return [
            'Overview'=>[['saas_dashboard','SaaS Dashboard','dashboard']],
            'Management'=>[['saas_clinics','Clinics','building'],['saas_plans','Subscription Plans','card'],['saas_subscriptions','Subscriptions','subscription'],['saas_billing','SaaS Billing','sales']],
            'Administration'=>[['saas_settings','Platform Settings','settings'],['audit','Audit Log','audit']],
        ];
    }
    $items = [
        ['dashboard','Dashboard','dashboard','dashboard.view','Overview'],
        ['appointments','Appointments','calendar','appointments.view','Overview'],
        ['patients','Patients','patients','patients.view','Overview'],
        ['online_booking','Online Booking','globe','booking_links.view','Scheduling'],
        ['booking_links','Booking Links','link','booking_links.view','Scheduling'],
        ['waitlist','Smart Waitlist','schedule','waitlist.view','Scheduling'],
        ['consultations','Clinical','clinical','clinical.view','Patient Care'],
        ['forms','Forms & Consents','document','forms.view','Patient Care'],
        ['contracts','Consent Documents','document','contracts.view','Patient Care'],
        ['sales','Sales & Invoices','sales','sales.view','Business'],
        ['checkout','Checkout','checkout','sales.manage','Business'],
        ['packages','Packages','packages','packages.view','Business'],
        ['financial','Financial Dashboard','financial','financial.view','Business'],
        ['accounting','Accounting & Taxes','financial','accounting.view','Business'],
        ['fiscal_invoicing','Fiscal Invoicing','document','clinic.settings','Business'],
        ['professionals','Professionals','professional','professionals.view','Clinic & team'],
        ['services','Services','services','services.view','Clinic & team'],
        ['locations','Locations','location','locations.view','Clinic & team'],
        ['rooms','Rooms & Equipment','room','rooms.view','Clinic & team'],
        ['staff_schedule','Staff Schedule','schedule','schedules.view','Clinic & team'],
        ['notifications','Notifications','bell','notifications.view','Administration'],
        ['users','User Accounts','users','users.manage','Administration'],
        ['audit','Audit Log','audit','audit.view','Administration'],
    ];
    $groups=[];
    foreach ($items as $item) {
        if (has_permission($item[3])) $groups[$item[4]][]=array_slice($item,0,3);
    }
    if (is_owner()) {
        $groups['Administration']=array_merge([
            ['clinic_settings','Clinic Settings','clinic'], ['subscription','Subscription','subscription'],
        ],$groups['Administration']??[]);
    }
    return $groups;
}

function workspace_nav_link(array $item, string $active): void {
    [$route,$label,$icon]=$item;
    echo '<a class="'.($active===$route?'active':'').'" href="'.e(url($route)).'"'.($active===$route?' aria-current="page"':'').' data-nav-link><span>'.icon_svg($icon).'</span><b>'.e($label).'</b></a>';
}

function workspace_page_label(string $page): string {
    $labels = [
        'patient_form'=>'Patient details', 'patient_clinical'=>'Patient record',
        'appointment_form'=>'Appointment details', 'consultation_form'=>'Consultation details',
        'consent_form'=>'Patient consent', 'booking_link_form'=>'Booking link details',
        'contract_form'=>'Contract details', 'contract_view'=>'Contract activity',
        'form_template_form'=>'Form template', 'form_request'=>'Send a form',
        'form_submission'=>'Form response', 'professional_form'=>'Professional details',
        'service_form'=>'Service details', 'location_form'=>'Location details',
        'room_form'=>'Room details', 'sale_view'=>'Invoice details', 'receipt'=>'Receipt',
        'user_form'=>'User details', 'saas_clinic'=>'Clinic details',
        'saas_plan_form'=>'Plan details', 'saas_subscription_edit'=>'Subscription details',
        'my_account'=>'My Account', 'access_denied'=>'Access denied', 'not_found'=>'Page not found',
    ];
    if (isset($labels[$page])) return $labels[$page];
    foreach (workspace_navigation() as $links) foreach ($links as $link) {
        if ($link[0] === $page) return $link[1];
    }
    return ucwords(str_replace('_', ' ', $page));
}

function workspace_quick_actions(): array {
    if (is_super_admin()) return [['saas_clinic','New clinic','building'],['saas_plan_form','New plan','card']];
    $actions=[];
    foreach ([['appointment_form','New appointment','calendar','appointments.manage'],
        ['patient_form','New patient','patients','patients.manage'],
        ['checkout','Checkout','checkout','sales.manage'],
        ['form_request','Send a form','document','forms.assign'],
        ['contract_form','New contract','document','contracts.manage']] as $item) {
        if (has_permission($item[3])) $actions[]=array_slice($item,0,3);
    }
    return $actions;
}

function workspace_breadcrumbs(string $page): void {
    $home=is_super_admin()?'saas_dashboard':'dashboard';
    if ($page===$home) return;
    $parent=workspace_parent_page($page);
    echo '<nav class="workspace-breadcrumbs" aria-label="Breadcrumb"><a href="'.e(url($home)).'">'.icon_svg('dashboard').'<span>'.e(workspace_page_label($home)).'</span></a>';
    if ($parent!==$page && has_permission(page_permission($parent))) {
        echo '<span aria-hidden="true">/</span><a href="'.e(url($parent)).'">'.e(workspace_page_label($parent)).'</a>';
    }
    echo '<span aria-hidden="true">/</span><span aria-current="page">'.e(workspace_page_label($page)).'</span></nav>';
}

function valid_schedule_date(string $date): bool {
    $parsed=DateTimeImmutable::createFromFormat('!Y-m-d',$date);
    return $parsed!==false && $parsed->format('Y-m-d')===$date;
}

/** Compare one annual payment with twelve monthly payments, using whole cents. */
function annual_plan_savings(float $monthly, float $annual): ?array {
    if (!is_finite($monthly) || !is_finite($annual) || $monthly <= 0 || $annual <= 0) return null;
    $monthlyCents=(int)round($monthly*100);
    $annualCents=(int)round($annual*100);
    $yearlyCents=$monthlyCents*12;
    if ($annualCents <= 0 || $yearlyCents <= $annualCents) return null;
    $savingCents=$yearlyCents-$annualCents;
    return [
        'amount'=>$savingCents/100,
        'percent'=>round($savingCents/$yearlyCents*100,1),
        'two_months_free'=>$savingCents===$monthlyCents*2,
    ];
}

function render_annual_plan_savings(float $monthly, float $annual, string $currency='USD'): void {
    $savings=annual_plan_savings($monthly,$annual);
    if (!$savings) return;
    ?>
    <span class="cx-annual-savings" data-annual-savings hidden>
        <span class="cx-savings-label">Your annual savings</span>
        <strong class="cx-savings-amount"><?=e(money($savings['amount'],$currency))?><span class="cx-savings-period">per year</span></strong>
        <?php if($savings['two_months_free']):?><span class="cx-savings-badge">2 months free</span><?php endif;?>
        <span class="cx-savings-detail"><?php if($savings['percent']>0 && $savings['percent']<100):?><span><?=e(number_format($savings['percent'],1))?>%</span> <span>less than monthly billing</span><?php else:?><span>Compared with 12 monthly payments</span><?php endif;?></span>
    </span>
    <?php
}
