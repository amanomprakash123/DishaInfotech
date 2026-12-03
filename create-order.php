<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$cfg = require __DIR__ . '/config.php';

function fail($m) { echo json_encode(['success' => false, 'message' => $m]); exit; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') fail('Invalid request.');

$plan = $_POST['plan'] ?? '';
if (!isset($cfg['plans'][$plan])) fail('Please select a valid program.');

$payload = json_encode([
    'amount'          => $cfg['plans'][$plan]['amount'],
    'currency'        => 'INR',
    'receipt'         => 'INT' . date('ymdHis') . random_int(100, 999),
    'payment_capture' => 1,
    'notes'           => ['plan' => $plan, 'program' => $cfg['plans'][$plan]['name']],
]);

$ch = curl_init('https://api.razorpay.com/v1/orders');
curl_setopt_array($ch, [
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => $payload,
    CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
    CURLOPT_USERPWD        => $cfg['razorpay_key_id'] . ':' . $cfg['razorpay_key_secret'],
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 25,
]);
$res = json_decode(curl_exec($ch), true);
curl_close($ch);

if (empty($res['id'])) fail('Unable to start payment right now. Please try again in a moment.');

echo json_encode([
    'success'  => true,
    'key'      => $cfg['razorpay_key_id'],
    'order_id' => $res['id'],
    'amount'   => $res['amount'],
]);
