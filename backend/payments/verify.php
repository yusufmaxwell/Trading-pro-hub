<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth/_auth.php';
require_once __DIR__ . '/payment-service.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');

    authJsonResponse(405, [
        'success' => false,
        'message' => 'Method not allowed.'
    ]);
}

if (empty($_SESSION['user_id'])) {
    authJsonResponse(401, [
        'success' => false,
        'message' => 'Please log in to continue.'
    ]);
}

$userId = (int) $_SESSION['user_id'];

$reference = trim($_GET['reference'] ?? '');

if (
    $reference === '' ||
    strlen($reference) > 100 ||
    !preg_match('/^[A-Za-z0-9.=_-]+$/', $reference)
) {
    authJsonResponse(422, [
        'success' => false,
        'message' => 'Invalid payment reference.'
    ]);
}

try {
    // Load Paystack configuration.
    $paystack = require __DIR__ . '/../../config/paystack.php';

    // Confirm this payment belongs to the logged-in customer.
    $statement = $pdo->prepare(
        "SELECT id, reference, amount, currency, status
         FROM payment_records
         WHERE reference = ?
           AND user_id = ?
         LIMIT 1"
    );

    $statement->execute([$reference, $userId]);

    $payment = $statement->fetch(PDO::FETCH_ASSOC);

    if (!$payment) {
        authJsonResponse(404, [
            'success' => false,
            'message' => 'Payment record not found.'
        ]);
    }

    // Avoid unnecessary verification of already completed payments.
    if (strtolower($payment['status']) === 'success') {
        authJsonResponse(200, [
            'success' => true,
            'message' => 'Payment has already been confirmed.'
        ]);
    }

    if (strtolower($payment['status']) !== 'pending') {
        authJsonResponse(409, [
            'success' => false,
            'message' => 'This payment cannot be verified.'
        ]);
    }

    // Verify directly with Paystack.
    $verifyUrl = rtrim($paystack['base_url'], '/')
        . '/transaction/verify/'
        . rawurlencode($reference);

    $ch = curl_init($verifyUrl);

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPGET => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $paystack['secret_key'],
            'Accept: application/json'
        ],
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30
    ]);

    $response = curl_exec($ch);
    $curlError = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

    curl_close($ch);

    if (
        $response === false ||
        $curlError !== '' ||
        $httpCode < 200 ||
        $httpCode >= 300
    ) {
        error_log('Paystack verification error: ' . $curlError);

        authJsonResponse(502, [
            'success' => false,
            'message' => 'Unable to verify payment right now.'
        ]);
    }

    $result = json_decode($response, true);

    if (
        !is_array($result) ||
        empty($result['status']) ||
        !isset($result['data']) ||
        !is_array($result['data'])
    ) {
        authJsonResponse(502, [
            'success' => false,
            'message' => 'Invalid response from payment provider.'
        ]);
    }

    $transaction = $result['data'];

    // Check payment status before activating subscription.
    if (($transaction['status'] ?? '') !== 'success') {
        authJsonResponse(200, [
            'success' => false,
            'message' => 'Payment has not been completed.',
            'payment_status' => $transaction['status'] ?? 'unknown'
        ]);
    }

    // Activate subscription using the verified transaction.
    $activation = activateVerifiedPayment(
        $pdo,
        $transaction
    );

    authJsonResponse(200, [
        'success' => true,
        'message' => 'Payment successfully verified.',
        'subscription_id' => $activation['subscription_id'],
        'already_processed' => $activation['already_processed']
    ]);

} catch (Throwable $exception) {

    error_log(
        'Payment verification error: ' . $exception->getMessage()
    );

    authJsonResponse(500, [
        'success' => false,
        'message' => 'An error occurred while verifying payment.'
    ]);
}
