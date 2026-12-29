<?php
declare(strict_types=1);

namespace App\Messaging;

use App\Support\Security;

final class MessagingViews
{
    public static function renderInbox(
        array $conversations,
        ?array $activeDetail,
        string $filter,
        array $user,
        array $privacySettings,
        string $iceJson = '[]'
    ): string {
        $csrf = Security::e(Security::csrfToken());
        $uid = (int) ($user['user_id'] ?? $user['id'] ?? 0);
        $activeConvId = $activeDetail ? (int) $activeDetail['conversation']['id'] : 0;

        $listHtml = '';
        if (!$conversations) {
            $listHtml = '<div class="muted" style="padding:20px;text-align:center;">No conversations in this folder yet.</div>';
        } else {
            foreach ($conversations as $c) {
                $cid = (int) $c['id'];
                $isActive = $cid === $activeConvId ? 'background:var(--surface-2);border-color:var(--accent);' : '';
                $title = Security::e((string) $c['display_title']);
                $preview = Security::e(mb_substr((string) ($c['last_message_body'] ?: ($c['last_message_type'] ?? 'New conversation')), 0, 48));
                $unread = (int) $c['unread_count'];
                $badge = $unread > 0 ? '<span class="badge" style="background:var(--accent);color:#fff;">' . $unread . '</span>' : '';
                $typeTag = $c['type'] === 'group' ? '<span class="badge">Group</span> ' : '';
                $listHtml .= '<a href="/messages/' . $cid . '" style="display:flex;justify-content:space-between;align-items:center;gap:8px;padding:10px 12px;border:1px solid var(--border);border-radius:10px;text-decoration:none;color:inherit;' . $isActive . '">'
                    . '<div style="min-width:0;">'
                    . '<div style="font-weight:600;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">' . $typeTag . $title . '</div>'
                    . '<div class="muted" style="font-size:.82rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;">' . $preview . '</div>'
                    . '</div>' . $badge . '</a>';
            }
        }

        $threadHtml = '<div class="card" style="padding:32px;text-align:center;"><h3 style="margin-top:0;">Select or Start a Conversation</h3><p class="muted">Choose a thread from the left or start a new direct or group conversation.</p></div>';
        if ($activeDetail) {
            $conv = $activeDetail['conversation'];
            $convTitle = Security::e((string) $conv['display_title']);
            $isGroup = $conv['type'] === 'group';
            $isRequest = $conv['participant_status'] === 'request_pending';

            $msgHtml = '';
            foreach ($activeDetail['messages'] as $m) {
                $mine = (int) $m['sender_user_id'] === $uid;
                $align = $mine ? 'margin-left:auto;background:var(--accent);color:#fff;' : 'background:var(--surface-2);';
                $sender = Security::e((string) ($m['sender_name'] ?? 'User'));
                $deleted = $m['deleted_for_everyone_at'] !== null;
                $bodyText = $deleted ? '<em style="opacity:.7;">Message deleted for everyone</em>' : nl2br(Security::e((string) $m['body']));

                $attHtml = '';
                foreach ($m['attachments'] ?? [] as $att) {
                    $oid = (int) $att['id'];
                    $mtype = (string) $att['media_type'];
                    if ($mtype === 'image') {
                        $attHtml .= '<div style="margin-top:6px;"><img src="/media/object/' . $oid . '" alt="Attachment" style="max-width:240px;border-radius:8px;display:block;"></div>';
                    } elseif ($mtype === 'video') {
                        $attHtml .= '<div style="margin-top:6px;"><video controls src="/media/object/' . $oid . '" style="max-width:260px;border-radius:8px;"></video></div>';
                    } elseif ($mtype === 'audio') {
                        $attHtml .= '<div style="margin-top:6px;"><audio controls src="/media/object/' . $oid . '" style="max-width:240px;"></audio></div>';
                    } else {
                        $attHtml .= '<div style="margin-top:6px;"><a href="/media/object/' . $oid . '" target="_blank" style="color:inherit;text-decoration:underline;">Download Attachment</a></div>';
                    }
                }

                $reactHtml = '';
                if (!empty($m['reactions'])) {
                    $counts = [];
                    foreach ($m['reactions'] as $r) {
                        $counts[$r['reaction']] = ($counts[$r['reaction']] ?? 0) + 1;
                    }
                    foreach ($counts as $em => $cnt) {
                        $reactHtml .= '<span class="badge" style="font-size:.75rem;margin-right:4px;">' . Security::e((string) $em) . ' ' . $cnt . '</span>';
                    }
                }

                $actions = !$deleted ? '<div style="display:flex;gap:6px;margin-top:4px;font-size:.75rem;opacity:.85;">'
                    . '<button type="button" class="btn-link" onclick="msgReact(' . (int) $m['id'] . ',\'👍\')">👍</button>'
                    . '<button type="button" class="btn-link" onclick="msgReact(' . (int) $m['id'] . ',\'❤️\')">❤️</button>'
                    . '<button type="button" class="btn-link" onclick="msgPin(' . (int) $m['id'] . ',' . ($m['is_pinned'] ? 'false' : 'true') . ')">' . ($m['is_pinned'] ? 'Unpin' : 'Pin') . '</button>'
                    . ($mine ? '<button type="button" class="btn-link" onclick="msgDelete(' . (int) $m['id'] . ',\'everyone\')">Delete</button>' : '<button type="button" class="btn-link" onclick="msgDelete(' . (int) $m['id'] . ',\'me\')">Hide</button>')
                    . '</div>' : '';

                $editedTag = $m['edited_at'] ? ' <span style="font-size:.72rem;opacity:.75;">(edited)</span>' : '';
                $msgHtml .= '<div data-msg-id="' . (int) $m['id'] . '" style="max-width:78%;padding:10px 14px;border-radius:12px;' . $align . '">'
                    . '<div style="font-size:.75rem;opacity:.8;margin-bottom:2px;">' . $sender . $editedTag . '</div>'
                    . '<div>' . $bodyText . '</div>'
                    . $attHtml
                    . ($reactHtml ? '<div style="margin-top:6px;">' . $reactHtml . '</div>' : '')
                    . $actions
                    . '</div>';
            }
            if ($msgHtml === '') {
                $msgHtml = '<div class="muted" style="text-align:center;padding:24px;">No messages yet. Say hello!</div>';
            }

            $reqBanner = $isRequest ? '<div class="card" style="background:rgba(245,158,11,.1);border-color:#f59e0b;margin-bottom:12px;display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;">'
                . '<span>Message Request: Accept to move this conversation to your inbox.</span>'
                . '<div style="display:flex;gap:8px;"><button class="btn btn-primary" onclick="respondRequest(' . $activeConvId . ',\'accept\')">Accept</button><button class="btn" onclick="respondRequest(' . $activeConvId . ',\'decline\')">Decline</button></div>'
                . '</div>' : '';

            $callButtons = '<div style="display:flex;gap:6px;flex-wrap:wrap;">'
                . '<button type="button" class="btn" onclick="startAloCall(' . $activeConvId . ',\'audio\')">Audio Call</button>'
                . '<button type="button" class="btn" onclick="startAloCall(' . $activeConvId . ',\'video\')">Video Call</button>'
                . '<button type="button" class="btn" onclick="toggleArchive(' . $activeConvId . ',' . ($conv['is_archived'] ? 'false' : 'true') . ')">' . ($conv['is_archived'] ? 'Unarchive' : 'Archive') . '</button>'
                . '</div>';

            $threadHtml = '<div class="card" style="display:flex;flex-direction:column;gap:12px;">'
                . '<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;border-bottom:1px solid var(--border);padding-bottom:10px;">'
                . '<div><h2 style="margin:0;font-size:1.15rem;">' . $convTitle . '</h2>'
                . '<div class="muted" style="font-size:.82rem;">' . ($isGroup ? count($activeDetail['participants']) . ' members' : 'Direct conversation') . '</div></div>'
                . $callButtons
                . '</div>'
                . $reqBanner
                . '<div id="call-banner" style="display:none;padding:12px;border:1px solid var(--accent);border-radius:10px;background:var(--surface-2);"></div>'
                . '<div id="msg-thread" style="display:flex;flex-direction:column;gap:10px;max-height:420px;overflow-y:auto;padding:4px;">' . $msgHtml . '</div>'
                . '<div id="typing-indicator" class="muted" style="font-size:.8rem;min-height:18px;"></div>'
                . '<form id="msg-send-form" onsubmit="return sendMsg(event,' . $activeConvId . ');" style="display:flex;flex-direction:column;gap:8px;border-top:1px solid var(--border);padding-top:10px;">'
                . '<div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;">'
                . '<input type="file" id="msg-file" style="max-width:230px;" />'
                . '<span id="upload-status" class="muted" style="font-size:.82rem;"></span>'
                . '</div>'
                . '<div style="display:flex;gap:8px;">'
                . '<input type="text" id="msg-input" class="form-input" placeholder="Write a message..." oninput="pingTyping(' . $activeConvId . ')" style="flex:1;" />'
                . '<button type="submit" class="btn btn-primary">Send</button>'
                . '</div></form></div>';
        }

        return '<div class="container" style="max-width:1180px;margin:20px auto;padding:0 16px;">'
            . '<div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:16px;">'
            . '<div><h1 style="margin:0;">Messages</h1><p class="muted" style="margin:4px 0 0;">Private, group, media, and self-hosted WebRTC calling</p></div>'
            . '<div style="display:flex;gap:8px;flex-wrap:wrap;">'
            . '<a class="btn ' . ($filter === 'inbox' ? 'btn-primary' : '') . '" href="/messages">Inbox</a>'
            . '<a class="btn ' . ($filter === 'requests' ? 'btn-primary' : '') . '" href="/messages/requests">Requests</a>'
            . '<a class="btn ' . ($filter === 'archived' ? 'btn-primary' : '') . '" href="/messages?filter=archived">Archived</a>'
            . '<a class="btn" href="/messages/search">Search</a>'
            . '<a class="btn" href="/messages/settings">Privacy Settings</a>'
            . '</div></div>'
            . '<div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(280px,1fr));gap:16px;align-items:start;">'
            . '<div class="card" style="display:flex;flex-direction:column;gap:10px;">'
            . '<form onsubmit="return startDirect(event);" style="display:flex;gap:6px;">'
            . '<input type="number" id="new-dm-user-id" class="form-input" placeholder="User ID to message" min="1" required style="flex:1;" />'
            . '<button type="submit" class="btn btn-primary">Chat</button>'
            . '</form>'
            . '<form onsubmit="return startGroup(event);" style="display:flex;flex-direction:column;gap:6px;padding-bottom:10px;border-bottom:1px solid var(--border);">'
            . '<input type="text" id="new-group-title" class="form-input" placeholder="New group title" />'
            . '<div style="display:flex;gap:6px;"><input type="text" id="new-group-members" class="form-input" placeholder="Member IDs (e.g. 2,3)" style="flex:1;" /><button type="submit" class="btn">Group</button></div>'
            . '</form>'
            . $listHtml
            . '</div>'
            . '<div style="grid-column:span 2 / span 2;">' . $threadHtml . '</div>'
            . '</div></div>'
            . '<script>
const ALO_CSRF = ' . json_encode($csrf) . ';
const ALO_CONV_ID = ' . $activeConvId . ';
const ALO_ICE = ' . $iceJson . ';
let lastEventId = 0;

async function apiPost(url, body) {
  const res = await fetch(url, {
    method: "POST",
    headers: {"Content-Type":"application/json","X-CSRF-Token":ALO_CSRF},
    body: JSON.stringify(Object.assign({csrf_token: ALO_CSRF}, body || {}))
  });
  const data = await res.json();
  if (!res.ok) throw new Error(data.error || "Request failed");
  return data;
}

async function startDirect(e) {
  e.preventDefault();
  const tid = parseInt(document.getElementById("new-dm-user-id").value, 10);
  try {
    const d = await apiPost("/api/v1/messages/conversations/direct", {target_user_id: tid});
    location.href = "/messages/" + d.conversation.id;
  } catch (err) { alert(err.message); }
  return false;
}

async function startGroup(e) {
  e.preventDefault();
  const title = document.getElementById("new-group-title").value.trim();
  const raw = document.getElementById("new-group-members").value.split(",").map(x => parseInt(x.trim(), 10)).filter(Boolean);
  try {
    const d = await apiPost("/api/v1/messages/conversations/group", {title, member_ids: raw});
    location.href = "/messages/" + d.conversation.id;
  } catch (err) { alert(err.message); }
  return false;
}

async function uploadResumable(file) {
  const st = document.getElementById("upload-status");
  st.textContent = "Initiating upload...";
  const init = await apiPost("/api/v1/media/upload/initiate", {
    filename: file.name,
    mime_type: file.type || "application/octet-stream",
    total_size: file.size,
    purpose: "message_attachment"
  });
  const chunkSize = init.chunk_size || 1048576;
  const totalChunks = init.total_chunks || 1;
  for (let i = 0; i < totalChunks; i++) {
    st.textContent = "Uploading chunk " + (i + 1) + "/" + totalChunks + "...";
    const slice = file.slice(i * chunkSize, (i + 1) * chunkSize);
    const fd = new FormData();
    fd.append("chunk", slice);
    fd.append("chunk_index", String(i));
    fd.append("csrf_token", ALO_CSRF);
    const r = await fetch("/api/v1/media/upload/" + encodeURIComponent(init.upload_uid) + "/chunk", {
      method: "POST",
      headers: {"X-CSRF-Token": ALO_CSRF},
      body: fd
    });
    const jd = await r.json();
    if (!r.ok) throw new Error(jd.error || "Chunk upload failed");
  }
  st.textContent = "Finalizing...";
  const fin = await apiPost("/api/v1/media/upload/" + encodeURIComponent(init.upload_uid) + "/finalize", {visibility: "private"});
  st.textContent = "Attached (" + (fin.media.processing_status || "ready") + ")";
  return fin.media.media_object_id || fin.media.id;
}

async function sendMsg(e, convId) {
  e.preventDefault();
  const inp = document.getElementById("msg-input");
  const fileEl = document.getElementById("msg-file");
  const body = inp.value.trim();
  let mediaIds = [];
  try {
    if (fileEl && fileEl.files && fileEl.files[0]) {
      const mid = await uploadResumable(fileEl.files[0]);
      mediaIds.push(mid);
      fileEl.value = "";
    }
    if (!body && mediaIds.length === 0) return false;
    const clientMsgId = (crypto.randomUUID ? crypto.randomUUID() : ("cid_" + Date.now()));
    inp.value = "";
    await apiPost("/api/v1/messages/conversations/" + convId + "/send", {
      body,
      media_object_ids: mediaIds,
      client_message_id: clientMsgId
    });
    location.reload();
  } catch (err) { alert(err.message); }
  return false;
}

async function msgReact(mid, emoji) {
  try { await apiPost("/api/v1/messages/" + mid + "/react", {reaction: emoji}); location.reload(); } catch (e) { alert(e.message); }
}
async function msgPin(mid, pin) {
  try { await apiPost("/api/v1/messages/" + mid + "/pin", {pin}); location.reload(); } catch (e) { alert(e.message); }
}
async function msgDelete(mid, scope) {
  try { await apiPost("/api/v1/messages/" + mid + "/delete", {scope}); location.reload(); } catch (e) { alert(e.message); }
}
async function respondRequest(cid, decision) {
  try { await apiPost("/api/v1/messages/conversations/" + cid + "/request", {decision}); location.reload(); } catch (e) { alert(e.message); }
}
async function toggleArchive(cid, archive) {
  try { await apiPost("/api/v1/messages/conversations/" + cid + "/prefs", {is_archived: archive}); location.href="/messages"; } catch (e) { alert(e.message); }
}
let typingTimer = null;
function pingTyping(cid) {
  clearTimeout(typingTimer);
  typingTimer = setTimeout(() => { apiPost("/api/v1/messages/conversations/" + cid + "/typing", {typing: true}).catch(()=>{}); }, 300);
}

let activeCallUid = null;
async function startAloCall(cid, callType) {
  try {
    const res = await apiPost("/api/v1/calls/initiate", {conversation_id: cid, call_type: callType});
    activeCallUid = res.call.call_uid;
    const b = document.getElementById("call-banner");
    b.style.display = "block";
    b.innerHTML = "<strong>Calling (" + callType + ")...</strong> Status: " + res.call.status + " <button class=\"btn\" onclick=\"endAloCall()\">End Call</button>";
  } catch (e) { alert(e.message); }
}
async function endAloCall() {
  if (!activeCallUid) return;
  try { await apiPost("/api/v1/calls/" + encodeURIComponent(activeCallUid) + "/end", {}); activeCallUid = null; document.getElementById("call-banner").style.display="none"; } catch (e) { alert(e.message); }
}

if (ALO_CONV_ID > 0) {
  setInterval(async () => {
    try {
      const r = await fetch("/api/v1/messages/events?after_id=" + lastEventId);
      if (!r.ok) return;
      const d = await r.json();
      if (d.events && d.events.length) {
        lastEventId = d.events[d.events.length - 1].id;
        for (const ev of d.events) {
          if (ev.payload && ev.payload.conversation_id === ALO_CONV_ID && ev.event_type === "message.new") {
            location.reload();
          }
        }
      }
    } catch (e) {}
  }, 5000);
}
</script>';
    }

    public static function renderSearch(string $query, array $results): string
    {
        $qEsc = Security::e($query);
        $rows = '';
        foreach ($results as $r) {
            $rows .= '<a href="/messages/' . (int) $r['conversation_id'] . '" class="card" style="display:block;text-decoration:none;color:inherit;margin-bottom:10px;">'
                . '<div style="font-weight:600;">' . Security::e((string) $r['sender_name']) . ' <span class="muted" style="font-size:.82rem;">' . Security::e((string) $r['created_at']) . '</span></div>'
                . '<div style="margin-top:4px;">' . Security::e((string) $r['body']) . '</div></a>';
        }
        if ($query !== '' && !$results) {
            $rows = '<div class="card muted">No matching messages found.</div>';
        }
        return '<div class="container" style="max-width:860px;margin:20px auto;padding:0 16px;">'
            . '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;"><h1 style="margin:0;">Search Messages</h1><a class="btn" href="/messages">Back to Inbox</a></div>'
            . '<form method="GET" action="/messages/search" class="card" style="display:flex;gap:8px;margin-bottom:16px;">'
            . '<input type="text" name="q" value="' . $qEsc . '" class="form-input" placeholder="Search your conversations..." style="flex:1;" />'
            . '<button type="submit" class="btn btn-primary">Search</button></form>'
            . $rows . '</div>';
    }

    public static function renderSettings(array $msgPrivacy, array $callPrivacy): string
    {
        $csrf = Security::e(Security::csrfToken());
        $whoMsg = (string) ($msgPrivacy['who_can_message'] ?? 'everyone');
        $whoCall = (string) ($callPrivacy['who_can_call'] ?? 'followers');
        return '<div class="container" style="max-width:760px;margin:20px auto;padding:0 16px;">'
            . '<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:16px;"><h1 style="margin:0;">Messaging & Calling Privacy</h1><a class="btn" href="/messages">Back to Inbox</a></div>'
            . '<form method="POST" action="/messages/settings" class="card" style="display:flex;flex-direction:column;gap:14px;">'
            . '<input type="hidden" name="csrf_token" value="' . $csrf . '">'
            . '<div><label class="form-label">Who can message you</label><select name="who_can_message" class="form-select">'
            . '<option value="everyone"' . ($whoMsg === 'everyone' ? ' selected' : '') . '>Everyone (non-followers go to Requests)</option>'
            . '<option value="followers"' . ($whoMsg === 'followers' ? ' selected' : '') . '>Followers only</option>'
            . '<option value="nobody"' . ($whoMsg === 'nobody' ? ' selected' : '') . '>Nobody</option></select></div>'
            . '<div><label class="form-label">Who can call you</label><select name="who_can_call" class="form-select">'
            . '<option value="everyone"' . ($whoCall === 'everyone' ? ' selected' : '') . '>Everyone</option>'
            . '<option value="followers"' . ($whoCall === 'followers' ? ' selected' : '') . '>Followers only</option>'
            . '<option value="nobody"' . ($whoCall === 'nobody' ? ' selected' : '') . '>Nobody</option></select></div>'
            . '<label><input type="checkbox" name="show_read_receipts" value="1"' . (!empty($msgPrivacy['show_read_receipts']) ? ' checked' : '') . '> Show read receipts</label>'
            . '<label><input type="checkbox" name="show_typing" value="1"' . (!empty($msgPrivacy['show_typing']) ? ' checked' : '') . '> Show typing indicator</label>'
            . '<label><input type="checkbox" name="show_online_status" value="1"' . (!empty($msgPrivacy['show_online_status']) ? ' checked' : '') . '> Show online status</label>'
            . '<div><button type="submit" class="btn btn-primary">Save Settings</button></div></form></div>';
    }
}
