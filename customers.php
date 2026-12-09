<?php
declare(strict_types=1);

function find_customer_by_phone(PDO $database, string $phone, bool $lock = false): ?array
{
    $query = 'SELECT id, full_name, phone, password_hash, points
              FROM customer_accounts WHERE phone = :phone LIMIT 1';
    if ($lock) {
        $query .= ' FOR UPDATE';
    }
    $statement = $database->prepare($query);
    $statement->execute(['phone' => $phone]);
    $customer = $statement->fetch();
    return $customer ?: null;
}

function customer_order_history(PDO $database, string $phone): array
{
    $statement = $database->prepare(
        'SELECT order_code, total, status, created_at
         FROM customer_orders WHERE customer_phone = :phone
         ORDER BY created_at DESC LIMIT 20'
    );
    $statement->execute(['phone' => $phone]);
    return $statement->fetchAll();
}

function customer_loyalty_history(PDO $database, int $customerId): array
{
    $statement = $database->prepare(
        'SELECT points_change, reason, created_at
         FROM loyalty_transactions
         WHERE customer_id = :customer_id
         ORDER BY created_at DESC, id DESC LIMIT 20'
    );
    $statement->execute(['customer_id' => $customerId]);
    return $statement->fetchAll();
}

function customer_reservation_history(PDO $database, string $phone): array
{
    $statement = $database->prepare(
        'SELECT customer_name, guest_count, reservation_date, reservation_time,
                customer_note, status, created_at
         FROM table_reservations WHERE customer_phone = :phone
         ORDER BY reservation_date DESC, reservation_time DESC LIMIT 20'
    );
    $statement->execute(['phone' => $phone]);
    return $statement->fetchAll();
}

function update_customer_profile(
    PDO $database,
    int $customerId,
    string $name,
    string $phone,
    string $currentPassword,
    ?string $newPassword
): array {
    try {
        $database->beginTransaction();
        $query = $database->prepare(
            'SELECT full_name, phone, password_hash
             FROM customer_accounts WHERE id = :id LIMIT 1 FOR UPDATE'
        );
        $query->execute(['id' => $customerId]);
        $customer = $query->fetch();
        if (!$customer || !password_verify($currentPassword, (string) $customer['password_hash'])) {
            throw new DomainException('Enter your current password to save account changes.');
        }

        $phone = normalize_customer_phone($phone);
        $passwordHash = $newPassword === null
            ? (string) $customer['password_hash']
            : password_hash($newPassword, PASSWORD_DEFAULT);
        $database->prepare(
            'UPDATE customer_accounts
             SET full_name = :name, phone = :phone, password_hash = :password_hash
             WHERE id = :id'
        )->execute([
            'name' => $name,
            'phone' => $phone,
            'password_hash' => $passwordHash,
            'id' => $customerId,
        ]);

        if ((string) $customer['phone'] !== $phone) {
            $database->prepare(
                'UPDATE customer_orders SET customer_phone = :new_phone WHERE customer_phone = :old_phone'
            )->execute(['new_phone' => $phone, 'old_phone' => $customer['phone']]);
            $database->prepare(
                'UPDATE table_reservations SET customer_phone = :new_phone WHERE customer_phone = :old_phone'
            )->execute(['new_phone' => $phone, 'old_phone' => $customer['phone']]);
        }

        $database->commit();
        return ['full_name' => $name, 'phone' => $phone];
    } catch (Throwable $exception) {
        if ($database->inTransaction()) {
            $database->rollBack();
        }
        throw $exception;
    }
}

function register_customer(PDO $database, string $name, string $phone, string $password): int
{
    $statement = $database->prepare(
        'INSERT INTO customer_accounts (full_name, phone, password_hash)
         VALUES (:name, :phone, :password_hash)'
    );
    $statement->execute([
        'name' => $name,
        'phone' => $phone,
        'password_hash' => password_hash($password, PASSWORD_DEFAULT),
    ]);
    return (int) $database->lastInsertId();
}
