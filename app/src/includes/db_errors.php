<?php
declare(strict_types=1);

/**
 * Convert raw PDO/MySQL exceptions into clean, user-friendly messages.
 *
 * - SQLSTATE 45000: returns the trigger's own SIGNAL MESSAGE_TEXT
 * - Error 1062: duplicate entry / double-booked visit slot
 * - Error 3819 / 4025: CHECK constraint violation
 * - Error 1451 / 1452: foreign key parent/child link violation
 */
function friendly_db_error(PDOException $e): string
{
    $sqlState   = (string) ($e->errorInfo[0] ?? $e->getCode());
    $driverCode = (int) ($e->errorInfo[1] ?? 0);
    $driverMsg  = trim((string) ($e->errorInfo[2] ?? ''));

    // Custom trigger errors raised via SIGNAL SQLSTATE '45000'
    if ($sqlState === '45000' || $driverCode === 1644) {
        if ($driverMsg !== '') {
            return $driverMsg;
        }
        $raw = $e->getMessage();
        if (preg_match('/1644\s+(.+)$/', $raw, $m)) {
            return trim($m[1]);
        }
        return 'The operation was blocked by a database rule.';
    }

    // Duplicate key (unique email, license, pincode, or double-booked site visit)
    if ($driverCode === 1062) {
        return 'This entry already exists or the time slot is already booked';
    }

    // CHECK constraint failed (MySQL 8.0 uses 3819; MariaDB uses 4025)
    if ($driverCode === 3819 || $driverCode === 4025) {
        return 'A value is outside the allowed range';
    }

    // Foreign key constraint failed (delete restricted or invalid reference)
    if ($driverCode === 1451 || $driverCode === 1452) {
        return 'This record is linked to other data';
    }

    return 'A database error occurred. Please check your input and try again.';
}
