<?php
declare(strict_types=1);

namespace App\Messaging;

use App\Social\SocialAuthorization;
use App\Support\Security;
use PDO;
use RuntimeException;

final class MessagingService
{
    public function __construct(
        private PDO $pdo,
        private SocialAuthorization $auth
    ) {}

    public function getPrivacySettings(int $userId): array
    {
        $stmt = $this->pdo->prepare('SELECT user_id, who_can_message, show_read_receipts, show_typing, show_online_status, updated_at FROM message_privacy_settings WHERE user_id = ?');
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return [
                'user_id' => $userId,
                'who_can_message' => 'everyone',
                'show_read_receipts' => 1,
                'show_typing' => 1,
                'show_online_status' => 1,
            ];
        }
        return $row;
    }

    public function updatePrivacySettings(int $userId, array $in): array
    {
        $who = (string) ($in['who_can_message'] ?? 'everyone');
        if (!in_array($who, ['everyone', 'followers', 'nobody'], true)) {
            throw new RuntimeException('Invalid who_can_message value.', 422);
        }
        $readReceipts = !empty($in['show_read_receipts']) ? 1 : 0;
        $typing = !empty($in['show_typing']) ? 1 : 0;
        $online = !empty($in['show_online_status']) ? 1 : 0;

        $stmt = $this->pdo->prepare(
            'INSERT INTO message_privacy_settings (user_id, who_can_message, show_read_receipts, show_typing, show_online_status, updated_at)
             VALUES (?, ?, ?, ?, ?, CURRENT_TIMESTAMP)
             ON CONFLICT(user_id) DO UPDATE SET
                who_can_message = excluded.who_can_message,
                show_read_receipts = excluded.show_read_receipts,
                show_typing = excluded.show_typing,
                show_online_status = excluded.show_online_status,
                updated_at = CURRENT_TIMESTAMP'
        );
        $stmt->execute([$userId, $who, $readReceipts, $typing, $online]);
        return $this->getPrivacySettings($userId);
    }

    public function canMessageUser(int $senderId, int $recipientId): array
    {
        if ($senderId === $recipientId) {
            return ['allowed' => false, 'is_request' => false, 'reason' => 'Cannot message yourself.'];
        }
        if ($this->auth->isBlockedBetween($senderId, $recipientId)) {
            return ['allowed' => false, 'is_request' => false, 'reason' => 'Messaging is unavailable between these accounts.'];
        }

        $settings = $this->getPrivacySettings($recipientId);
        $who = (string) $settings['who_can_message'];
        if ($who === 'nobody') {
            return ['allowed' => false, 'is_request' => false, 'reason' => 'This user is not accepting new messages.'];
        }

        $connected = $this->auth->isFollowingApproved($senderId, $recipientId)
            || $this->auth->isFollowingApproved($recipientId, $senderId);

        if ($who === 'followers' && !$connected) {
            return ['allowed' => false, 'is_request' => false, 'reason' => 'Only followers can message this user.'];
        }

        // For 'everyone', non-connected users start as a message request
        return ['allowed' => true, 'is_request' => !$connected, 'reason' => null];
    }

    public function startDirectConversation(int $userId, int $targetUserId): array
    {
        if ($targetUserId <= 0 || $targetUserId === $userId) {
            throw new RuntimeException('Invalid recipient user.', 422);
        }

        $uStmt = $this->pdo->prepare('SELECT id, status FROM users WHERE id = ?');
        $uStmt->execute([$targetUserId]);
        $target = $uStmt->fetch(PDO::FETCH_ASSOC);
        if (!$target || $target['status'] !== 'active') {
            throw new RuntimeException('Recipient user not found.', 404);
        }

        if ($this->auth->isBlockedBetween($userId, $targetUserId)) {
            throw new RuntimeException('Messaging is blocked between these accounts.', 403);
        }

        // Check existing direct conversation
        $existingStmt = $this->pdo->prepare(
            "SELECT c.id FROM conversations c
             JOIN conversation_participants p1 ON p1.conversation_id = c.id AND p1.user_id = ?
             JOIN conversation_participants p2 ON p2.conversation_id = c.id AND p2.user_id = ?
             WHERE c.type = 'direct'
             LIMIT 1"
        );
        $existingStmt->execute([$userId, $targetUserId]);
        $existingId = $existingStmt->fetchColumn();
        if ($existingId) {
            $this->pdo->prepare("UPDATE conversation_participants SET status = 'active', is_archived = 0 WHERE conversation_id = ? AND user_id = ? AND status = 'left'")
                ->execute([(int) $existingId, $userId]);
            return $this->getConversationSummary($userId, (int) $existingId);
        }

        $perm = $this->canMessageUser($userId, $targetUserId);
        if (!$perm['allowed']) {
            throw new RuntimeException((string) ($perm['reason'] ?? 'Cannot message user.'), 403);
        }
        $isRequest = !empty($perm['is_request']);

        $this->pdo->beginTransaction();
        try {
            $uid = Security::uuidV4();
            $this->pdo->prepare("INSERT INTO conversations (conversation_uid, type, created_by, last_message_at) VALUES (?, 'direct', ?, CURRENT_TIMESTAMP)")
                ->execute([$uid, $userId]);
            $convId = (int) $this->pdo->lastInsertId();

            $pStmt = $this->pdo->prepare('INSERT INTO conversation_participants (conversation_id, user_id, role, status) VALUES (?, ?, ?, ?)');
            $pStmt->execute([$convId, $userId, 'owner', 'active']);
            $pStmt->execute([$convId, $targetUserId, 'member', $isRequest ? 'request_pending' : 'active']);

            if ($isRequest) {
                $this->pdo->prepare("INSERT INTO message_requests (conversation_id, sender_user_id, recipient_user_id, status) VALUES (?, ?, ?, 'pending')")
                    ->execute([$convId, $userId, $targetUserId]);
            }

            $this->emitEvent($targetUserId, 'conversation.created', ['conversation_id' => $convId, 'is_request' => $isRequest]);
            $this->pdo->commit();
            return $this->getConversationSummary($userId, $convId);
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function createGroupConversation(int $userId, string $title, array $memberIds, string $description = ''): array
    {
        $title = trim($title);
        if ($title === '' || mb_strlen($title) > 120) {
            throw new RuntimeException('Group title must be 1 to 120 characters.', 422);
        }
        $description = mb_substr(trim($description), 0, 500);

        $cleanMembers = [];
        foreach ($memberIds as $mid) {
            $mid = (int) $mid;
            if ($mid > 0 && $mid !== $userId && !$this->auth->isBlockedBetween($userId, $mid)) {
                $cleanMembers[$mid] = $mid;
            }
        }
        if (count($cleanMembers) < 1) {
            throw new RuntimeException('Select at least one valid member for the group.', 422);
        }

        $this->pdo->beginTransaction();
        try {
            $uid = Security::uuidV4();
            $this->pdo->prepare("INSERT INTO conversations (conversation_uid, type, title, description, created_by, last_message_at) VALUES (?, 'group', ?, ?, ?, CURRENT_TIMESTAMP)")
                ->execute([$uid, $title, $description, $userId]);
            $convId = (int) $this->pdo->lastInsertId();

            $pStmt = $this->pdo->prepare('INSERT INTO conversation_participants (conversation_id, user_id, role, status) VALUES (?, ?, ?, ?)');
            $pStmt->execute([$convId, $userId, 'owner', 'active']);
            foreach ($cleanMembers as $mid) {
                $pStmt->execute([$convId, $mid, 'member', 'active']);
                $this->emitEvent($mid, 'conversation.created', ['conversation_id' => $convId, 'type' => 'group']);
            }

            $this->logMemberEvent($convId, $userId, null, 'group_created', ['title' => $title, 'member_count' => count($cleanMembers) + 1]);
            $this->pdo->commit();
            return $this->getConversationSummary($userId, $convId);
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function listConversations(int $userId, string $filter = 'inbox'): array
    {
        $where = "cp.user_id = ? AND cp.status = 'active' AND cp.is_archived = 0";
        if ($filter === 'archived') {
            $where = "cp.user_id = ? AND cp.status = 'active' AND cp.is_archived = 1";
        } elseif ($filter === 'requests') {
            $where = "cp.user_id = ? AND cp.status = 'request_pending'";
        }

        $sql = "SELECT c.id, c.conversation_uid, c.type, c.title, c.description, c.last_message_at,
                       cp.role, cp.status AS participant_status, cp.is_muted, cp.is_archived, cp.last_read_message_id,
                       (SELECT COUNT(*) FROM messages m
                        WHERE m.conversation_id = c.id
                          AND m.id > cp.last_read_message_id
                          AND m.sender_user_id != cp.user_id
                          AND m.deleted_for_everyone_at IS NULL
                          AND NOT EXISTS (SELECT 1 FROM message_deletions md WHERE md.message_id = m.id AND md.user_id = cp.user_id)
                       ) AS unread_count,
                       (SELECT m2.body FROM messages m2
                        WHERE m2.conversation_id = c.id AND m2.deleted_for_everyone_at IS NULL
                        ORDER BY m2.id DESC LIMIT 1) AS last_message_body,
                       (SELECT m3.message_type FROM messages m3
                        WHERE m3.conversation_id = c.id
                        ORDER BY m3.id DESC LIMIT 1) AS last_message_type
                FROM conversations c
                JOIN conversation_participants cp ON cp.conversation_id = c.id
                WHERE {$where}
                ORDER BY COALESCE(c.last_message_at, c.created_at) DESC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute([$userId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
            $row['unread_count'] = (int) $row['unread_count'];
            if ($row['type'] === 'direct') {
                $row['peer'] = $this->getDirectPeer($row['id'], $userId);
                if (!$row['title'] && $row['peer']) {
                    $row['display_title'] = $row['peer']['display_name'];
                } else {
                    $row['display_title'] = $row['title'] ?: 'Direct Message';
                }
            } else {
                $row['peer'] = null;
                $row['display_title'] = $row['title'] ?: 'Group Chat';
            }
        }
        return $rows;
    }

    public function getConversationSummary(int $userId, int $conversationId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT c.*, cp.role, cp.status AS participant_status, cp.is_muted, cp.is_archived, cp.last_read_message_id
             FROM conversations c
             JOIN conversation_participants cp ON cp.conversation_id = c.id
             WHERE c.id = ? AND cp.user_id = ?"
        );
        $stmt->execute([$conversationId, $userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row || !in_array($row['participant_status'], ['active', 'request_pending'], true)) {
            throw new RuntimeException('Conversation not found or access denied.', 403);
        }
        $row['id'] = (int) $row['id'];
        if ($row['type'] === 'direct') {
            $row['peer'] = $this->getDirectPeer($conversationId, $userId);
            $row['display_title'] = $row['peer'] ? $row['peer']['display_name'] : 'Direct Message';
        } else {
            $row['peer'] = null;
            $row['display_title'] = $row['title'] ?: 'Group Chat';
        }
        return $row;
    }

    public function getConversationDetail(int $userId, int $conversationId, int $limit = 50, ?int $beforeId = null): array
    {
        $conv = $this->getConversationSummary($userId, $conversationId);
        $limit = max(1, min(100, $limit));

        $pStmt = $this->pdo->prepare(
            "SELECT cp.user_id, cp.role, cp.status, up.username, up.display_name, up.profile_photo_id,
                    pr.status AS presence_status, pr.last_seen_at, mps.show_online_status
             FROM conversation_participants cp
             JOIN users u ON u.id = cp.user_id
             LEFT JOIN user_profiles up ON up.user_id = u.id
             LEFT JOIN user_presence pr ON pr.user_id = u.id
             LEFT JOIN message_privacy_settings mps ON mps.user_id = u.id
             WHERE cp.conversation_id = ? AND cp.status IN ('active', 'request_pending')"
        );
        $pStmt->execute([$conversationId]);
        $participants = $pStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($participants as &$p) {
            if (isset($p['show_online_status']) && (int) $p['show_online_status'] === 0) {
                $p['presence_status'] = 'hidden';
                $p['last_seen_at'] = null;
            }
        }

        $params = [$userId, $conversationId, $userId];
        $beforeClause = '';
        if ($beforeId !== null && $beforeId > 0) {
            $beforeClause = ' AND m.id < ?';
            $params[] = $beforeId;
        }
        $params[] = $limit;

        $mStmt = $this->pdo->prepare(
            "SELECT m.*, up.username AS sender_username, COALESCE(up.display_name, up.username, 'User') AS sender_name,
                    (SELECT COUNT(*) FROM message_receipts mr WHERE mr.message_id = m.id AND mr.read_at IS NOT NULL AND mr.user_id != ?) AS read_count
             FROM messages m
             JOIN users u ON u.id = m.sender_user_id
             LEFT JOIN user_profiles up ON up.user_id = u.id
             WHERE m.conversation_id = ?
               AND NOT EXISTS (SELECT 1 FROM message_deletions md WHERE md.message_id = m.id AND md.user_id = ?)
               {$beforeClause}
             ORDER BY m.id DESC
             LIMIT ?"
        );
        $mStmt->execute($params);
        $messages = array_reverse($mStmt->fetchAll(PDO::FETCH_ASSOC));

        foreach ($messages as &$m) {
            $m = $this->hydrateMessage($m);
        }

        $pinnedStmt = $this->pdo->prepare("SELECT id, body, sender_user_id, created_at FROM messages WHERE conversation_id = ? AND is_pinned = 1 AND deleted_for_everyone_at IS NULL ORDER BY id DESC LIMIT 5");
        $pinnedStmt->execute([$conversationId]);
        $pinned = $pinnedStmt->fetchAll(PDO::FETCH_ASSOC);

        return [
            'conversation' => $conv,
            'participants' => $participants,
            'messages' => $messages,
            'pinned' => $pinned,
            'typing' => $this->getTypingUsers($userId, $conversationId),
        ];
    }

    public function sendMessage(int $userId, int $conversationId, array $in): array
    {
        $conv = $this->getConversationSummary($userId, $conversationId);
        if ((int) $conv['is_closed'] === 1) {
            throw new RuntimeException('This conversation is closed.', 403);
        }
        if ($conv['type'] === 'direct' && !empty($conv['peer'])) {
            if ($this->auth->isBlockedBetween($userId, (int) $conv['peer']['user_id'])) {
                throw new RuntimeException('Cannot send message: account is blocked.', 403);
            }
        }

        $clientMsgId = trim((string) ($in['client_message_id'] ?? ''));
        if ($clientMsgId === '') {
            $clientMsgId = Security::uuidV4();
        }

        // Idempotency check
        $dupStmt = $this->pdo->prepare('SELECT * FROM messages WHERE conversation_id = ? AND sender_user_id = ? AND client_message_id = ?');
        $dupStmt->execute([$conversationId, $userId, $clientMsgId]);
        if ($dup = $dupStmt->fetch(PDO::FETCH_ASSOC)) {
            $hydrated = $this->hydrateMessage($dup);
            $hydrated['idempotent'] = true;
            return $hydrated;
        }

        $body = trim((string) ($in['body'] ?? ''));
        $mediaIds = is_array($in['media_object_ids'] ?? null) ? array_map('intval', $in['media_object_ids']) : [];
        $mediaIds = array_values(array_filter($mediaIds, fn (int $id): bool => $id > 0));
        $messageType = (string) ($in['message_type'] ?? ($mediaIds ? 'media' : 'text'));
        if (!in_array($messageType, ['text', 'media', 'voice'], true)) {
            $messageType = 'text';
        }
        if ($body === '' && !$mediaIds) {
            throw new RuntimeException('Message body or attachment is required.', 422);
        }
        if (mb_strlen($body) > 4000) {
            throw new RuntimeException('Message exceeds 4000 characters.', 422);
        }

        $replyToId = isset($in['reply_to_message_id']) ? (int) $in['reply_to_message_id'] : null;
        if ($replyToId !== null && $replyToId > 0) {
            $rCheck = $this->pdo->prepare('SELECT id FROM messages WHERE id = ? AND conversation_id = ?');
            $rCheck->execute([$replyToId, $conversationId]);
            if (!$rCheck->fetchColumn()) {
                $replyToId = null;
            }
        } else {
            $replyToId = null;
        }

        $forwardId = isset($in['forwarded_from_message_id']) ? (int) $in['forwarded_from_message_id'] : null;
        if ($forwardId !== null && $forwardId <= 0) {
            $forwardId = null;
        }

        // Verify ownership of attached media objects
        foreach ($mediaIds as $mid) {
            $mStmt = $this->pdo->prepare('SELECT id, owner_user_id FROM media_objects WHERE id = ?');
            $mStmt->execute([$mid]);
            $mRow = $mStmt->fetch(PDO::FETCH_ASSOC);
            if (!$mRow || (int) $mRow['owner_user_id'] !== $userId) {
                throw new RuntimeException('Unauthorized media attachment.', 403);
            }
        }

        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                "INSERT INTO messages (conversation_id, sender_user_id, client_message_id, message_type, body, reply_to_message_id, forwarded_from_message_id, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 'sent')"
            );
            $stmt->execute([$conversationId, $userId, $clientMsgId, $messageType, $body, $replyToId, $forwardId]);
            $messageId = (int) $this->pdo->lastInsertId();

            if ($mediaIds) {
                $attStmt = $this->pdo->prepare('INSERT INTO message_attachments (message_id, media_object_id) VALUES (?, ?)');
                foreach ($mediaIds as $mid) {
                    $attStmt->execute([$messageId, $mid]);
                }
            }

            $this->pdo->prepare('UPDATE conversations SET last_message_at = CURRENT_TIMESTAMP, updated_at = CURRENT_TIMESTAMP WHERE id = ?')
                ->execute([$conversationId]);
            $this->pdo->prepare('UPDATE conversation_participants SET last_read_message_id = MAX(last_read_message_id, ?) WHERE conversation_id = ? AND user_id = ?')
                ->execute([$messageId, $conversationId, $userId]);

            $this->broadcastConversationEvent($conversationId, $userId, 'message.new', [
                'conversation_id' => $conversationId,
                'message_id' => $messageId,
                'sender_user_id' => $userId,
            ]);

            $this->pdo->commit();
            return $this->getMessageById($messageId);
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function editMessage(int $userId, int $messageId, string $newBody): array
    {
        $newBody = trim($newBody);
        if ($newBody === '' || mb_strlen($newBody) > 4000) {
            throw new RuntimeException('Edited message must be 1 to 4000 characters.', 422);
        }
        $msg = $this->requireMessageAccess($userId, $messageId);
        if ((int) $msg['sender_user_id'] !== $userId) {
            throw new RuntimeException('Only the sender can edit this message.', 403);
        }
        if ($msg['deleted_for_everyone_at'] !== null) {
            throw new RuntimeException('Cannot edit a deleted message.', 422);
        }

        $this->pdo->prepare('INSERT INTO message_edits (message_id, previous_body) VALUES (?, ?)')
            ->execute([$messageId, $msg['body']]);
        $this->pdo->prepare('UPDATE messages SET body = ?, edited_at = CURRENT_TIMESTAMP WHERE id = ?')
            ->execute([$newBody, $messageId]);

        $this->broadcastConversationEvent((int) $msg['conversation_id'], $userId, 'message.edited', ['message_id' => $messageId, 'body' => $newBody]);
        return $this->getMessageById($messageId);
    }

    public function deleteMessage(int $userId, int $messageId, string $scope = 'me'): array
    {
        $msg = $this->requireMessageAccess($userId, $messageId);
        if ($scope === 'everyone') {
            if ((int) $msg['sender_user_id'] !== $userId) {
                throw new RuntimeException('Only the sender can delete for everyone.', 403);
            }
            $this->pdo->prepare("UPDATE messages SET deleted_for_everyone_at = CURRENT_TIMESTAMP, body = '' WHERE id = ?")
                ->execute([$messageId]);
            $this->broadcastConversationEvent((int) $msg['conversation_id'], $userId, 'message.deleted', ['message_id' => $messageId, 'scope' => 'everyone']);
            return ['deleted' => true, 'scope' => 'everyone', 'message_id' => $messageId];
        }

        $this->pdo->prepare('INSERT OR IGNORE INTO message_deletions (message_id, user_id) VALUES (?, ?)')
            ->execute([$messageId, $userId]);
        return ['deleted' => true, 'scope' => 'me', 'message_id' => $messageId];
    }

    public function reactToMessage(int $userId, int $messageId, string $reaction): array
    {
        $msg = $this->requireMessageAccess($userId, $messageId);
        $reaction = mb_substr(trim($reaction), 0, 16);
        if ($reaction === '') {
            $this->pdo->prepare('DELETE FROM message_reactions WHERE message_id = ? AND user_id = ?')->execute([$messageId, $userId]);
        } else {
            $this->pdo->prepare(
                'INSERT INTO message_reactions (message_id, user_id, reaction) VALUES (?, ?, ?)
                 ON CONFLICT(message_id, user_id) DO UPDATE SET reaction = excluded.reaction, created_at = CURRENT_TIMESTAMP'
            )->execute([$messageId, $userId, $reaction]);
        }
        $this->broadcastConversationEvent((int) $msg['conversation_id'], $userId, 'message.reaction', ['message_id' => $messageId, 'user_id' => $userId, 'reaction' => $reaction]);
        return $this->getMessageById($messageId);
    }

    public function pinMessage(int $userId, int $messageId, bool $pin): array
    {
        $msg = $this->requireMessageAccess($userId, $messageId);
        $this->pdo->prepare('UPDATE messages SET is_pinned = ? WHERE id = ?')->execute([$pin ? 1 : 0, $messageId]);
        $this->broadcastConversationEvent((int) $msg['conversation_id'], $userId, 'message.pinned', ['message_id' => $messageId, 'is_pinned' => $pin]);
        return $this->getMessageById($messageId);
    }

    public function markRead(int $userId, int $conversationId, int $lastMessageId): array
    {
        $this->getConversationSummary($userId, $conversationId);
        if ($lastMessageId <= 0) {
            return ['updated' => false];
        }
        $this->pdo->prepare('UPDATE conversation_participants SET last_read_message_id = MAX(last_read_message_id, ?) WHERE conversation_id = ? AND user_id = ?')
            ->execute([$lastMessageId, $conversationId, $userId]);

        $privacy = $this->getPrivacySettings($userId);
        if ((int) $privacy['show_read_receipts'] === 1) {
            $mStmt = $this->pdo->prepare('SELECT id FROM messages WHERE conversation_id = ? AND id <= ? AND sender_user_id != ? ORDER BY id DESC LIMIT 30');
            $mStmt->execute([$conversationId, $lastMessageId, $userId]);
            $rStmt = $this->pdo->prepare(
                'INSERT INTO message_receipts (message_id, user_id, delivered_at, read_at) VALUES (?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)
                 ON CONFLICT(message_id, user_id) DO UPDATE SET read_at = COALESCE(read_at, CURRENT_TIMESTAMP)'
            );
            foreach ($mStmt->fetchAll(PDO::FETCH_COLUMN) as $mid) {
                $rStmt->execute([(int) $mid, $userId]);
            }
            $this->broadcastConversationEvent($conversationId, $userId, 'message.read', ['conversation_id' => $conversationId, 'user_id' => $userId, 'last_message_id' => $lastMessageId]);
        }

        return ['updated' => true, 'last_read_message_id' => $lastMessageId];
    }

    public function respondToRequest(int $userId, int $conversationId, string $decision): array
    {
        $stmt = $this->pdo->prepare("SELECT * FROM conversation_participants WHERE conversation_id = ? AND user_id = ? AND status = 'request_pending'");
        $stmt->execute([$conversationId, $userId]);
        if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
            throw new RuntimeException('Message request not found.', 404);
        }
        if ($decision === 'accept') {
            $this->pdo->prepare("UPDATE conversation_participants SET status = 'active' WHERE conversation_id = ? AND user_id = ?")->execute([$conversationId, $userId]);
            $this->pdo->prepare("UPDATE message_requests SET status = 'accepted', updated_at = CURRENT_TIMESTAMP WHERE conversation_id = ?")->execute([$conversationId]);
            return ['status' => 'accepted', 'conversation_id' => $conversationId];
        }
        if ($decision === 'decline') {
            $this->pdo->prepare("UPDATE conversation_participants SET status = 'left' WHERE conversation_id = ? AND user_id = ?")->execute([$conversationId, $userId]);
            $this->pdo->prepare("UPDATE message_requests SET status = 'declined', updated_at = CURRENT_TIMESTAMP WHERE conversation_id = ?")->execute([$conversationId]);
            return ['status' => 'declined', 'conversation_id' => $conversationId];
        }
        throw new RuntimeException('Invalid decision.', 422);
    }

    public function updateConversationPrefs(int $userId, int $conversationId, array $in): array
    {
        $this->getConversationSummary($userId, $conversationId);
        if (array_key_exists('is_muted', $in)) {
            $this->pdo->prepare('UPDATE conversation_participants SET is_muted = ? WHERE conversation_id = ? AND user_id = ?')
                ->execute([!empty($in['is_muted']) ? 1 : 0, $conversationId, $userId]);
        }
        if (array_key_exists('is_archived', $in)) {
            $this->pdo->prepare('UPDATE conversation_participants SET is_archived = ? WHERE conversation_id = ? AND user_id = ?')
                ->execute([!empty($in['is_archived']) ? 1 : 0, $conversationId, $userId]);
        }
        return $this->getConversationSummary($userId, $conversationId);
    }

    public function manageGroupMember(int $actorId, int $conversationId, string $action, int $targetUserId, ?string $role = null): array
    {
        $conv = $this->getConversationSummary($actorId, $conversationId);
        if ($conv['type'] !== 'group') {
            throw new RuntimeException('Member management only applies to groups.', 422);
        }

        if ($action === 'leave') {
            $this->pdo->prepare("UPDATE conversation_participants SET status = 'left' WHERE conversation_id = ? AND user_id = ?")->execute([$conversationId, $actorId]);
            $this->logMemberEvent($conversationId, $actorId, $actorId, 'member_left', []);
            return ['status' => 'left'];
        }

        if (!in_array($conv['role'], ['owner', 'admin'], true)) {
            throw new RuntimeException('Group owner or admin privileges required.', 403);
        }

        if ($action === 'add') {
            if ($this->auth->isBlockedBetween($actorId, $targetUserId)) {
                throw new RuntimeException('Cannot add blocked user.', 403);
            }
            $this->pdo->prepare(
                "INSERT INTO conversation_participants (conversation_id, user_id, role, status) VALUES (?, ?, 'member', 'active')
                 ON CONFLICT(conversation_id, user_id) DO UPDATE SET status = 'active'"
            )->execute([$conversationId, $targetUserId]);
            $this->logMemberEvent($conversationId, $actorId, $targetUserId, 'member_added', []);
            $this->emitEvent($targetUserId, 'conversation.created', ['conversation_id' => $conversationId, 'type' => 'group']);
            return ['status' => 'added'];
        }

        if ($action === 'remove') {
            $tStmt = $this->pdo->prepare('SELECT role FROM conversation_participants WHERE conversation_id = ? AND user_id = ?');
            $tStmt->execute([$conversationId, $targetUserId]);
            $targetRole = $tStmt->fetchColumn();
            if ($targetRole === 'owner') {
                throw new RuntimeException('Cannot remove group owner.', 403);
            }
            $this->pdo->prepare("UPDATE conversation_participants SET status = 'removed' WHERE conversation_id = ? AND user_id = ?")->execute([$conversationId, $targetUserId]);
            $this->logMemberEvent($conversationId, $actorId, $targetUserId, 'member_removed', []);
            return ['status' => 'removed'];
        }

        if ($action === 'set_role') {
            if ($conv['role'] !== 'owner') {
                throw new RuntimeException('Only the group owner can change roles.', 403);
            }
            if (!in_array($role, ['admin', 'member'], true)) {
                throw new RuntimeException('Invalid role.', 422);
            }
            $this->pdo->prepare('UPDATE conversation_participants SET role = ? WHERE conversation_id = ? AND user_id = ?')->execute([$role, $conversationId, $targetUserId]);
            $this->logMemberEvent($conversationId, $actorId, $targetUserId, 'role_changed', ['role' => $role]);
            return ['status' => 'role_updated', 'role' => $role];
        }

        throw new RuntimeException('Unsupported group action.', 422);
    }

    public function searchMessages(int $userId, string $query, ?int $conversationId = null): array
    {
        $query = trim($query);
        if ($query === '') {
            return [];
        }
        $like = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $query) . '%';
        $params = [$userId, $userId, $like];
        $convFilter = '';
        if ($conversationId !== null && $conversationId > 0) {
            $convFilter = ' AND m.conversation_id = ?';
            $params[] = $conversationId;
        }

        $stmt = $this->pdo->prepare(
            "SELECT m.id, m.conversation_id, m.sender_user_id, m.body, m.created_at,
                    c.type AS conversation_type, c.title AS conversation_title,
                    up.username AS sender_username, COALESCE(up.display_name, up.username, 'User') AS sender_name
             FROM messages m
             JOIN conversations c ON c.id = m.conversation_id
             JOIN conversation_participants cp ON cp.conversation_id = c.id AND cp.user_id = ? AND cp.status = 'active'
             JOIN users u ON u.id = m.sender_user_id
             LEFT JOIN user_profiles up ON up.user_id = u.id
             WHERE m.deleted_for_everyone_at IS NULL
               AND NOT EXISTS (SELECT 1 FROM message_deletions md WHERE md.message_id = m.id AND md.user_id = ?)
               AND m.body LIKE ? ESCAPE '\\'
               {$convFilter}
             ORDER BY m.id DESC
             LIMIT 50"
        );
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function setTyping(int $userId, int $conversationId, bool $isTyping): void
    {
        $this->getConversationSummary($userId, $conversationId);
        $privacy = $this->getPrivacySettings($userId);
        if ((int) $privacy['show_typing'] === 0 || !$isTyping) {
            $this->pdo->prepare('DELETE FROM typing_indicators WHERE conversation_id = ? AND user_id = ?')->execute([$conversationId, $userId]);
            return;
        }
        $expires = time() + 6;
        $this->pdo->prepare(
            'INSERT INTO typing_indicators (conversation_id, user_id, expires_at) VALUES (?, ?, ?)
             ON CONFLICT(conversation_id, user_id) DO UPDATE SET expires_at = excluded.expires_at'
        )->execute([$conversationId, $userId, $expires]);
    }

    public function getTypingUsers(int $userId, int $conversationId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT ti.user_id, COALESCE(up.display_name, up.username, 'User') AS name
             FROM typing_indicators ti
             JOIN users u ON u.id = ti.user_id
             LEFT JOIN user_profiles up ON up.user_id = u.id
             WHERE ti.conversation_id = ? AND ti.user_id != ? AND ti.expires_at >= ?"
        );
        $stmt->execute([$conversationId, $userId, time()]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function updatePresence(int $userId, string $status = 'online'): void
    {
        if (!in_array($status, ['online', 'offline', 'invisible'], true)) {
            $status = 'online';
        }
        $this->pdo->prepare(
            'INSERT INTO user_presence (user_id, status, last_seen_at) VALUES (?, ?, CURRENT_TIMESTAMP)
             ON CONFLICT(user_id) DO UPDATE SET status = excluded.status, last_seen_at = CURRENT_TIMESTAMP'
        )->execute([$userId, $status]);
    }

    public function pollEvents(int $userId, int $afterId = 0): array
    {
        $stmt = $this->pdo->prepare('SELECT id, event_type, payload_json, created_at FROM realtime_event_outbox WHERE target_user_id = ? AND id > ? ORDER BY id ASC LIMIT 50');
        $stmt->execute([$userId, $afterId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['payload'] = json_decode((string) $r['payload_json'], true) ?: [];
            unset($r['payload_json']);
        }
        return $rows;
    }

    public function reportMessage(int $userId, int $messageId, string $reason): array
    {
        $this->requireMessageAccess($userId, $messageId);
        $reason = trim($reason);
        if ($reason === '') {
            throw new RuntimeException('Report reason is required.', 422);
        }
        $this->pdo->prepare("INSERT INTO message_reports (message_id, reporter_user_id, reason, status) VALUES (?, ?, ?, 'open')")
            ->execute([$messageId, $userId, $reason]);
        return ['reported' => true, 'report_id' => (int) $this->pdo->lastInsertId()];
    }

    private function requireMessageAccess(int $userId, int $messageId): array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM messages WHERE id = ?');
        $stmt->execute([$messageId]);
        $msg = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$msg) {
            throw new RuntimeException('Message not found.', 404);
        }
        $this->getConversationSummary($userId, (int) $msg['conversation_id']);
        return $msg;
    }

    private function getMessageById(int $messageId): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT m.*, up.username AS sender_username, COALESCE(up.display_name, up.username, 'User') AS sender_name
             FROM messages m
             JOIN users u ON u.id = m.sender_user_id
             LEFT JOIN user_profiles up ON up.user_id = u.id
             WHERE m.id = ?"
        );
        $stmt->execute([$messageId]);
        $m = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$m) {
            throw new RuntimeException('Message not found.', 404);
        }
        return $this->hydrateMessage($m);
    }

    private function hydrateMessage(array $m): array
    {
        $m['id'] = (int) $m['id'];
        $m['conversation_id'] = (int) $m['conversation_id'];
        $m['sender_user_id'] = (int) $m['sender_user_id'];
        $m['is_pinned'] = (int) ($m['is_pinned'] ?? 0);
        if ($m['deleted_for_everyone_at'] !== null) {
            $m['body'] = '';
            $m['attachments'] = [];
            $m['reactions'] = [];
            return $m;
        }

        $aStmt = $this->pdo->prepare(
            'SELECT mo.id, mo.object_uid, mo.media_type, mo.mime_type, mo.original_size, mo.processing_status, mo.copyright_status
             FROM message_attachments ma
             JOIN media_objects mo ON mo.id = ma.media_object_id
             WHERE ma.message_id = ?'
        );
        $aStmt->execute([$m['id']]);
        $m['attachments'] = $aStmt->fetchAll(PDO::FETCH_ASSOC);

        $rStmt = $this->pdo->prepare('SELECT user_id, reaction FROM message_reactions WHERE message_id = ?');
        $rStmt->execute([$m['id']]);
        $m['reactions'] = $rStmt->fetchAll(PDO::FETCH_ASSOC);

        return $m;
    }

    private function getDirectPeer(int $conversationId, int $userId): ?array
    {
        $stmt = $this->pdo->prepare(
            "SELECT u.id AS user_id, up.username, COALESCE(up.display_name, up.username, 'User') AS display_name, up.profile_photo_id,
                    pr.status AS presence_status, mps.show_online_status
             FROM conversation_participants cp
             JOIN users u ON u.id = cp.user_id
             LEFT JOIN user_profiles up ON up.user_id = u.id
             LEFT JOIN user_presence pr ON pr.user_id = u.id
             LEFT JOIN message_privacy_settings mps ON mps.user_id = u.id
             WHERE cp.conversation_id = ? AND cp.user_id != ?
             LIMIT 1"
        );
        $stmt->execute([$conversationId, $userId]);
        $peer = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$peer) {
            return null;
        }
        if (isset($peer['show_online_status']) && (int) $peer['show_online_status'] === 0) {
            $peer['presence_status'] = 'hidden';
        }
        return $peer;
    }

    private function broadcastConversationEvent(int $conversationId, int $excludeUserId, string $eventType, array $payload): void
    {
        $stmt = $this->pdo->prepare("SELECT user_id FROM conversation_participants WHERE conversation_id = ? AND user_id != ? AND status IN ('active', 'request_pending')");
        $stmt->execute([$conversationId, $excludeUserId]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $targetId) {
            $this->emitEvent((int) $targetId, $eventType, $payload);
        }
    }

    private function emitEvent(int $targetUserId, string $eventType, array $payload): void
    {
        $this->pdo->prepare('INSERT INTO realtime_event_outbox (target_user_id, event_type, payload_json) VALUES (?, ?, ?)')
            ->execute([$targetUserId, $eventType, json_encode($payload, JSON_UNESCAPED_UNICODE)]);
    }

    private function logMemberEvent(int $conversationId, int $actorId, ?int $targetId, string $eventType, array $details): void
    {
        $this->pdo->prepare('INSERT INTO conversation_member_events (conversation_id, actor_user_id, target_user_id, event_type, details_json) VALUES (?, ?, ?, ?, ?)')
            ->execute([$conversationId, $actorId, $targetId, $eventType, json_encode($details, JSON_UNESCAPED_UNICODE)]);
    }
}
