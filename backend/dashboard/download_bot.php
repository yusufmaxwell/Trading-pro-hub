<?php

declare(strict_types=1);

require_once __DIR__ . '/../auth/_auth.php';

// Only allow GET requests.
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');

    authJsonResponse(405, [
        'success' => false,
        'message' => 'Method not allowed.'
    ]);
}

// Confirm that the member is logged in.
if (empty($_SESSION['user_id'])) {
    authJsonResponse(401, [
        'success' => false,
        'message' => 'Please log in to continue.'
    ]);
}

$userId = (int) $_SESSION['user_id'];
$botId = filter_input(INPUT_GET, 'bot_id', FILTER_VALIDATE_INT);

if (!$botId || $botId < 1) {
    authJsonResponse(422, [
        'success' => false,
        'message' => 'Invalid bot ID.'
    ]);
}

try {

    // Check the member's active subscription.
    $subscriptionQuery = $pdo->prepare(
        "SELECT sp.plan_code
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

    $subscriptionQuery->execute([$userId]);
    $subscription = $subscriptionQuery->fetch(PDO::FETCH_ASSOC);

    $allowedPlans = ['forex_bot', 'pro_bundle'];

    if (
        !$subscription ||
        !in_array($subscription['plan_code'], $allowedPlans, true)
    ) {
        authJsonResponse(403, [
            'success' => false,
            'message' => 'An active Forex Bot or Pro Bundle subscription is required.'
        ]);
    }

    // Find a bot belonging to this member only.
    $botQuery = $pdo->prepare(
        "SELECT bot_id, bot_name, file_path
         FROM forexbot_vault
         WHERE bot_id = ?
           AND user_id = ?
           AND LOWER(status) = 'active'
         LIMIT 1"
    );

    $botQuery->execute([$botId, $userId]);
    $bot = $botQuery->fetch(PDO::FETCH_ASSOC);

    if (!$bot) {
        authJsonResponse(404, [
            'success' => false,
            'message' => 'Bot not found or unavailable.'
        ]);
    }

    // Resolve the private storage directory.
    $privateDirectory = realpath(__DIR__ . '/../../private_bots');

    if ($privateDirectory === false) {
        throw new RuntimeException('Private bot directory unavailable.');
    }

    // Use only the stored filename, never a browser-supplied path.
    $storedName = basename($bot['file_path']);
    $filePath = realpath(
        $privateDirectory . DIRECTORY_SEPARATOR . $storedName
    );

    // Confirm that the resolved file remains inside private storage.
    $expectedPrefix = rtrim(
        $privateDirectory,
        DIRECTORY_SEPARATOR
    ) . DIRECTORY_SEPARATOR;

    if (
        $filePath === false ||
        !is_file($filePath) ||
        !str_starts_with($filePath, $expectedPrefix)
    ) {
        authJsonResponse(404, [
            'success' => false,
            'message' => 'Bot file is unavailable.'
        ]);
    }

    // Only permit the bot formats supported by the upload endpoint.
    $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));

    if (!in_array($extension, ['ex4', 'ex5', 'set'], true)) {
        authJsonResponse(403, [
            'success' => false,
            'message' => 'Unsupported bot file.'
        ]);
    }

    // Prepare a safe download filename.
    $downloadName = preg_replace(
        '/[^A-Za-z0-9._-]/',
        '_',
        (string) $bot['bot_name']
    );

    $downloadName = ($downloadName ?: 'forex-bot') . '.' . $extension;

    // Release the session lock before streaming the file.
    session_write_close();

    // Clear any buffered output before sending the file.
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: application/octet-stream');
    header(
        'Content-Disposition: attachment; filename="' .
        $downloadName . '"'
    );
    header('Content-Length: ' . filesize($filePath));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');

    readfile($filePath);
    exit;

} catch (Throwable $exception) {

    error_log('Bot download error: ' . $exception->getMessage());

    authJsonResponse(500, [
        'success' => false,
        'message' => 'Unable to process the bot download.'
    ]);
}
