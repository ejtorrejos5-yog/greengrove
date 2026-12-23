<?php
// Lightweight keep-alive health check endpoint (no DB hit)
header('Content-Type: application/json');
header('Cache-Control: no-store');
http_response_code(200);
echo json_encode(['status' => 'ok', 'app' => 'greengrove']);
