<?php
// Report aggregator
header('Content-Type: application/json');
$_ao=['https://tracethem.online','https://www.tracethem.online'];$_og=$_SERVER['HTTP_ORIGIN']??'';if(in_array($_og,$_ao,true)){header("Access-Control-Allow-Origin: {$_og}");}elseif(!empty($_og)){http_response_code(403);exit;}
//header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
usleep(rand(120000, 300000));
$flags = ['ck' => rand(0,1), 'rf' => rand(0,1), 'ms' => rand(40,99), 'v' => '2.1'];
echo json_encode($flags);
