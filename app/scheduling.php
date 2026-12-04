<?php
// Read-only appointment filtering shared by the schedule and its regression checks.
function appointment_filter_params(array $source): array {
    $text=static fn(string $key,string $default=''): string => is_scalar($source[$key]??null)?(string)$source[$key]:$default;
    $date=$text('date',date('Y-m-d'));
    $status=$text('status_filter');
    return [
        'date'=>valid_schedule_date($date)?$date:date('Y-m-d'),
        'view'=>$text('view')==='week'?'week':'day',
        'professional'=>max(0,(int)$text('professional','0')),
        'location'=>max(0,(int)$text('location','0')),
        'status_filter'=>in_array($status,['pending','confirmed','arrived','in_consultation','completed','cancelled','no_show'],true)?$status:'',
        'q'=>mb_substr(trim($text('q')),0,120),
    ];
}

function appointment_filtered_rows(PDO $pdo,array $filters): array {
    $start=$filters['view']==='week'?date('Y-m-d',strtotime('monday this week',strtotime($filters['date']))):$filters['date'];
    $end=date('Y-m-d',strtotime($start.($filters['view']==='week'?' +7 days':' +1 day')));
    $where=['a.clinic_id=?','a.starts_at>=?','a.starts_at<?'];
    $params=[clinic_id(),$start.' 00:00:00',$end.' 00:00:00'];
    foreach(['professional'=>'professional_id','location'=>'location_id','status_filter'=>'status'] as $filter=>$column) {
        if($filters[$filter]!=='' && $filters[$filter]!==0) { $where[]='a.'.$column.'=?'; $params[]=$filters[$filter]; }
    }
    if($filters['q']!=='') {
        // Escape literal LIKE metacharacters; the query remains a bound parameter.
        $term='%'.str_replace(['!','%','_'],['!!','!%','!_'],$filters['q']).'%';
        $where[]="(CONCAT(p.first_name,' ',p.last_name) LIKE ? ESCAPE '!' OR se.name LIKE ? ESCAPE '!' OR pr.name LIKE ? ESCAPE '!')";
        array_push($params,$term,$term,$term);
    }
    $sql="SELECT a.*,CONCAT(p.first_name,' ',p.last_name) patient,pr.name professional,se.name service,l.name location_name
        FROM appointments a JOIN patients p ON p.id=a.patient_id AND p.clinic_id=a.clinic_id
        JOIN professionals pr ON pr.id=a.professional_id AND pr.clinic_id=a.clinic_id
        JOIN services se ON se.id=a.service_id AND se.clinic_id=a.clinic_id
        LEFT JOIN locations l ON l.id=a.location_id AND l.clinic_id=a.clinic_id
        WHERE ".implode(' AND ',$where).' ORDER BY a.starts_at,a.id';
    $query=$pdo->prepare($sql); $query->execute($params); return $query->fetchAll();
}

