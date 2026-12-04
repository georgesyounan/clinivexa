<?php
/** Run: php tests/pricing-savings.php. No database or external services needed. */
require dirname(__DIR__).'/app/interface.php';
$passed=0;
$cases=[
    [59,590,118.0,16.7,true],
    [119,1190,238.0,16.7,true],
    [249,2490,498.0,16.7,true],
    [7.99,79.90,15.98,16.7,true],
    [59,600,108.0,15.3,false],
    [59,590.01,117.99,16.7,false],
];
foreach($cases as [$monthly,$annual,$amount,$percent,$twoMonths]) {
    $actual=annual_plan_savings($monthly,$annual);
    if (!$actual || abs($actual['amount']-$amount)>0.00001 || $actual['percent']!==$percent || $actual['two_months_free']!==$twoMonths) {
        throw new RuntimeException('Incorrect savings for monthly '.$monthly.' / annual '.$annual);
    }
    $passed++;
}
foreach([[59,708],[59,800],[59,0],[0,590],[-59,590],[59,-590],[NAN,590],[59,INF]] as [$monthly,$annual]) {
    if (annual_plan_savings($monthly,$annual)!==null) throw new RuntimeException('Savings offered without an available discounted annual plan.');
    $passed++;
}
echo $passed." pricing-savings cases passed.\n";
