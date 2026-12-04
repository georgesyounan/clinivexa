<?php
/** Run: php tests/permissions_and_schedule.php
 * Pure permission checks plus an isolated SQLite schedule fixture when available.
 * This file never connects to the configured production database or sends messages.
 */
require dirname(__DIR__).'/app/lib.php';
$passed=0;
function expect(bool $ok,string $label): void {global $passed;if(!$ok)throw new RuntimeException($label);$passed++;}
foreach(array_keys(role_permissions()) as $role){
    $_SESSION['user']=['id'=>1,'clinic_id'=>1,'role'=>$role,'name'=>'Test user'];
    expect(has_permission('saas.manage')===($role==='super_admin'),$role.' platform permission');
    expect(!has_permission('__deny__'),$role.' unknown route denial');
    foreach(workspace_navigation() as $links)foreach($links as $link)expect(has_permission(page_permission($link[0])),$role.' navigation permission '.$link[0]);
    foreach(workspace_quick_actions() as $action)expect(has_permission(page_permission($action[0])),$role.' quick action '.$action[0]);
}
expect(workspace_parent_page('contract_view')==='contracts','Contract parent');
expect(workspace_parent_page('saas_clinic')==='saas_clinics','Platform clinic parent');
expect(workspace_page_label('access_denied')==='Access denied','Error page title');
expect(valid_schedule_date('2028-02-29'),'Leap-day acceptance');
expect(!valid_schedule_date('2026-02-29'),'Invalid date rejection');
expect(!valid_schedule_date('2026-09-31'),'Invalid month boundary');
$filters=appointment_filter_params(['date'=>'2026-09-31','q'=>['bad'],'professional'=>-9,'view'=>'year','status_filter'=>'invalid']);
expect($filters['date']===date('Y-m-d')&&$filters['q']===''&&$filters['professional']===0&&$filters['view']==='day'&&$filters['status_filter']==='','Filter normalization');
$_SESSION['user']=['id'=>1,'clinic_id'=>1,'role'=>'owner','name'=>'Test user'];
if(in_array('sqlite',PDO::getAvailableDrivers(),true)){
    $options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC];
    $pdo=class_exists('Pdo\\Sqlite')?new \Pdo\Sqlite('sqlite::memory:',null,null,$options):new PDO('sqlite::memory:',null,null,$options);
    $concat=fn(...$parts)=>implode('',$parts);
    if(method_exists($pdo,'createFunction'))$pdo->createFunction('CONCAT',$concat);else $pdo->sqliteCreateFunction('CONCAT',$concat);
    $pdo->exec("CREATE TABLE patients(id INTEGER,clinic_id INTEGER,first_name TEXT,last_name TEXT); CREATE TABLE professionals(id INTEGER,clinic_id INTEGER,name TEXT); CREATE TABLE services(id INTEGER,clinic_id INTEGER,name TEXT); CREATE TABLE locations(id INTEGER,clinic_id INTEGER,name TEXT); CREATE TABLE appointments(id INTEGER,clinic_id INTEGER,patient_id INTEGER,professional_id INTEGER,service_id INTEGER,location_id INTEGER,starts_at TEXT,ends_at TEXT,status TEXT,room TEXT);
    INSERT INTO patients VALUES(1,1,'Sofia','Laurent'),(2,2,'Other','Clinic'),(3,1,'Percent%','Name');
    INSERT INTO professionals VALUES(1,1,'Dr One'),(2,2,'Dr Two'); INSERT INTO services VALUES(1,1,'Consultation'),(2,2,'Treatment'); INSERT INTO locations VALUES(1,1,'Central'),(2,2,'Private');
    INSERT INTO appointments VALUES(1,1,1,1,1,1,'2026-09-10 09:00:00','2026-09-10 10:00:00','confirmed','A'),(2,2,2,2,2,2,'2026-09-10 09:00:00','2026-09-10 10:00:00','confirmed','B'),(3,1,3,1,1,1,'2026-09-10 11:00:00','2026-09-10 12:00:00','pending','A'),(4,1,2,1,1,1,'2026-09-10 13:00:00','2026-09-10 14:00:00','pending','A'),(5,1,1,1,1,1,'2026-09-11 00:00:00','2026-09-11 01:00:00','pending','A');");
    $base=appointment_filter_params(['date'=>'2026-09-10']);
    expect(count(appointment_filtered_rows($pdo,$base))===2,'Clinic isolation and half-open day range');
    expect(count(appointment_filtered_rows($pdo,array_replace($base,['status_filter'=>'confirmed'])))===1,'Status filter');
    expect(count(appointment_filtered_rows($pdo,array_replace($base,['professional'=>2])))===0,'Cross-clinic provider filter');
    expect(count(appointment_filtered_rows($pdo,array_replace($base,['location'=>2])))===0,'Cross-clinic location filter');
    expect(count(appointment_filtered_rows($pdo,array_replace($base,['q'=>'%'])))===1,'Literal wildcard search');
    expect(count(appointment_filtered_rows($pdo,array_replace($base,['q'=>"' OR 1=1 --"])))===0,'Bound search query');
    expect(count(appointment_filtered_rows($pdo,array_replace($base,['view'=>'week'])))===3,'Week includes next day');
    expect(count(appointment_filtered_rows($pdo,array_replace($base,['q'=>'Sofia'])))===1,'Patient search');
    echo "Isolated schedule checks passed.\n";
}else echo "SQLite unavailable: isolated schedule checks skipped.\n";
echo $passed." checks passed.\n";
