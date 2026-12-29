<?php
declare(strict_types=1);

namespace App\Calling;

use App\Messaging\MessagingService;
use App\Social\SocialAuthorization;
use App\Support\Security;
use PDO;
use RuntimeException;

final class CallService
{
    public function __construct(
        private PDO $pdo,
        private SocialAuthorization $auth,
        private MessagingService $messaging
    ) {}

    public function getCallPrivacy(int $userId): array
    {
        $stmt = $this->pdo->prepare('SELECT user_id, who_can_call, updated_at FROM call_privacy_settings WHERE user_id = ?');
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: ['user_id' => $userId, 'who_can_call' => 'followers'];
    }

    public function updateCallPrivacy(int $userId, string $whoCanCall): array
    {
        if (!in_array($whoCanCall, ['everyone', 'followers', 'nobody'], true)) {
            throw new RuntimeException('Invalid who_can_call setting.', 422);
        }
        $this->pdo->prepare(
            'INSERT INTO call_privacy_settings (user_id, who_can_call, updated_at) VALUES (?, ?, CURRENT_TIMESTAMP)
             ON CONFLICT(user_id) DO UPDATE SET who_can_call = excluded.who_can_call, updated_at = CURRENT_TIMESTAMP'
        )->execute([$userId, $whoCanCall]);
        return $this->getCallPrivacy($userId);
    }

    public function getIceServersConfig(): array
    {
        $servers = [];
        $stun = trim((string) (getenv('ALO_STUN_URL') ?: 'stun:stun.l.google.com:19302'));
        if ($stun !== '') {
            $servers[] = ['urls' => $stun];
        }
        $turn = trim((string) (getenv('ALO_TURN_URL') ?: ''));
        if ($turn !== '') {
            $entry = ['urls' => $turn];
            $u = trim((string) (getenv('ALO_TURN_USER') ?: ''));
            $p = trim((string) (getenv('ALO_TURN_PASS') ?: ''));
            if ($u !== '') {
                $entry['username'] = $u;
            }
            if ($p !== '') {
                $entry['credential'] = $p;
            }
            $servers[] = $entry;
        }
        return [
            'iceServers' => $servers,
            'turn_configured' => $turn !== '',
            'sfu_configured' => trim((string) (getenv('ALO_SFU_URL') ?: '')) !== '',
        ];
    }

    public function initiateCall(int $userId, int $conversationId, string $callType = 'audio'): array
    {
        if (!in_array($callType, ['audio', 'video'], true)) {
            throw new RuntimeException('Invalid call_type.', 422);
        }
        $detail = $this->messaging->getConversationDetail($userId, $conversationId, 1);
        $conv = $detail['conversation'];
        if ($conv['participant_status'] !== 'active') {
            throw new RuntimeException('Must be an active participant to initiate a call.', 403);
        }

        $targets = [];
        foreach ($detail['participants'] as $p) {
            $tid = (int) $p['user_id'];
            if ($tid === $userId) {
                continue;
            }
            if ($this->auth->isBlockedBetween($userId, $tid)) {
                if ($conv['type'] === 'direct') {
                    throw new RuntimeException('Call blocked between accounts.', 403);
                }
                continue;
            }
            if ($conv['type'] === 'direct') {
                $priv = $this->getCallPrivacy($tid);
                if ($priv['who_can_call'] === 'nobody') {
                    throw new RuntimeException('Recipient does not accept calls.', 403);
                }
                if ($priv['who_can_call'] === 'followers') {
                    $connected = $this->auth->isFollowingApproved($userId, $tid) || $this->auth->isFollowingApproved($tid, $userId);
                    if (!$connected) {
                        throw new RuntimeException('Only followers can call this user.', 403);
                    }
                }
            }
            $targets[] = $tid;
        }

        if (!$targets) {
            throw new RuntimeException('No eligible participants to call.', 422);
        }

        $this->pdo->beginTransaction();
        try {
            $callUid = Security::uuidV4();
            $this->pdo->prepare("INSERT INTO call_sessions (call_uid, conversation_id, initiator_user_id, call_type, status) VALUES (?, ?, ?, ?, 'ringing')")
                ->execute([$callUid, $conversationId, $userId, $callType]);
            $callId = (int) $this->pdo->lastInsertId();

            $pStmt = $this->pdo->prepare('INSERT INTO call_participants (call_session_id, user_id, status, joined_at) VALUES (?, ?, ?, ?)');
            $pStmt->execute([$callId, $userId, 'joined', gmdate('Y-m-d H:i:s')]);
            foreach ($targets as $tid) {
                $pStmt->execute([$callId, $tid, 'invited', null]);
                $this->pdo->prepare('INSERT INTO realtime_event_outbox (target_user_id, event_type, payload_json) VALUES (?, ?, ?)')
                    ->execute([$tid, 'call.incoming', json_encode(['call_uid' => $callUid, 'conversation_id' => $conversationId, 'initiator_user_id' => $userId, 'call_type' => $callType])]);
            }

            $this->pdo->commit();
            return $this->getCallByUid($userId, $callUid);
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function acceptCall(int $userId, string $callUid): array
    {
        $call = $this->requireCallParticipant($userId, $callUid);
        if (in_array($call['status'], ['ended', 'rejected', 'missed'], true)) {
            throw new RuntimeException('Call is already closed.', 422);
        }
        $this->pdo->prepare("UPDATE call_participants SET status = 'joined', joined_at = COALESCE(joined_at, CURRENT_TIMESTAMP) WHERE call_session_id = ? AND user_id = ?")
            ->execute([(int) $call['id'], $userId]);
        $this->pdo->prepare("UPDATE call_sessions SET status = 'active', connected_at = COALESCE(connected_at, CURRENT_TIMESTAMP) WHERE id = ? AND status = 'ringing'")
            ->execute([(int) $call['id']]);
        $this->notifyPeers((int) $call['id'], $userId, 'call.accepted', ['call_uid' => $callUid, 'user_id' => $userId]);
        return $this->getCallByUid($userId, $callUid);
    }

    public function rejectCall(int $userId, string $callUid): array
    {
        $call = $this->requireCallParticipant($userId, $callUid);
        $this->pdo->prepare("UPDATE call_participants SET status = 'rejected', left_at = CURRENT_TIMESTAMP WHERE call_session_id = ? AND user_id = ?")
            ->execute([(int) $call['id'], $userId]);

        $remStmt = $this->pdo->prepare("SELECT COUNT(*) FROM call_participants WHERE call_session_id = ? AND status IN ('invited', 'joined') AND user_id != ?");
        $remStmt->execute([(int) $call['id'], (int) $call['initiator_user_id']]);
        if ((int) $remStmt->fetchColumn() === 0 && $call['status'] === 'ringing') {
            $this->pdo->prepare("UPDATE call_sessions SET status = 'rejected', ended_at = CURRENT_TIMESTAMP WHERE id = ?")->execute([(int) $call['id']]);
        }
        $this->notifyPeers((int) $call['id'], $userId, 'call.rejected', ['call_uid' => $callUid, 'user_id' => $userId]);
        return $this->getCallByUid($userId, $callUid);
    }

    public function endCall(int $userId, string $callUid): array
    {
        $call = $this->requireCallParticipant($userId, $callUid);
        $this->pdo->prepare("UPDATE call_participants SET status = 'left', left_at = CURRENT_TIMESTAMP WHERE call_session_id = ? AND user_id = ?")
            ->execute([(int) $call['id'], $userId]);

        $duration = 0;
        if (!empty($call['connected_at'])) {
            $duration = max(0, time() - (strtotime((string) $call['connected_at']) ?: time()));
        }
        $newStatus = $call['status'] === 'ringing' ? 'missed' : 'ended';
        $this->pdo->prepare("UPDATE call_sessions SET status = ?, ended_at = CURRENT_TIMESTAMP, duration_seconds = ? WHERE id = ? AND status IN ('ringing', 'active')")
            ->execute([$newStatus, $duration, (int) $call['id']]);

        $this->notifyPeers((int) $call['id'], $userId, 'call.ended', ['call_uid' => $callUid, 'ended_by' => $userId]);
        return $this->getCallByUid($userId, $callUid);
    }

    public function sendSignal(int $userId, string $callUid, int $targetUserId, string $signalType, array $payload): array
    {
        if (!in_array($signalType, ['offer', 'answer', 'ice_candidate', 'hangup'], true)) {
            throw new RuntimeException('Invalid WebRTC signal_type.', 422);
        }
        $call = $this->requireCallParticipant($userId, $callUid);
        $this->requireCallParticipant($targetUserId, $callUid);

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
        $this->pdo->prepare('INSERT INTO call_signals (call_session_id, sender_user_id, target_user_id, signal_type, payload_json) VALUES (?, ?, ?, ?, ?)')
            ->execute([(int) $call['id'], $userId, $targetUserId, $signalType, $json]);
        $sigId = (int) $this->pdo->lastInsertId();

        $this->pdo->prepare('INSERT INTO realtime_event_outbox (target_user_id, event_type, payload_json) VALUES (?, ?, ?)')
            ->execute([$targetUserId, 'call.signal', json_encode(['call_uid' => $callUid, 'signal_id' => $sigId, 'sender_user_id' => $userId, 'signal_type' => $signalType])]);

        return ['signal_id' => $sigId, 'call_uid' => $callUid, 'signal_type' => $signalType];
    }

    public function pollSignals(int $userId, string $callUid, int $afterId = 0): array
    {
        $call = $this->requireCallParticipant($userId, $callUid);
        $stmt = $this->pdo->prepare('SELECT id, sender_user_id, signal_type, payload_json, created_at FROM call_signals WHERE call_session_id = ? AND target_user_id = ? AND id > ? ORDER BY id ASC LIMIT 100');
        $stmt->execute([(int) $call['id'], $userId, $afterId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) {
            $r['id'] = (int) $r['id'];
            $r['payload'] = json_decode((string) $r['payload_json'], true) ?: [];
            unset($r['payload_json']);
        }
        return ['call' => $call, 'signals' => $rows];
    }

    public function getCallByUid(int $userId, string $callUid): array
    {
        $call = $this->requireCallParticipant($userId, $callUid);
        $pStmt = $this->pdo->prepare('SELECT user_id, status, joined_at, left_at FROM call_participants WHERE call_session_id = ?');
        $pStmt->execute([(int) $call['id']]);
        $call['participants'] = $pStmt->fetchAll(PDO::FETCH_ASSOC);
        return $call;
    }

    private function requireCallParticipant(int $userId, string $callUid): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT cs.* FROM call_sessions cs
             JOIN call_participants cp ON cp.call_session_id = cs.id
             WHERE cs.call_uid = ? AND cp.user_id = ?'
        );
        $stmt->execute([$callUid, $userId]);
        $call = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$call) {
            throw new RuntimeException('Call session not found or access denied.', 403);
        }
        return $call;
    }

    private function notifyPeers(int $callSessionId, int $excludeUserId, string $eventType, array $payload): void
    {
        $stmt = $this->pdo->prepare('SELECT user_id FROM call_participants WHERE call_session_id = ? AND user_id != ?');
        $stmt->execute([$callSessionId, $excludeUserId]);
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $tid) {
            $this->pdo->prepare('INSERT INTO realtime_event_outbox (target_user_id, event_type, payload_json) VALUES (?, ?, ?)')
                ->execute([(int) $tid, $eventType, json_encode($payload, JSON_UNESCAPED_UNICODE)]);
        }
    }
}
