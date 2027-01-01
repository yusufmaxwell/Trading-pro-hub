<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth/_auth.php';

header('Content-Type: application/json; charset=utf-8');

// Only allow POST requests.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST');

    authJsonResponse(405, [
        'success' => false,
        'message' => 'Method not allowed.'
    ]);
}

// Require an authenticated customer.
if (empty($_SESSION['user_id'])) {
    authJsonResponse(401, [
        'success' => false,
        'message' => 'Please log in to continue.'
    ]);
}

// Verify CSRF token.
if (!verifyCsrf()) {
    authJsonResponse(403, [
        'success' => false,
        'message' => 'Invalid or expired security token.'
    ]);
}

$userId = (int) $_SESSION['user_id'];
$planCode = trim($_POST['plan_code'] ?? '');

if ($planCode === '') {
    authJsonResponse(422, [
        'success' => false,
        'message' => 'Please select a subscription plan.'
    ]);
}

try {
    // Load Paystack configuration.
    $paystack = require __DIR__ . '/../../config/paystack.php';

    // Retrieve customer details.
    $userStatement = $pdo->prepare(
        "SELECT user_id, full_name, email, status
         FROM users
         WHERE user_id = ?
         LIMIT 1"
    );

    $userStatement->execute([$userId]);
    $user = $userStatement->fetch(PDO::FETCH_ASSOC);

    if (!$user || strtolower($user['status']) !== 'active') {
        authJsonResponse(403, [
            'success' => false,
            'message' => 'Your account is not active.'
        ]);
    }

    // Retrieve the selected plan from the database.
    // Never trust a price supplied by the browser.
    $planStatement = $pdo->prepare(
        "SELECT plan_id, plan_code, plan_name,
                price_ksh, duration_days
         FROM subscription_plan
         WHERE plan_code = ?
           AND LOWER(status) = 'active'
         LIMIT 1"
    );

    $planStatement->execute([$planCode]);
    $plan = $planStatement->fetch(PDO::FETCH_ASSOC);

    if (!$plan) {
        authJsonResponse(404, [
            'success' => false,
            'message' => 'Selected subscription plan was not found.'
        ]);
    }

    $amountKsh = (int) $plan['price_ksh'];
    $durationDays = (int) $plan['duration_days'];

    if ($amountKsh <= 0 || $durationDays <= 0) {
        authJsonResponse(422, [
            'success' => false,
            'message' => 'The selected plan has invalid pricing or duration.'
        ]);
    }

    // Generate a unique Paystack reference.
    $reference = 'TPH-' . bin2hex(random_bytes(16));

    // Create pending subscription and payment records.
    $pdo->beginTransaction();

    $subscriptionStatement = $pdo->prepare(
        "INSERT INTO member_subscription
            (user_id, plan_id, start_date, end_date, status)
         VALUES (?, ?, NULL, NULL, 'pending')"
    );

    $subscriptionStatement->execute([
        $userId,
        $plan['plan_id']
    ]);

    $subscriptionId = (int) $pdo->lastInsertId();

    $paymentStatement = $pdo->prepare(
        "INSERT INTO payment_records
            (user_id, subscription_id, reference, amount,
             currency, payment_method, status, paid_at)
         VALUES (?, ?, ?, ?, 'KES', 'paystack', 'pending', NULL)"
    );

    $paymentStatement->execute([
        $userId,
        $subscriptionId,
        $reference,
        $amountKsh
    ]);

    $pdo->commit();

    // Initialize transaction with Paystack.
    $payload = [
        'email' => $user['email'],
        'amount' => $amountKsh * 100,
        'currency' => 'KES',
        'reference' => $reference,
        'callback_url' => 'http://localhost/Trading-pro-hub/payment-callback.php',
        'metadata' => [
            'user_id' => $userId,
            'subscription_id' => $subscriptionId,
            'plan_code' => $plan['plan_code']
        ]
    ];

    $ch = curl_init(
        rtrim($paystack['base_url'], '/') . '/transaction/initialize'
    );

    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POSTFIELDS => json_encode($payload),
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $paystack['secret_key'],
            'Content-Type: application/json',
            'Accept: application/json'
        ],
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30
    ]);

    $response = curl_exec($ch);
    $curlError = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

    curl_close($ch);

    $paystackResponse = is_string($response)
        ? json_decode($response, true)
        : null;

    if (
        $curlError !== '' ||
        $httpCode < 200 ||
        $httpCode >= 300 ||
        empty($paystackResponse['status']) ||
        empty($paystackResponse['data']['authorization_url'])
    ) {
        // Mark unsuccessful initialization.
        $pdo->beginTransaction();

        $pdo->prepare(
            "UPDATE payment_records
             SET status = 'failed'
             WHERE reference = ? AND status = 'pending'"
        )->execute([$reference]);

        $pdo->prepare(
            "UPDATE member_subscription
             SET status = 'cancelled'
             WHERE subscription_id = ? AND status = 'pending'"
        )->execute([$subscriptionId]);

        $pdo->commit();

        error_log(
            'Paystack initialization failed. HTTP: ' . $httpCode .
            ' Error: ' . $curlError .
            ' Response: ' . (string) $response
        );

        authJsonResponse(502, [
            'success' => false,
            'message' => 'Unable to initialize payment. Please try again.'
        ]);
    }

    // Return Checkout URL to the frontend.
    authJsonResponse(200, [
        'success' => true,
        'message' => 'Payment initialized successfully.',
        'authorization_url' =>
            $paystackResponse['data']['authorization_url'],
        'reference' => $reference,
        'plan' => $plan['plan_name'],
        'amount' => $amountKsh,
        'currency' => 'KES'
    ]);

} catch (Throwable $exception) {

    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log(
        'Payment initialization error: ' . $exception->getMessage()
    );

    authJsonResponse(500, [
        'success' => false,
        'message' => 'An unexpected payment error occurred.'
    ]);
}
