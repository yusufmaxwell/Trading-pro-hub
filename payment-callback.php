<?php
declare(strict_types=1);

require_once __DIR__ . '/config/csrf.php';

if (empty($_SESSION['user_id'])) {
    header('Location: login.php?error=login_required');
    exit;
}

$reference = trim($_GET['reference'] ?? '');

if (
    $reference === '' ||
    strlen($reference) > 100 ||
    !preg_match('/^[A-Za-z0-9.=_-]+$/', $reference)
) {
    header('Location: dashboard.php?payment=invalid');
    exit;
}

// Verify through our existing server-side endpoint.
$verificationUrl = 'http://' . $_SERVER['HTTP_HOST']
    . '/Trading-pro-hub/backend/payments/verify.php?reference='
    . rawurlencode($reference);

$ch = curl_init($verificationUrl);

curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_HTTPGET => true,
    CURLOPT_COOKIE => session_name() . '=' . session_id(),
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_TIMEOUT => 35
]);

$response = curl_exec($ch);
$httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

curl_close($ch);

$result = is_string($response)
    ? json_decode($response, true)
    : null;

if (
    $httpCode === 200 &&
    is_array($result) &&
    !empty($result['success'])
) {
    header('Location: dashboard.php?payment=success');
    exit;
}

header('Location: dashboard.php?payment=pending');
exit;
