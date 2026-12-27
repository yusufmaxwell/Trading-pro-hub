<?php

require_once __DIR__ . '/../auth/_auth.php';

header('Content-Type: application/json');

// Require login
if (empty($_SESSION['user_id'])) {
    authJsonResponse(401, [
        'success' => false,
        'message' => 'Please log in to continue.'
    ]);
}

$userId = (int) $_SESSION['user_id'];

try {

    // Get the user's active subscription
    $stmt = $pdo->prepare(
        "SELECT
            ms.subscription_id,
            ms.start_date,
            ms.end_date,
            ms.status AS subscription_status,
            sp.plan_id,
            sp.plan_code,
            sp.plan_name,
            sp.price_ksh,
            sp.duration_days
         FROM member_subscription ms
         INNER JOIN subscription_plan sp
            ON ms.plan_id = sp.plan_id
         WHERE ms.user_id = ?
           AND LOWER(ms.status) = 'active'
           AND LOWER(sp.status) = 'active'
           AND ms.start_date <= NOW()
           AND ms.end_date >= NOW()
         ORDER BY ms.end_date DESC
         LIMIT 1"
    );

    $stmt->execute([$userId]);
    $subscription = $stmt->fetch(PDO::FETCH_ASSOC);

    // Determine subscription access
    $hasSubscription = !empty($subscription);

    $planCode = $subscription['plan_code'] ?? '';

    $access = [
        'signals' => in_array(
            $planCode,
            ['signals_only', 'pro_bundle'],
            true
        ),
        'bots' => in_array(
            $planCode,
            ['forex_bot', 'pro_bundle'],
            true
        ),
        'community' => in_array(
            $planCode,
            ['pro_bundle'],
            true
        ),
        'mentorship' => $planCode === 'mentorship'
    ];

    // Prepare signals
    $signals = [];

    if ($access['signals']) {

        $stmt = $pdo->prepare(
            "SELECT
                id,
                market,
                trading_pair,
                direction,
                entry_price,
                stop_loss,
                take_profit,
                status,
                notes,
                created_at
             FROM trading_signal
             ORDER BY created_at DESC
             LIMIT 50"
        );

        $stmt->execute([$userId]);
        $signals = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Prepare available bots
    $bots = [];

    if ($access['bots']) {

        $stmt = $pdo->prepare(
            "SELECT
                bot_id,
                bot_name,
                description,
                platform,
                version,
                created_at
             FROM forexbot_vault
             WHERE LOWER(status) = 'active'
             ORDER BY created_at DESC"
        );

        $stmt->execute([$userId]);
        $bots = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Send dashboard data
    authJsonResponse(200, [
        'success' => true,

        'subscription' => $subscription ?: null,

        'access' => $access,

        'signals' => $signals,

        'bots' => $bots
    ]);

} catch (PDOException $e) {

    error_log('Dashboard API error: ' . $e->getMessage());

    authJsonResponse(500, [
        'success' => false,
        'message' => 'Unable to load dashboard information.'
    ]);
}
