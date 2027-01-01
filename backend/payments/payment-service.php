<?php
declare(strict_types=1);

/**
 * Activate a subscription after Paystack confirms payment.
 *
 * The caller must provide a verified Paystack transaction.
 */
function activateVerifiedPayment(
    PDO $pdo,
    array $transaction
): array {

    $reference = trim((string) ($transaction['reference'] ?? ''));

    if ($reference === '') {
        throw new RuntimeException('Missing payment reference.');
    }

    // Lock the payment row to prevent concurrent duplicate processing.
    $pdo->beginTransaction();

    try {
        $statement = $pdo->prepare(
            "SELECT
                pr.id,
                pr.user_id,
                pr.subscription_id,
                pr.reference,
                pr.amount,
                pr.currency,
                pr.status AS payment_status,
                ms.status AS subscription_status,
                sp.duration_days
             FROM payment_records pr
             INNER JOIN member_subscription ms
                ON ms.subscription_id = pr.subscription_id
             INNER JOIN subscription_plan sp
                ON sp.plan_id = ms.plan_id
             WHERE pr.reference = ?
             LIMIT 1
             FOR UPDATE"
        );

        $statement->execute([$reference]);
        $payment = $statement->fetch(PDO::FETCH_ASSOC);

        if (!$payment) {
            throw new RuntimeException('Payment record not found.');
        }

        // Confirm the verified transaction matches our database.
        $expectedAmount = (int) $payment['amount'] * 100;

        if (
            ($transaction['status'] ?? '') !== 'success' ||
            ($transaction['reference'] ?? '') !== $payment['reference'] ||
            (int) ($transaction['amount'] ?? 0) !== $expectedAmount ||
            strtoupper((string) ($transaction['currency'] ?? '')) !==
                strtoupper($payment['currency'])
        ) {
            throw new RuntimeException(
                'Paystack transaction details do not match our records.'
            );
        }

        // Do not activate the same payment twice.
        if (strtolower($payment['payment_status']) === 'success') {

            if (strtolower($payment['subscription_status']) !== 'active') {
                throw new RuntimeException(
                    'Payment is successful but subscription state is inconsistent.'
                );
            }

            $pdo->commit();

            return [
                'success' => true,
                'already_processed' => true,
                'subscription_id' => (int) $payment['subscription_id']
            ];
        }

        // Only pending payments can be activated.
        if (strtolower($payment['payment_status']) !== 'pending') {
            throw new RuntimeException(
                'This payment is not eligible for activation.'
            );
        }

        if (strtolower($payment['subscription_status']) !== 'pending') {
            throw new RuntimeException(
                'This subscription is not pending.'
            );
        }

        $durationDays = (int) $payment['duration_days'];

        if ($durationDays <= 0) {
            throw new RuntimeException('Invalid subscription duration.');
        }

        // Set subscription dates from the confirmed payment time.
        $paidAt = !empty($transaction['paid_at'])
            ? date(
                'Y-m-d H:i:s',
                strtotime($transaction['paid_at'])
            )
            : gmdate('Y-m-d H:i:s');

        $startDate = $paidAt;
        $endDate = date(
            'Y-m-d H:i:s',
            strtotime($startDate . ' +' . $durationDays . ' days')
        );

        // Activate subscription.
        $updateSubscription = $pdo->prepare(
            "UPDATE member_subscription
             SET start_date = ?,
                 end_date = ?,
                 status = 'active'
             WHERE subscription_id = ?
               AND status = 'pending'"
        );

        $updateSubscription->execute([
            $startDate,
            $endDate,
            $payment['subscription_id']
        ]);

        if ($updateSubscription->rowCount() !== 1) {
            throw new RuntimeException(
                'Unable to activate subscription.'
            );
        }

        // Mark payment successful.
        $updatePayment = $pdo->prepare(
            "UPDATE payment_records
             SET status = 'success',
                 paid_at = ?
             WHERE id = ?
               AND status = 'pending'"
        );

        $updatePayment->execute([
            $paidAt,
            $payment['id']
        ]);

        if ($updatePayment->rowCount() !== 1) {
            throw new RuntimeException(
                'Unable to update payment record.'
            );
        }

        $pdo->commit();

        return [
            'success' => true,
            'already_processed' => false,
            'subscription_id' => (int) $payment['subscription_id'],
            'start_date' => $startDate,
            'end_date' => $endDate
        ];

    } catch (Throwable $exception) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        throw $exception;
    }
}
