<?php
// Lightweight keep-alive / wake-up health check endpoint (no DB hit)
header('Content-Type: application/json');
header('Cache-Control: no-store');
header('Access-Control-Allow-Origin: *');
http_response_code(200);
echo json_encode(['status' => 'ok', 'app' => 'greengrove']);
