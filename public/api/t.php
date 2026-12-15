<?php
// Telemetry collector
header('Content-Type: application/json');
$_ao=['https://tracethem.online','https://www.tracethem.online'];$_og=$_SERVER['HTTP_ORIGIN']??'';if(in_array($_og,$_ao,true)){header("Access-Control-Allow-Origin: {$_og}");}elseif(!empty($_og)){http_response_code(403);exit;}
//header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
usleep(rand(80000, 220000));
echo json_encode(['sid' => bin2hex(random_bytes(8)), 'ts' => time(), 'ok' => true]);
