<?php

declare(strict_types=1);

require_once __DIR__ . '/../auth/_auth.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');

    authJsonResponse(405, [
        'success' => false,
        'message' => 'Method not allowed.'
    ]);
}

try {

    $statement = $pdo->prepare(
        "SELECT
            plan_id,
            plan_code,
            plan_name,
            price_ksh,
            price_usd,
            duration_days,
            description
         FROM subscription_plan
         WHERE LOWER(status) = 'active'
         ORDER BY plan_id ASC"
    );

    $statement->execute();

    $plans = $statement->fetchAll(PDO::FETCH_ASSOC);

    authJsonResponse(200, [
        'success' => true,
        'count' => count($plans),
        'plans' => $plans
    ]);

} catch (PDOException $exception) {

    error_log('Subscription plans API error: ' . $exception->getMessage());

    authJsonResponse(500, [
        'success' => false,
        'message' => 'Unable to retrieve subscription plans.'
    ]);
}
