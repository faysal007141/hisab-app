<?php
// AP Group হিসাব — অটো ডিপ্লয়।
// সবসময় GitHub-এর main ব্রাঞ্চের সর্বশেষ index.html বসায়। অনুরোধে পাঠানো কোনো তথ্য
// (sha ইত্যাদি) ব্যবহার করে না — কারণ অন্যের fork-এর commit-ও এই রিপোর ঠিকানা দিয়ে খোলা যায়।
// এই ফাইল সার্ভারে হাতে বসানো হয় (public_html/hisab/deploy.php); রিপো থেকে নিজে আপডেট হয় না।
header('Content-Type: text/plain; charset=utf-8');
$dir  = __DIR__;
$repo = 'faysal007141/hisab-app';
$lock = $dir.'/.deploy_last';
if (file_exists($lock) && time() - filemtime($lock) < 10) { echo "wait"; exit; }
@touch($lock);

function gh_fetch($url) {
  $ch = curl_init($url);
  curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => false, CURLOPT_TIMEOUT => 25,
    CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_USERAGENT => 'git/2.40.0', CURLOPT_HTTPHEADER => array('Cache-Control: no-cache')));
  $b = curl_exec($ch);
  $c = curl_getinfo($ch, CURLINFO_HTTP_CODE);
  curl_close($ch);
  return array($c, $b === false ? '' : $b);
}

// ১) main ব্রাঞ্চ এখন কোন commit-এ আছে — সরাসরি GitHub-এর কাছ থেকে
list($c, $refs) = gh_fetch("https://github.com/$repo.git/info/refs?service=git-upload-pack");
if ($c != 200 || !preg_match('~([0-9a-f]{40}) refs/heads/main[\x00\n]~', $refs, $m)) {
  http_response_code(502); echo "ref lookup failed"; exit;
}
$sha = $m[1];

// ২) ঠিক সেই commit-এর index.html
list($c, $html) = gh_fetch("https://raw.githubusercontent.com/$repo/$sha/index.html");
if ($c != 200 || strlen($html) < 100000 || strpos($html, '</html>') === false) {
  http_response_code(502); echo "fetch failed"; exit;
}
$tmp = $dir.'/index.html.tmp';
if (file_put_contents($tmp, $html) === false || !rename($tmp, $dir.'/index.html')) {
  http_response_code(500); echo "write failed"; exit;
}
// ৩) একই commit-এর বটের ফাইল (server/tg.php) — যাচাই করে তবেই বসানো
$tgNote = '';
list($c, $tg) = gh_fetch("https://raw.githubusercontent.com/$repo/$sha/server/tg.php");
if ($c == 200 && strpos($tg, '<?php') === 0 && strpos($tg, 'AP Group হিসাব — Telegram') !== false && strlen($tg) < 60000) {
  $t2 = $dir.'/tg.php.tmp';
  if (file_put_contents($t2, $tg) !== false && rename($t2, $dir.'/tg.php')) $tgNote = ' tg '.strlen($tg);
}
@file_put_contents(dirname(dirname($dir)).'/hisab-deploy.log', date('c').' '.$sha.' '.strlen($html).$tgNote."\n", FILE_APPEND);
echo "ok ".$sha." ".strlen($html).$tgNote;
