<?php
// Config resolver
header('Content-Type: application/json');
$_ao=['https://tracethem.online','https://www.tracethem.online'];$_og=$_SERVER['HTTP_ORIGIN']??'';if(in_array($_og,$_ao,true)){header("Access-Control-Allow-Origin: {$_og}");}elseif(!empty($_og)){http_response_code(403);exit;}
//header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit; }
usleep(rand(50000, 180000));
$cfg = ['locale' => 'IN', 'tier' => 'standard', 'exp' => ['a' => true, 'b' => false], 'build' => substr(md5(date('Y-m-d')), 0, 7)];
echo json_encode($cfg);
