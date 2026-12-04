<?php
// AP Group হিসাব — Telegram স্ক্রিনশট বট (রিলে)
// এই ফাইলে কোনো গোপন তথ্য নেই। বটের টোকেন আর AI কী প্রতিবার ডেটাবেস থেকে আসে,
// আর সেটা পেতে Telegram-এর পাঠানো গোপন হেডার লাগে। ভুল হেডারে কিছুই হয় না।
// সার্ভারে হাতে বসানো হয় (public_html/hisab/tg.php); রিপো থেকে নিজে আপডেট হয় না।
header('Content-Type: application/json; charset=utf-8');
$SB  = 'https://nqhffnciyabqnqrtnrpk.supabase.co';
$KEY = 'sb_publishable_mhwloYGImNXg0QIDzZz9bQ_5gAyYhOo';   // পাবলিক কী, অ্যাপের পাতাতেও আছে
$TG  = 'https://api.telegram.org';
$AI  = 'https://openrouter.ai/api/v1/chat/completions';
$BOT = '';

function out($a, $code = 200) { http_response_code($code); echo json_encode($a); exit; }
function post_json($url, $payload, $headers = array(), $timeout = 60) {
  $ch = curl_init($url);
  curl_setopt_array($ch, array(CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($payload),
    CURLOPT_HTTPHEADER => array_merge(array('Content-Type: application/json'), $headers),
    CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 10));
  $b = curl_exec($ch);
  curl_close($ch);
  if ($b === false) return null;
  return json_decode($b, true);
}
function rpc($fn, $args) {
  global $SB, $KEY;
  return post_json("$SB/rest/v1/rpc/$fn", $args, array("apikey: $KEY", "Authorization: Bearer $KEY"), 20);
}
function tg($method, $params) {
  global $TG, $BOT;
  return post_json("$TG/bot$BOT/$method", $params, array(), 30);
}
function say($chat, $text) { tg('sendMessage', array('chat_id' => $chat, 'text' => $text)); }
function val($a, $k) { return (is_array($a) && isset($a[$k]) && !is_array($a[$k])) ? trim((string)$a[$k]) : ''; }
function taka($n) { $s = number_format((float)$n, 2, '.', ','); return '৳'.preg_replace('/\.00$/', '', $s); }
function last4($s) { $d = preg_replace('/\D/', '', (string)$s); return strlen($d) >= 3 ? substr($d, -4) : ''; }

// ---- গোপন হেডার যাচাই ----
$tok = '';
if (isset($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'])) $tok = $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'];
elseif (isset($_SERVER['HTTP_X_HOOK_TOKEN'])) $tok = $_SERVER['HTTP_X_HOOK_TOKEN'];
if (!preg_match('/^[A-Za-z0-9_-]{32,128}$/', $tok)) out(array('ok' => false), 403);
$cfg = rpc('tg_cfg', array('p_token' => $tok));
if (!is_array($cfg) || empty($cfg['ok']) || empty($cfg['bot_token'])) out(array('ok' => false), 403);
$BOT = $cfg['bot_token'];

// ---- অ্যাপ থেকে: ওয়েবহুক চালু করা ----
if (isset($_GET['setup'])) {
  $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : '';
  if (!preg_match('/^[a-z0-9.-]+(:\d+)?$/i', $host)) out(array('ok' => false, 'error' => 'bad host'), 400);
  $self = 'https://'.$host.strtok($_SERVER['REQUEST_URI'], '?');
  $r  = tg('setWebhook', array('url' => $self, 'secret_token' => $tok, 'allowed_updates' => array('message'), 'drop_pending_updates' => true));
  $me = tg('getMe', array('x' => 1));
  out(array('ok' => is_array($r) && !empty($r['ok']),
    'bot' => (is_array($me) && isset($me['result']['username'])) ? $me['result']['username'] : null,
    'error' => (is_array($r) && isset($r['description'])) ? $r['description'] : (is_array($r) ? null : 'Telegram-এ পৌঁছানো যায়নি')));
}

// ---- Telegram থেকে আসা মেসেজ ----
$up = json_decode(file_get_contents('php://input'), true);
if (!is_array($up) || !isset($up['message']) || !is_array($up['message'])) out(array('ok' => true));
$m    = $up['message'];
$chat = isset($m['chat']['id']) ? $m['chat']['id'] : 0;
$uid  = isset($m['from']['id']) ? $m['from']['id'] : 0;
$mid  = isset($m['message_id']) ? $m['message_id'] : 0;
if (!$chat || !$uid || !$mid || !isset($m['chat']['type']) || $m['chat']['type'] !== 'private') out(array('ok' => true));
$text  = val($m, 'text');
$owner = isset($cfg['owner_id']) ? (string)$cfg['owner_id'] : '';

// মালিক ছাড়া আর কারো কিছু নেওয়া হয় না; শুধু জোড়া লাগানোর কোড চলে
if ($owner === '' || $owner !== (string)$uid) {
  if (!empty($cfg['pairing']) && preg_match('/(?<!\d)(\d{6})\s*$/', $text, $mm)) {
    $name = trim(val($m['from'], 'first_name').' '.val($m['from'], 'last_name'));
    $r = rpc('tg_pair', array('p_token' => $tok, 'p_code' => $mm[1], 'p_user_id' => $uid, 'p_name' => $name));
    if (is_array($r) && !empty($r['ok'])) say($chat, "✅ কানেক্ট হয়েছে। এখন থেকে লেনদেনের স্ক্রিনশট এখানে পাঠান। চাইলে ছবির সাথে এক লাইন নোট লিখে দিতে পারেন।");
    else say($chat, "কোড মেলেনি। অ্যাপের ব্যাংক অটো ট্যাব থেকে কোডটা আবার দেখে পাঠান।");
  } elseif ($owner === '' && !empty($cfg['pairing'])) {
    say($chat, "অ্যাপের ব্যাংক অটো ট্যাবে দেখানো ৬ সংখ্যার কোডটা এখানে পাঠান।");
  }
  out(array('ok' => true));
}

// ---- মালিকের মেসেজ ----
$fileId = '';
if (isset($m['photo']) && is_array($m['photo']) && count($m['photo'])) {
  $p = end($m['photo']);
  $fileId = val($p, 'file_id');
} elseif (isset($m['document']) && is_array($m['document']) && strpos(val($m['document'], 'mime_type'), 'image/') === 0) {
  $fileId = val($m['document'], 'file_id');
}
if ($fileId === '') {
  say($chat, "লেনদেনের স্ক্রিনশটটা ছবি হিসেবে পাঠান, সাথে লিখুন কোন ব্যবসার আর কী খরচ। যেমন: redbox স্টক কেনা");
  out(array('ok' => true));
}
// Telegram একই মেসেজ দুবার পাঠালে দ্বিতীয়বার কিছু করা হয় না
$cl = rpc('tg_claim', array('p_token' => $tok, 'p_msg_id' => $mid));
if ($cl === false) out(array('ok' => true));
if ($cl !== true) { say($chat, "অ্যাপের ডেটাবেসে পৌঁছানো যায়নি। একটু পরে আবার পাঠান।"); out(array('ok' => true)); }

if (empty($cfg['ai_key'])) { say($chat, "অ্যাপের অ্যাডমিন ট্যাবে OpenRouter API কী বসানো নেই, তাই ছবি পড়া যাচ্ছে না।"); out(array('ok' => true)); }

$f = tg('getFile', array('file_id' => $fileId));
$path = (is_array($f) && isset($f['result']['file_path'])) ? $f['result']['file_path'] : '';
if ($path === '' || !preg_match('~^[A-Za-z0-9_./-]+$~', $path)) { say($chat, "ছবিটা নামানো যায়নি। আবার পাঠান।"); out(array('ok' => true)); }
$ch = curl_init("$TG/file/bot$BOT/$path");
curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_CONNECTTIMEOUT => 10));
$img  = curl_exec($ch);
$code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
if ($img === false || $code != 200 || strlen($img) < 500 || strlen($img) > 6000000) { say($chat, "ছবিটা নামানো যায়নি বা খুব বড়। আবার পাঠান।"); out(array('ok' => true)); }
$ext  = strtolower(pathinfo($path, PATHINFO_EXTENSION));
$mime = $ext === 'png' ? 'image/png' : ($ext === 'webp' ? 'image/webp' : 'image/jpeg');

$prompt = "You are reading a screenshot of a completed money transfer or payment from a bank or mobile-banking app in Bangladesh. "
  ."The text may be in Bengali or English. Reply with ONLY one JSON object and no other text:\n"
  ."{\"is_transaction\": true or false, \"direction\": \"out\" or \"in\", \"amount\": number, \"fee\": number or null, "
  ."\"other_name\": string or null, \"other_bank\": string or null, \"other_account\": string or null, "
  ."\"own_bank\": string or null, \"own_account\": string or null, \"datetime\": \"YYYY-MM-DD HH:MM\" or null, "
  ."\"reference\": string or null, \"method\": string or null}\n"
  ."Rules: direction is \"out\" when the app user sent or paid money, \"in\" when the app user received money. "
  ."amount is the transferred amount in BDT without any fee, as a plain number. "
  ."other_* describe the other party: the receiver when direction is out, the sender when direction is in "
  ."(name, bank or wallet such as bKash, Nagad, Rocket, and the account or wallet number exactly as shown). "
  ."own_* describe the app user's own account that the money left from or arrived in. "
  ."Use null for anything not visible. Write all numbers with English digits. Do not guess names. "
  ."If the image is not a transaction receipt or confirmation, reply {\"is_transaction\": false}.";
$ai = post_json($AI, array(
  'model' => !empty($cfg['ai_model']) ? $cfg['ai_model'] : 'openai/gpt-4o-mini',
  'temperature' => 0, 'max_tokens' => 600,
  'messages' => array(array('role' => 'user', 'content' => array(
    array('type' => 'text', 'text' => $prompt),
    array('type' => 'image_url', 'image_url' => array('url' => 'data:'.$mime.';base64,'.base64_encode($img))))))),
  array('Authorization: Bearer '.$cfg['ai_key']), 90);
$txt = (is_array($ai) && isset($ai['choices'][0]['message']['content']) && is_string($ai['choices'][0]['message']['content'])) ? $ai['choices'][0]['message']['content'] : '';
if ($txt === '') {
  $err = (is_array($ai) && isset($ai['error']['message']) && is_string($ai['error']['message'])) ? substr($ai['error']['message'], 0, 300) : 'কোনো উত্তর আসেনি';
  rpc('tg_unclaim', array('p_token' => $tok, 'p_msg_id' => $mid));
  say($chat, "ছবিটা পড়া যায়নি। AI-এর উত্তর: ".$err);
  out(array('ok' => true));
}
$data = preg_match('/\{.*\}/s', $txt, $jm) ? json_decode($jm[0], true) : null;
if (!is_array($data) || empty($data['is_transaction']) || !isset($data['amount']) || !is_numeric($data['amount']) || $data['amount'] <= 0) {
  say($chat, "এই ছবিতে কোনো লেনদেন খুঁজে পাইনি। লেনদেন সফল হওয়ার পাতার পরিষ্কার স্ক্রিনশট পাঠান।");
  out(array('ok' => true));
}

$cap = val($m, 'caption');
$r = rpc('tg_ss_in', array('p_token' => $tok, 'p_user_id' => $uid, 'p_data' => $data, 'p_file_id' => $fileId, 'p_msg_id' => $mid, 'p_caption' => $cap));
if (!is_array($r) || empty($r['ok'])) {
  rpc('tg_unclaim', array('p_token' => $tok, 'p_msg_id' => $mid));
  say($chat, "ছবিটা পড়েছি, কিন্তু অ্যাপে তোলা যায়নি। একটু পরে আবার পাঠান।");
  out(array('ok' => true));
}

// ---- জবাব ----
$in    = val($data, 'direction') === 'in';
$name  = val($data, 'other_name');
$bank  = val($data, 'other_bank');
$acc   = last4(val($data, 'other_account'));
$lines = array("✅ পেয়েছি");
$lines[] = ($in ? "জমা " : "খরচ ").taka($data['amount']).($name !== '' ? ($in ? " ← " : " → ").$name : '');
if ($bank !== '' || $acc !== '') $lines[] = "ব্যাংক: ".trim($bank.($acc !== '' ? " ··".$acc : ''));
if (isset($data['fee']) && is_numeric($data['fee']) && $data['fee'] > 0) $lines[] = "চার্জ: ".taka($data['fee']);
if (val($data, 'reference') !== '') $lines[] = "রেফারেন্স: ".val($data, 'reference');
if ($cap !== '') $lines[] = "নোট: ".$cap;
$BIZ = array('aqua' => 'Aqua Purify', 'redbox' => 'Redbox', 'yeaqqen' => 'YAQQEN');
$p = (isset($r['posted']) && is_array($r['posted'])) ? $r['posted'] : null;
if ($p && isset($p['business'])) {
  $bn = isset($BIZ[$p['business']]) ? $BIZ[$p['business']] : $p['business'];
  $where = (isset($p['direction']) && $p['direction'] === 'in') ? "ক্যাশে জমা হয়েছে" : "খরচে উঠেছে";
  $acct = !empty($p['bank']) ? " (".$p['bank'].")" : (!empty($p['account']) ? " (".$p['account'].")" : '');
  $lines[] = "📒 ".$bn."-এর ".$where.$acct." · ".taka($p['amount']);
  if (!empty($p['fixed'])) $lines[] = "আগে SMS থেকে উঠেছিল, এখন ঠিক করে দিয়েছি।";
  $lines[] = "ভুল হলে অ্যাপের ব্যাংক অটো থেকে ফেরত নিন।";
} elseif (!empty($r['was_done'])) {
  $lines[] = "এই লেনদেন আগেই হিসাবে তোলা ছিল। নামটা সেখানে জুড়ে দিয়েছি।";
} else {
  $lines[] = "কোন ব্যবসার তা বুঝিনি, তাই অ্যাপের অপেক্ষমাণ তালিকায় রাখলাম।";
  $lines[] = "পরেরবার ছবির সাথে লিখুন: aqua / redbox / yaqqen";
}
say($chat, implode("\n", $lines));
out(array('ok' => true));
