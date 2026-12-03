<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$cfg = require __DIR__ . '/config.php';

function out($ok, $msg = '', $extra = []) { echo json_encode(array_merge(['success' => $ok, 'message' => $msg], $extra)); exit; }
function clean($v, $max = 300) { return mb_substr(trim(strip_tags((string)$v)), 0, $max); }
function h($v) { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

function rzp($path, $cfg) {
    $ch = curl_init('https://api.razorpay.com/v1/' . $path);
    curl_setopt_array($ch, [
        CURLOPT_USERPWD        => $cfg['razorpay_key_id'] . ':' . $cfg['razorpay_key_secret'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 25,
    ]);
    $r = json_decode(curl_exec($ch), true);
    curl_close($ch);
    return is_array($r) ? $r : [];
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(false, 'Invalid request.');
if (!empty($_POST['website'])) out(true, '', ['reference' => 'DIS-PENDING']);

$f = [];
foreach (['full_name', 'email', 'mobile', 'location', 'qualification', 'institution', 'passing_year', 'experience', 'availability', 'linkedin'] as $k) $f[$k] = clean($_POST[$k] ?? '');
$f['statement'] = clean($_POST['statement'] ?? '', 600);
$skills = array_map('clean', (array)($_POST['skills'] ?? []));
$f['skills'] = $skills ? implode(', ', $skills) : 'Not specified';

$digits = preg_replace('/\D/', '', $f['mobile']);
if ($f['full_name'] === '' || !filter_var($f['email'], FILTER_VALIDATE_EMAIL) || !(strlen($digits) === 10 || (strlen($digits) === 12 && strpos($digits, '91') === 0))
    || $f['location'] === '' || $f['qualification'] === '' || $f['institution'] === '' || !preg_match('/^\d{4}$/', $f['passing_year'])
    || $f['experience'] === '' || $f['availability'] === '' || ($f['linkedin'] !== '' && !preg_match('#^https?://#i', $f['linkedin'])))
    out(false, 'Please check your details and try again.');

$pid = clean($_POST['razorpay_payment_id'] ?? '', 60);
$oid = clean($_POST['razorpay_order_id'] ?? '', 60);
$sig = clean($_POST['razorpay_signature'] ?? '', 200);
if (!$pid || !$oid || !$sig) out(false, 'Payment details are missing.');

$expected = hash_hmac('sha256', $oid . '|' . $pid, $cfg['razorpay_key_secret']);
if (!hash_equals($expected, $sig)) out(false, 'Payment could not be verified.');

$order = rzp('orders/' . rawurlencode($oid), $cfg);
$planKey = $order['notes']['plan'] ?? '';
if (!isset($cfg['plans'][$planKey]) || ($order['status'] ?? '') !== 'paid' || (int)($order['amount_paid'] ?? 0) < $cfg['plans'][$planKey]['amount'])
    out(false, 'Payment is not confirmed yet.');
$plan = $cfg['plans'][$planKey];

$pay = rzp('payments/' . rawurlencode($pid), $cfg);
$method = strtoupper($pay['method'] ?? '');

$logFile = __DIR__ . '/registrations-log.php';
if (!is_file($logFile)) file_put_contents($logFile, "<?php http_response_code(403); exit; ?>\n");
$logged = file_get_contents($logFile);
$ref = 'DIS-' . date('ymd') . '-' . strtoupper(substr($pid, -6));
if (strpos($logged, $pid) !== false) out(true, 'Already registered.', ['reference' => $ref]);
file_put_contents($logFile, date('c') . "\t" . $pid . "\t" . $oid . "\t" . $f['email'] . "\t" . $ref . "\n", FILE_APPEND | LOCK_EX);

function layout($title, $body) {
    return '<div style="background:#f4f6fa;padding:26px 10px;font-family:Segoe UI,Arial,sans-serif;color:#2b3445">
<table align="center" width="100%" cellpadding="0" cellspacing="0" style="max-width:620px;background:#ffffff;border:1px solid #d9dee8;border-radius:6px">
<tr><td style="background:#14213d;padding:24px 30px;border-radius:6px 6px 0 0"><div style="color:#ffffff;font-size:20px;font-weight:700">Disha Infotech <span style="font-weight:400;color:#aebbd6">Solutions</span></div><div style="color:#aebbd6;font-size:12px;margin-top:3px;letter-spacing:.06em;text-transform:uppercase">Disha Infotech Academy</div></td></tr>
<tr><td style="padding:30px"><h2 style="margin:0 0 16px;font-size:20px;color:#14213d;font-weight:600">' . $title . '</h2>' . $body . '</td></tr>
<tr><td style="padding:18px 30px;border-top:1px solid #d9dee8;font-size:12px;color:#667085;line-height:1.7">Disha Infotech Solutions, Ramna Maruti Mandir Road, Pawansut Nagar, Nagpur - 440009<br>Email: dishainfotech.nagpur@gmail.com | Phone: +91 94225 90166 | <a href="https://dishainfotech.solutions" style="color:#1d4ed8">dishainfotech.solutions</a></td></tr>
</table></div>';
}

function table($rows) {
    $t = '<table width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #d9dee8;border-collapse:collapse;font-size:14px;margin:6px 0 4px">';
    foreach ($rows as $k => $v) $t .= '<tr><td style="padding:10px 14px;border-bottom:1px solid #e6e9f0;color:#667085;width:38%;background:#f9fafc">' . h($k) . '</td><td style="padding:10px 14px;border-bottom:1px solid #e6e9f0;color:#14213d;font-weight:600">' . nl2br(h($v)) . '</td></tr>';
    return $t . '</table>';
}

function mailer($to, $subject, $html, $from, $reply) {
    $headers = "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\nFrom: Disha Infotech Solutions <$from>\r\nReply-To: $reply\r\n";
    return mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $html, $headers, '-f' . $from);
}

$when = date('d M Y, h:i A') . ' IST';

$admin = layout('New Internship Registration',
    '<p style="margin:0 0 14px;font-size:14px">A new registration has been received and the fee has been paid successfully.</p>'
    . '<h3 style="font-size:15px;color:#14213d;margin:18px 0 6px">Applicant Details</h3>'
    . table([
        'Reference No.' => $ref, 'Full Name' => $f['full_name'], 'Email' => $f['email'], 'Mobile' => $f['mobile'], 'Location' => $f['location'],
        'Qualification' => $f['qualification'], 'College / University' => $f['institution'], 'Year of Passing' => $f['passing_year'],
        'Experience' => $f['experience'], 'Technical Skills' => $f['skills'], 'Availability' => $f['availability'],
        'LinkedIn' => $f['linkedin'] !== '' ? $f['linkedin'] : 'Not provided', 'Statement' => $f['statement'] !== '' ? $f['statement'] : 'Not provided',
    ])
    . '<h3 style="font-size:15px;color:#14213d;margin:22px 0 6px">Payment Details</h3>'
    . table([
        'Program' => $plan['name'], 'Amount Paid' => $plan['label'], 'Payment ID' => $pid, 'Order ID' => $oid,
        'Payment Method' => $method !== '' ? $method : 'Online', 'Status' => 'Paid and verified', 'Received On' => $when,
    ]));

$user = layout('Registration Confirmed',
    '<p style="margin:0 0 12px;font-size:15px;line-height:1.7">Dear ' . h($f['full_name']) . ',</p>'
    . '<p style="margin:0 0 14px;font-size:15px;line-height:1.7">Thank you for registering for the <b>Business Analyst Internship</b> at Disha Infotech Solutions. We have received your registration and your payment has been confirmed.</p>'
    . table(['Reference No.' => $ref, 'Program' => $plan['name'], 'Amount Paid' => $plan['label'], 'Payment ID' => $pid, 'Date' => $when])
    . '<h3 style="font-size:15px;color:#14213d;margin:22px 0 8px">What happens next</h3>'
    . '<ol style="margin:0;padding-left:20px;font-size:14px;line-height:1.9"><li>Our team will review your registration within 1-2 working days.</li><li>We will contact you on your registered email and mobile number with onboarding details.</li><li>Please keep this email and your reference number for future correspondence.</li></ol>'
    . '<p style="margin:18px 0 0;font-size:12.5px;color:#667085;line-height:1.6">Stipend of Rs. 3,000, where applicable, is subject to the internship terms and conditions. For refund and cancellation, please refer to the policy on our website.</p>'
    . '<p style="margin:22px 0 0;font-size:15px;line-height:1.7">Warm regards,<br><b>Team Disha Infotech Academy</b></p>');

mailer($cfg['admin_email'], 'New Internship Registration - ' . $f['full_name'] . ' (' . $plan['name'] . ') - ' . $ref, $admin, $cfg['from_email'], $f['email']);
mailer($f['email'], 'Registration Confirmed - Business Analyst Internship (' . $ref . ')', $user, $cfg['from_email'], $cfg['admin_email']);

out(true, 'Registered.', ['reference' => $ref]);
