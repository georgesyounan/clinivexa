<?php
/**
 * Clinivexa v10 internationalization helpers.
 * No PHP intl extension is required; IntlDateFormatter is used when available.
 */
function country_options(): array {
    return [
        'CA'=>'Canada','MX'=>'Mexico','US'=>'United States','ES'=>'Spain','PT'=>'Portugal','FR'=>'France','IT'=>'Italy','GR'=>'Greece',
        'DE'=>'Germany','GB'=>'United Kingdom','IE'=>'Ireland','NL'=>'Netherlands','BE'=>'Belgium','CH'=>'Switzerland','AT'=>'Austria',
        'PL'=>'Poland','RO'=>'Romania','SE'=>'Sweden','NO'=>'Norway','DK'=>'Denmark','FI'=>'Finland','CZ'=>'Czechia','HU'=>'Hungary',
        'AE'=>'United Arab Emirates','LB'=>'Lebanon','SA'=>'Saudi Arabia','AU'=>'Australia','NZ'=>'New Zealand','BR'=>'Brazil','AR'=>'Argentina',
        'CL'=>'Chile','CO'=>'Colombia','PE'=>'Peru','UY'=>'Uruguay','CR'=>'Costa Rica','PA'=>'Panama','DO'=>'Dominican Republic','OTHER'=>'Other'
    ];
}

/**
 * Clinivexa-generated invoice prefix by clinic country.
 * This is an internal numbering prefix, not a government-required code.
 */
function invoice_prefix_for_country(string $countryCode): string {
    $countryCode=valid_country_code($countryCode);
    if($countryCode==='OTHER') return 'INV';
    return $countryCode;
}

/**
 * Country-aware fiscal/e-invoicing registry.
 *
 * The profile selects the correct local framework and terminology. Clinivexa's
 * current fiscal layer is a readiness/audit layer only: it does not represent
 * certification, clearance, signing or transmission to a government platform.
 */
function fiscal_country_profiles(): array {
    return [
        'CA'=>['code'=>'gst_hst_ca','system'=>'CRA GST/HST invoice profile','authority'=>'Canada Revenue Agency (CRA)','category'=>'Tax invoice / digital records','transport'=>'Invoice / accounting records','tax_id_label'=>'GST/HST registration number'],
        'MX'=>['code'=>'cfdi_mx','system'=>'CFDI 4.0','authority'=>'SAT','category'=>'National e-invoicing / digital reporting','transport'=>'CFDI XML · SAT / PAC','tax_id_label'=>'RFC'],
        'US'=>['code'=>'sales_tax_us','system'=>'Federal / state invoice & sales-tax profile','authority'=>'IRS + state / local tax authorities','category'=>'Tax invoice / digital records','transport'=>'Invoice / accounting records','tax_id_label'=>'EIN / TIN'],
        'ES'=>['code'=>'verifactu_es','system'=>'SIF / VERI*FACTU','authority'=>'AEAT','category'=>'National e-invoicing / digital reporting','transport'=>'AEAT billing records · QR / XML layer','tax_id_label'=>'NIF'],
        'PT'=>['code'=>'efatura_pt','system'=>'e-Fatura / SAF-T (PT)','authority'=>'Autoridade Tributária e Aduaneira','category'=>'National digital tax reporting','transport'=>'SAF-T (PT) / web services','tax_id_label'=>'NIF'],
        'FR'=>['code'=>'einvoice_fr','system'=>'Facturation électronique / e-reporting','authority'=>'DGFiP','category'=>'Rollout / transition','transport'=>'Approved Platform · Factur-X / UBL / CII','tax_id_label'=>'SIREN / SIRET / VAT'],
        'IT'=>['code'=>'sdi_it','system'=>'FatturaPA / Sistema di Interscambio (SdI)','authority'=>'Agenzia delle Entrate','category'=>'National e-invoicing / digital reporting','transport'=>'FatturaPA XML · SdI','tax_id_label'=>'Partita IVA / Codice Fiscale'],
        'GR'=>['code'=>'mydata_gr','system'=>'myDATA','authority'=>'AADE / IAPR','category'=>'Digital reporting / e-invoicing','transport'=>'myDATA REST API / provider','tax_id_label'=>'AFM / VAT'],
        'DE'=>['code'=>'erechnung_de','system'=>'E-Rechnung (XRechnung / ZUGFeRD)','authority'=>'Federal Ministry of Finance','category'=>'Structured e-invoicing','transport'=>'EN 16931 · XRechnung / ZUGFeRD','tax_id_label'=>'USt-IdNr. / Steuernummer'],
        'GB'=>['code'=>'mtd_gb','system'=>'Making Tax Digital / UK e-invoicing profile','authority'=>'HMRC','category'=>'Digital tax records','transport'=>'MTD-compatible software / VAT records','tax_id_label'=>'VAT number / UTR'],
        'IE'=>['code'=>'peppol_ie','system'=>'eInvoicing Ireland / Peppol','authority'=>'Office of Government Procurement / Revenue','category'=>'Public-sector e-invoicing','transport'=>'Peppol BIS Billing','tax_id_label'=>'VAT number / Tax Reference'],
        'NL'=>['code'=>'peppol_nl','system'=>'Peppol eInvoicing','authority'=>'Dutch central government / RVO','category'=>'Public-sector e-invoicing','transport'=>'Peppol / Supplier Portal','tax_id_label'=>'BTW-id / KvK'],
        'BE'=>['code'=>'peppol_be','system'=>'Structured e-invoicing / Peppol BIS','authority'=>'FPS Finance','category'=>'National e-invoicing / digital reporting','transport'=>'Peppol BIS Billing','tax_id_label'=>'VAT / enterprise number'],
        'CH'=>['code'=>'vat_ch','system'=>'Swiss VAT invoice / eBill profile','authority'=>'Federal Tax Administration (FTA)','category'=>'Tax invoice / digital records','transport'=>'Invoice / eBill where used','tax_id_label'=>'UID / MWST'],
        'AT'=>['code'=>'erechnung_at','system'=>'e-Rechnung.gv.at / ebInterface','authority'=>'Federal Ministry of Finance','category'=>'Public-sector e-invoicing','transport'=>'ebInterface / UBL / Peppol','tax_id_label'=>'UID / Steuernummer'],
        'PL'=>['code'=>'ksef_pl','system'=>'KSeF','authority'=>'Ministry of Finance','category'=>'National e-invoicing / digital reporting','transport'=>'KSeF structured invoice API','tax_id_label'=>'NIP'],
        'RO'=>['code'=>'efactura_ro','system'=>'RO e-Factura','authority'=>'ANAF / Ministry of Finance','category'=>'National e-invoicing / digital reporting','transport'=>'RO_CIUS XML / e-Factura','tax_id_label'=>'CUI / CIF'],
        'SE'=>['code'=>'peppol_se','system'=>'Peppol BIS Billing / SFTI','authority'=>'DIGG / Skatteverket','category'=>'Public-sector e-invoicing','transport'=>'Peppol BIS Billing','tax_id_label'=>'Organisationsnummer / VAT'],
        'NO'=>['code'=>'ehf_no','system'=>'EHF / Peppol BIS Billing','authority'=>'DFØ / Skatteetaten','category'=>'Public-sector e-invoicing','transport'=>'EHF / Peppol','tax_id_label'=>'Organisasjonsnummer / MVA'],
        'DK'=>['code'=>'nemhandel_dk','system'=>'NemHandel / OIOUBL','authority'=>'Danish Business Authority','category'=>'Public-sector e-invoicing','transport'=>'NemHandel · OIOUBL / Peppol','tax_id_label'=>'CVR / VAT'],
        'FI'=>['code'=>'finvoice_fi','system'=>'Finvoice / e-invoicing','authority'=>'Finnish Tax Administration / State Treasury','category'=>'Structured e-invoicing','transport'=>'Finvoice / TEAPPSXML / operators','tax_id_label'=>'Business ID / VAT'],
        'CZ'=>['code'=>'nen_cz','system'=>'NEN / ISDOC','authority'=>'Ministry of Regional Development / Financial Administration','category'=>'Public-sector e-invoicing','transport'=>'NEN · ISDOC / UBL','tax_id_label'=>'DIČ / IČO'],
        'HU'=>['code'=>'online_szamla_hu','system'=>'NAV Online Számla','authority'=>'NAV','category'=>'Real-time invoice reporting','transport'=>'Online Számla API','tax_id_label'=>'Adószám'],
        'AE'=>['code'=>'einvoice_ae','system'=>'UAE eInvoicing','authority'=>'Ministry of Finance / Federal Tax Authority','category'=>'Rollout / transition','transport'=>'Peppol · PINT AE via Accredited Service Provider','tax_id_label'=>'TRN'],
        'LB'=>['code'=>'vat_lb','system'=>'Lebanon VAT invoice profile','authority'=>'Ministry of Finance','category'=>'Tax invoice / digital records','transport'=>'Tax invoice / accounting records','tax_id_label'=>'VAT / tax registration number'],
        'SA'=>['code'=>'fatoora_sa','system'=>'FATOORA','authority'=>'ZATCA','category'=>'National e-invoicing / digital reporting','transport'=>'XML / PDF-A3 · ZATCA integration','tax_id_label'=>'VAT / TIN'],
        'AU'=>['code'=>'peppol_au','system'=>'ATO eInvoicing / Peppol','authority'=>'Australian Taxation Office','category'=>'Structured e-invoicing','transport'=>'Peppol BIS Billing','tax_id_label'=>'ABN / GST'],
        'NZ'=>['code'=>'peppol_nz','system'=>'Peppol eInvoicing','authority'=>'Inland Revenue / MBIE','category'=>'Structured e-invoicing','transport'=>'Peppol BIS Billing','tax_id_label'=>'NZBN / GST'],
        'BR'=>['code'=>'nfse_br','system'=>'NFS-e Padrão Nacional','authority'=>'Receita Federal / CGNFS-e','category'=>'National service e-invoicing','transport'=>'DPS / NFS-e National API','tax_id_label'=>'CNPJ / CPF'],
        'AR'=>['code'=>'fe_ar','system'=>'Factura Electrónica / WSFEv1','authority'=>'ARCA','category'=>'National e-invoicing / digital reporting','transport'=>'Web Services · CAE / CAEA','tax_id_label'=>'CUIT'],
        'CL'=>['code'=>'dte_cl','system'=>'DTE / Factura Electrónica','authority'=>'SII','category'=>'National e-invoicing / digital reporting','transport'=>'DTE XML · SII','tax_id_label'=>'RUT'],
        'CO'=>['code'=>'sfe_co','system'=>'Sistema de Factura Electrónica','authority'=>'DIAN','category'=>'National e-invoicing / digital reporting','transport'=>'UBL XML · DIAN validation','tax_id_label'=>'NIT'],
        'PE'=>['code'=>'see_pe','system'=>'Sistema de Emisión Electrónica (SEE)','authority'=>'SUNAT','category'=>'National e-invoicing / digital reporting','transport'=>'XML · SUNAT / OSE','tax_id_label'=>'RUC'],
        'UY'=>['code'=>'cfe_uy','system'=>'Comprobantes Fiscales Electrónicos (CFE)','authority'=>'DGI','category'=>'National e-invoicing / digital reporting','transport'=>'CFE XML · DGI','tax_id_label'=>'RUT'],
        'CR'=>['code'=>'ce_cr','system'=>'Comprobantes Electrónicos','authority'=>'Ministerio de Hacienda','category'=>'National e-invoicing / digital reporting','transport'=>'XML comprobante electrónico','tax_id_label'=>'Cédula jurídica / tributaria'],
        'PA'=>['code'=>'sfep_pa','system'=>'Sistema de Factura Electrónica de Panamá (SFEP)','authority'=>'DGI','category'=>'National e-invoicing / digital reporting','transport'=>'SFEP / PAC','tax_id_label'=>'RUC / DV'],
        'DO'=>['code'=>'ecf_do','system'=>'Comprobantes Fiscales Electrónicos (e-CF)','authority'=>'DGII','category'=>'National e-invoicing / digital reporting','transport'=>'XML e-CF / e-NCF','tax_id_label'=>'RNC / Cédula'],
        'OTHER'=>['code'=>'local_other','system'=>'Local fiscal invoicing profile','authority'=>'Local tax authority','category'=>'Tax invoice / digital records','transport'=>'Configure with local accountant / provider','tax_id_label'=>'Tax registration number'],
    ];
}

function fiscal_profile_for_country(string $countryCode): array {
    $countryCode=strtoupper(trim($countryCode));
    $profiles=fiscal_country_profiles();
    if(!isset($profiles[$countryCode])) $countryCode='OTHER';
    $profile=$profiles[$countryCode];
    $profile['country_code']=$countryCode;
    $profile['country_name']=country_options()[$countryCode]??'Other';
    return $profile;
}

function fiscal_profile_regime(string $countryCode): string {
    $profile=fiscal_profile_for_country($countryCode);
    return substr((string)$profile['code'],0,32).'_prepare';
}

function patient_identity_document_options(string $countryCode): array {
    $countryCode=valid_country_code($countryCode);
    $map=[
        'CA'=>['passport'=>'Passport','provincial_id'=>'Provincial / territorial photo ID','drivers_licence'=>'Driver’s licence','health_card'=>'Health card'],
        'MX'=>['ine'=>'INE voter ID','curp'=>'CURP','residence_card'=>'Residence card','passport'=>'Passport'],
        'US'=>['passport'=>'Passport','state_id'=>'State ID card','drivers_license'=>'Driver’s license','residence_card'=>'Permanent resident / work authorization card'],
        'ES'=>['dni'=>'DNI — Documento Nacional de Identidad','nie_tie'=>'NIE / TIE — Foreigner identity document','passport'=>'Passport'],
        'PT'=>['citizen_card'=>'Cartão de Cidadão','residence_permit'=>'Residence permit','passport'=>'Passport'],
        'FR'=>['national_id'=>'Carte nationale d’identité','residence_permit'=>'Titre de séjour','passport'=>'Passport'],
        'IT'=>['identity_card'=>'Carta d’identità','residence_permit'=>'Permesso di soggiorno','passport'=>'Passport'],
        'GR'=>['national_id'=>'National identity card','residence_permit'=>'Residence permit','passport'=>'Passport'],
        'DE'=>['personalausweis'=>'Personalausweis','residence_permit'=>'Aufenthaltstitel','passport'=>'Passport'],
        'GB'=>['passport'=>'Passport','driving_licence'=>'Driving licence','immigration_status'=>'UK immigration status / residence document'],
        'IE'=>['passport'=>'Passport','irish_residence_permit'=>'Irish Residence Permit','driving_licence'=>'Driving licence'],
        'NL'=>['identity_card'=>'Identiteitskaart','residence_document'=>'Verblijfsdocument','passport'=>'Passport'],
        'BE'=>['eid'=>'Belgian eID','residence_card'=>'Residence card','passport'=>'Passport'],
        'CH'=>['identity_card'=>'Swiss identity card','residence_permit'=>'Residence permit','passport'=>'Passport'],
        'AT'=>['identity_card'=>'Personalausweis','residence_permit'=>'Aufenthaltstitel','passport'=>'Passport'],
        'PL'=>['national_id'=>'Dowód osobisty','residence_card'=>'Karta pobytu','passport'=>'Passport'],
        'RO'=>['identity_card'=>'Carte de identitate','residence_permit'=>'Permis de ședere','passport'=>'Passport'],
        'SE'=>['national_id'=>'National ID card','residence_permit'=>'Residence permit card','passport'=>'Passport'],
        'NO'=>['national_id'=>'National ID card','residence_card'=>'Residence card','passport'=>'Passport'],
        'DK'=>['health_card'=>'Health insurance card','residence_card'=>'Residence card','drivers_licence'=>'Driving licence','passport'=>'Passport'],
        'FI'=>['identity_card'=>'Identity card','residence_permit'=>'Residence permit card','passport'=>'Passport'],
        'CZ'=>['national_id'=>'Občanský průkaz','residence_permit'=>'Residence permit','passport'=>'Passport'],
        'HU'=>['national_id'=>'Személyazonosító igazolvány','residence_permit'=>'Residence permit','passport'=>'Passport'],
        'AE'=>['emirates_id'=>'Emirates ID','residence_visa'=>'Residence visa / permit','passport'=>'Passport'],
        'LB'=>['national_id'=>'Lebanese identity card','residence_permit'=>'Residence permit','passport'=>'Passport'],
        'SA'=>['national_id'=>'National ID','iqama'=>'Iqama / residence permit','passport'=>'Passport'],
        'AU'=>['passport'=>'Passport','drivers_licence'=>'Driver licence','proof_of_age'=>'Proof of age / photo card'],
        'NZ'=>['passport'=>'Passport','drivers_licence'=>'Driver licence','kiwi_access'=>'Kiwi Access card'],
        'BR'=>['cpf'=>'CPF','rg'=>'RG / state identity card','rne_crnm'=>'CRNM / foreign resident card','passport'=>'Passport'],
        'AR'=>['dni'=>'DNI — Documento Nacional de Identidad','residence_document'=>'Residence document','passport'=>'Passport'],
        'CL'=>['cedula'=>'Cédula de identidad','residence_document'=>'Residence document','passport'=>'Passport'],
        'CO'=>['cedula'=>'Cédula de ciudadanía','cedula_extranjeria'=>'Cédula de extranjería','ppt'=>'Permiso por Protección Temporal (PPT)','passport'=>'Passport'],
        'PE'=>['dni'=>'DNI — Documento Nacional de Identidad','ce'=>'Carné de Extranjería','cpp'=>'Carné de Permiso Temporal de Permanencia (CPP)','passport'=>'Passport'],
        'UY'=>['cedula'=>'Cédula de identidad','residence_document'=>'Residence document','passport'=>'Passport'],
        'CR'=>['cedula'=>'Cédula de identidad','dimex'=>'DIMEX','passport'=>'Passport'],
        'PA'=>['cedula'=>'Cédula de identidad personal','residence_card'=>'Residence card','passport'=>'Passport'],
        'DO'=>['cedula'=>'Cédula de identidad y electoral','residence_card'=>'Residence card','passport'=>'Passport'],
        'OTHER'=>['national_id'=>'National identity document','residence_permit'=>'Residence permit','passport'=>'Passport'],
    ];
    $options=$map[$countryCode]??$map['OTHER'];
    if(!array_key_exists('passport',$options)) $options['passport']='Passport';
    return $options;
}

function patient_identity_document_label(string $countryCode,string $type): string {
    $options=patient_identity_document_options($countryCode);
    return $options[$type]??($type!==''?ucwords(str_replace('_',' ',$type)):'—');
}

function currency_options(): array {
    return [
        'CAD'=>'CAD — Canadian Dollar','MXN'=>'MXN — Mexican Peso','USD'=>'USD — US Dollar','EUR'=>'EUR — Euro','GBP'=>'GBP — Pound Sterling',
        'CHF'=>'CHF — Swiss Franc','BRL'=>'BRL — Brazilian Real','AED'=>'AED — UAE Dirham','SAR'=>'SAR — Saudi Riyal','AUD'=>'AUD — Australian Dollar',
        'NZD'=>'NZD — New Zealand Dollar','PLN'=>'PLN — Polish Złoty','RON'=>'RON — Romanian Leu','SEK'=>'SEK — Swedish Krona','NOK'=>'NOK — Norwegian Krone','DKK'=>'DKK — Danish Krone','CZK'=>'CZK — Czech Koruna','HUF'=>'HUF — Hungarian Forint'
    ];
}
function timezone_options(): array {
    return [
        'America/Montreal'=>'Montréal / Eastern Canada','America/Toronto'=>'Toronto / Eastern Canada','America/Vancouver'=>'Vancouver / Pacific Canada',
        'America/Merida'=>'Mérida / Mexico Southeast','America/Mexico_City'=>'Mexico City','America/Tijuana'=>'Tijuana','America/New_York'=>'New York / US Eastern',
        'America/Chicago'=>'Chicago / US Central','America/Denver'=>'Denver / US Mountain','America/Los_Angeles'=>'Los Angeles / US Pacific',
        'Europe/Madrid'=>'Madrid / Spain','Atlantic/Canary'=>'Canary Islands / Spain','Europe/Lisbon'=>'Lisbon / Portugal','Atlantic/Madeira'=>'Madeira / Portugal',
        'Europe/Paris'=>'Paris / France','Europe/Rome'=>'Rome / Italy','Europe/Athens'=>'Athens / Greece','Europe/Berlin'=>'Berlin / Germany',
        'Europe/London'=>'London / United Kingdom','Europe/Dublin'=>'Dublin / Ireland','Europe/Amsterdam'=>'Amsterdam / Netherlands','Europe/Brussels'=>'Brussels / Belgium',
        'Europe/Zurich'=>'Zurich / Switzerland','Europe/Vienna'=>'Vienna / Austria','Europe/Warsaw'=>'Warsaw / Poland','Europe/Bucharest'=>'Bucharest / Romania',
        'Europe/Stockholm'=>'Stockholm / Sweden','Europe/Oslo'=>'Oslo / Norway','Europe/Copenhagen'=>'Copenhagen / Denmark','Europe/Helsinki'=>'Helsinki / Finland',
        'Europe/Prague'=>'Prague / Czechia','Europe/Budapest'=>'Budapest / Hungary','Asia/Dubai'=>'Dubai / UAE','Asia/Beirut'=>'Beirut / Lebanon',
        'Asia/Riyadh'=>'Riyadh / Saudi Arabia','Australia/Sydney'=>'Sydney / Australia','Australia/Perth'=>'Perth / Australia','Pacific/Auckland'=>'Auckland / New Zealand',
        'America/Sao_Paulo'=>'São Paulo / Brazil','America/Argentina/Buenos_Aires'=>'Buenos Aires / Argentina','America/Santiago'=>'Santiago / Chile',
        'America/Bogota'=>'Bogotá / Colombia','America/Lima'=>'Lima / Peru','America/Montevideo'=>'Montevideo / Uruguay','UTC'=>'UTC'
    ];
}
function locale_options(): array {
    return ['en'=>'English','es'=>'Español','fr'=>'Français','it'=>'Italiano','el'=>'Ελληνικά','ar'=>'العربية','pt'=>'Português'];
}
function country_defaults(string $countryCode): array {
    $map=[
        'CA'=>['CAD','America/Toronto','en','Y-m-d','12','GST/HST'], 'MX'=>['MXN','America/Mexico_City','es','d/m/Y','12','IVA'],
        'US'=>['USD','America/New_York','en','m/d/Y','12','Sales tax'], 'ES'=>['EUR','Europe/Madrid','es','d/m/Y','24','IVA'],
        'PT'=>['EUR','Europe/Lisbon','pt','d/m/Y','24','IVA'], 'FR'=>['EUR','Europe/Paris','fr','d/m/Y','24','TVA'],
        'IT'=>['EUR','Europe/Rome','it','d/m/Y','24','IVA'], 'GR'=>['EUR','Europe/Athens','el','d/m/Y','24','ΦΠΑ'],
        'DE'=>['EUR','Europe/Berlin','en','d.m.Y','24','VAT'], 'GB'=>['GBP','Europe/London','en','d/m/Y','24','VAT'],
        'IE'=>['EUR','Europe/Dublin','en','d/m/Y','24','VAT'], 'NL'=>['EUR','Europe/Amsterdam','en','d-m-Y','24','BTW'],
        'BE'=>['EUR','Europe/Brussels','fr','d/m/Y','24','TVA'], 'CH'=>['CHF','Europe/Zurich','fr','d.m.Y','24','MWST/TVA'],
        'BR'=>['BRL','America/Sao_Paulo','pt','d/m/Y','24','Tax'], 'AE'=>['AED','Asia/Dubai','ar','d/m/Y','12','VAT'],
        'LB'=>['USD','Asia/Beirut','ar','d/m/Y','12','VAT'], 'AU'=>['AUD','Australia/Sydney','en','d/m/Y','12','GST'],
        'NZ'=>['NZD','Pacific/Auckland','en','d/m/Y','12','GST'],
    ];
    $d=$map[$countryCode]??['USD','UTC','en','Y-m-d','24','Tax'];
    return ['currency'=>$d[0],'timezone'=>$d[1],'locale'=>$d[2],'date_format'=>$d[3],'time_format'=>$d[4],'tax_label'=>$d[5]];
}
function valid_currency(string $currency): string {
    $currency=strtoupper(trim($currency)); return array_key_exists($currency,currency_options())?$currency:'USD';
}
function valid_country_code(string $country): string {
    $country=strtoupper(trim($country)); return array_key_exists($country,country_options())?$country:'OTHER';
}
function valid_timezone(string $timezone): string {
    $timezone=trim($timezone); return in_array($timezone,timezone_identifiers_list(),true)?$timezone:'UTC';
}
function valid_locale(string $locale): string { return array_key_exists($locale,locale_options())?$locale:'en'; }
function platform_setting(string $key,string $default=''): string {
    static $cache=[];
    if(array_key_exists($key,$cache))return $cache[$key];
    try{$q=db()->prepare('SELECT setting_value FROM saas_settings WHERE setting_key=? LIMIT 1');$q->execute([$key]);$v=$q->fetchColumn();$cache[$key]=($v===false||$v===null||$v==='')?$default:(string)$v;}
    catch(Throwable $e){$cache[$key]=$default;}
    return $cache[$key];
}
function platform_currency(): string {
    // Clinivexa SaaS plan pricing is standardized in USD. Clinic operating currencies remain per-tenant.
    return 'USD';
}
function clinic_currency(): string {
    $clinic=current_clinic();
    if($clinic)return valid_currency((string)($clinic['currency']??platform_currency()));
    return platform_currency();
}
function clinic_locale(): string {
    $clinic=current_clinic();
    if($clinic)return valid_locale((string)($clinic['locale']??current_language()));
    return valid_locale(platform_setting('default_language',current_language()));
}
function clinic_tax_label(): string { $clinic=current_clinic(); return trim((string)($clinic['tax_label']??'')) ?: 'Tax'; }
function currency_symbol(string $currency): string {
    return match(strtoupper($currency)) {
        'EUR'=>'€','GBP'=>'£','CHF'=>'CHF','MXN'=>'MX$','CAD'=>'CA$','USD'=>'US$','BRL'=>'R$','AED'=>'AED','SAR'=>'SAR',
        'AUD'=>'A$','NZD'=>'NZ$','PLN'=>'zł','RON'=>'lei','SEK'=>'kr','NOK'=>'kr','DKK'=>'kr','CZK'=>'Kč','HUF'=>'Ft', default=>strtoupper($currency)
    };
}
function locale_number_parts(?string $lang=null): array {
    $lang=$lang?:current_language();
    return in_array($lang,['es','fr','it','el','pt'],true) ? [',','.'] : ['.',','];
}
function format_money(float $value, ?string $currency=null): string {
    $currency=valid_currency($currency?:clinic_currency());
    [$decimal,$thousands]=locale_number_parts();
    $formatted=number_format($value,2,$decimal,$thousands);
    $symbol=currency_symbol($currency);
    return in_array($currency,['EUR','CHF','PLN','RON','SEK','NOK','DKK','CZK','HUF'],true) ? $formatted.' '.$symbol : $symbol.' '.$formatted;
}
function format_date_local(?string $value, bool $includeTime=false): string {
    if(!$value)return '—'; $ts=strtotime($value); if($ts===false)return (string)$value;
    $clinic=current_clinic(); $dateFmt=(string)($clinic['date_format']??'Y-m-d'); $timeFmt=(string)($clinic['time_format']??'24');
    if($includeTime)$dateFmt.=$timeFmt==='12'?' g:i A':' H:i';
    return date($dateFmt,$ts);
}
function format_time_local(?string $value): string {
    if(!$value)return '—';$ts=strtotime($value);if($ts===false)return (string)$value;
    $clinic=current_clinic();return date(($clinic['time_format']??'24')==='12'?'g:i A':'H:i',$ts);
}
function apply_clinic_timezone(): void {
    if(is_super_admin())return;
    $clinic=current_clinic();$tz=valid_timezone((string)($clinic['timezone']??'UTC'));date_default_timezone_set($tz);
}
function sale_currency(PDO $pdo,int $saleId): string {
    $q=$pdo->prepare('SELECT currency FROM sales WHERE id=?');$q->execute([$saleId]);return valid_currency((string)($q->fetchColumn()?:clinic_currency()));
}
function currency_for_sale_context(PDO $pdo, ?int $appointmentId): string {
    if($appointmentId){
        $q=$pdo->prepare('SELECT l.currency FROM appointments a LEFT JOIN locations l ON l.id=a.location_id WHERE a.id=? AND a.clinic_id=?');$q->execute([$appointmentId,clinic_id()]);
        $c=(string)($q->fetchColumn()?:'');if($c!=='')return valid_currency($c);
    }
    return clinic_currency();
}
function clinic_owns(PDO $pdo,string $table,int $id): bool {
    $allowed=['patients','professionals','services','appointments','locations','rooms','consultations','packages'];
    if($id<1||!in_array($table,$allowed,true))return false;
    $q=$pdo->prepare("SELECT 1 FROM `$table` WHERE id=? AND clinic_id=? LIMIT 1");$q->execute([$id,clinic_id()]);return (bool)$q->fetchColumn();
}
