<?php
declare(strict_types=1);

namespace App\Account;

use PDO;

/**
 * Manages user notification preferences and in-app notification inbox.
 */
final class NotificationService
{
    public function __construct(private PDO $pdo)
    {
    }

    public function getDashboard(int $userId): array
    {
        $st = $this->pdo->prepare("SELECT * FROM user_notification_settings WHERE user_id = ? LIMIT 1");
        $st->execute([$userId]);
        $prefs = $st->fetch() ?: [];

        $nSt = $this->pdo->prepare("SELECT id, category, title, message, is_read, action_url, created_at FROM notifications WHERE user_id = ? ORDER BY id DESC LIMIT 30");
        $nSt->execute([$userId]);
        return ['preferences' => $prefs, 'notifications' => $nSt->fetchAll()];
    }

    public function updatePreferences(int $userId, array $in): array
    {
        // Security-critical in-app notifications cannot be silently disabled
        $secInApp = 1;
        $secEmail = !empty($in['security_email']) ? 1 : 0;
        $accInApp = !empty($in['account_in_app']) ? 1 : 0;
        $accEmail = !empty($in['account_email']) ? 1 : 0;
        $verInApp = !empty($in['verification_in_app']) ? 1 : 0;
        $verEmail = !empty($in['verification_email']) ? 1 : 0;
        $prodInApp = !empty($in['product_updates_in_app']) ? 1 : 0;
        $prodEmail = !empty($in['product_updates_email']) ? 1 : 0;
        $annInApp = !empty($in['announcements_in_app']) ? 1 : 0;
        $annEmail = !empty($in['announcements_email']) ? 1 : 0;
        $sms = !empty($in['sms_enabled']) ? 1 : 0;

        $this->pdo->prepare(
            "UPDATE user_notification_settings
             SET account_in_app = ?, account_email = ?, security_in_app = ?, security_email = ?,
                 verification_in_app = ?, verification_email = ?, product_updates_in_app = ?, product_updates_email = ?,
                 announcements_in_app = ?, announcements_email = ?, sms_enabled = ?, updated_at = CURRENT_TIMESTAMP
             WHERE user_id = ?"
        )->execute([
            $accInApp, $accEmail, $secInApp, $secEmail,
            $verInApp, $verEmail, $prodInApp, $prodEmail,
            $annInApp, $annEmail, $sms, $userId,
        ]);

        return ['ok' => true, 'status' => 200, 'preferences' => $this->getDashboard($userId)['preferences']];
    }

    public function markRead(int $userId, int $notificationId): void
    {
        $this->pdo->prepare("UPDATE notifications SET is_read = 1 WHERE id = ? AND user_id = ?")
            ->execute([$notificationId, $userId]);
    }

    public function markUnread(int $userId, int $notificationId): void
    {
        $this->pdo->prepare("UPDATE notifications SET is_read = 0 WHERE id = ? AND user_id = ?")
            ->execute([$notificationId, $userId]);
    }

    public function markAllRead(int $userId): void
    {
        $this->pdo->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = ? AND is_read = 0")
            ->execute([$userId]);
    }
}
