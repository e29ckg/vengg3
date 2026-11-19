<?php
declare(strict_types=1);
ini_set('display_errors', '0');
ini_set('log_errors', '1');
$remote = $_SERVER['REMOTE_ADDR'] ?? '';
$host = strtolower(trim((string)parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST), '[]'));
if (!in_array($remote, ['127.0.0.1', '::1', '::ffff:127.0.0.1'], true) ||
    !in_array($host, ['localhost', '127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('เปิดตัวติดตั้งจาก localhost บนเครื่องเซิร์ฟเวอร์เท่านั้น');
}
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header("Content-Security-Policy: default-src 'none'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; connect-src 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
$root = __DIR__;
$stateDirectory = $root . '/backend/storage/install';
$completed = $stateDirectory . '/installed.lock';
if (is_file($completed)) {
    http_response_code(410);
    header('Content-Type: text/html; charset=utf-8');
    exit('<!doctype html><html lang="th"><meta charset="utf-8"><title>ติดตั้งแล้ว</title><p>ติดตั้งเรียบร้อยแล้ว ตัวติดตั้งถูกปิดใช้งาน</p><a href="./">เข้าสู่ระบบ</a></html>');
}
session_name('vengg3_native_installer');
session_set_cookie_params(['path' => '/vengg3/', 'httponly' => true,
    'secure' => ($_SERVER['HTTPS'] ?? '') === 'on', 'samesite' => 'Strict']);
if (!session_start()) {
    http_response_code(500);
    exit('เปิด PHP session ไม่ได้ ตรวจ session.save_path และสิทธิ์เขียนของบัญชี Apache service');
}
$_SESSION['token'] ??= bin2hex(random_bytes(32));
$token = $_SESSION['token'];
require_once $root . '/deploy/native/web-checks.php';
$action = $_GET['action'] ?? '';
if ($action !== '') {
    header('Content-Type: application/json; charset=utf-8');
    $respond = static function (array $body, int $code = 200): never {
        http_response_code($code);
        echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    };
    if ($action === 'check' && $_SERVER['REQUEST_METHOD'] === 'GET') {
        $respond(nativeInstallerChecks($root));
    }
    if (!in_array($action, ['database', 'finish'], true)) $respond(['ok' => false, 'message' => 'ไม่พบคำสั่ง'], 404);
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !is_string($_POST['token'] ?? null) || !hash_equals($token, $_POST['token'])) {
        $respond(['ok' => false, 'message' => 'คำขอไม่ถูกต้อง กรุณาโหลดหน้าใหม่'], 403);
    }
    session_write_close();
    $lock = false;
    $result = ['ok' => false, 'message' => 'ติดตั้งไม่สำเร็จ กรุณาตรวจ PHP error log และสิทธิ์ไฟล์'];
    $status = 400;
    try {
        if (!is_dir($stateDirectory) && !mkdir($stateDirectory, 0750, true) && !is_dir($stateDirectory)) {
            throw new RuntimeException('สร้างโฟลเดอร์สถานะไม่ได้ ตรวจสิทธิ์ backend/storage');
        }
        $lock = fopen($stateDirectory . '/setup.lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
            $status = 409;
            throw new RuntimeException('มีการติดตั้งกำลังทำงานอยู่ กรุณารอแล้วลองใหม่');
        }
        if (is_file($completed)) {
            $status = 410;
            throw new RuntimeException('ตัวติดตั้งถูกปิดใช้งานแล้ว');
        }
        $report = nativeInstallerChecks($root);
        if (!$report['ok']) throw new RuntimeException('ตรวจความพร้อมให้ผ่านทุกข้อก่อนติดตั้ง');
        if ($action === 'database') {
            if ($report['configured']) throw new RuntimeException('มีค่าฐานข้อมูลอยู่แล้ว ระบบจะไม่เขียนทับ ให้ตรวจฐานเดิมแล้วกดเสร็จสิ้น');
            if (!is_string($_POST['app_admin_password'] ?? null) || !is_string($_POST['confirm_password'] ?? null) ||
                $_POST['app_admin_password'] !== $_POST['confirm_password']) throw new RuntimeException('ยืนยันรหัสผู้ดูแลไม่ตรงกัน');
            foreach (['backend/public/uploads/avatars', 'backend/public/uploads/backups',
                'backend/storage/document-templates', 'backend/storage/security'] as $directory) {
                $path = $root . '/' . $directory;
                if (!is_dir($path) && !mkdir($path, 0750, true) && !is_dir($path)) throw new RuntimeException('สร้างโฟลเดอร์แอปไม่ได้');
            }
            require_once $root . '/deploy/setup-database.php';
            setupDatabase($_POST, $root);
            $result = ['ok' => true, 'message' => 'ฐานข้อมูลและผู้ดูแลพร้อมแล้ว ตรวจ HTTP แล้วกดเสร็จสิ้น'];
        } else {
            if (!$report['database_ready']) throw new RuntimeException('ยังเชื่อมฐานข้อมูลหรือไม่พบผู้ดูแลที่เปิดใช้งาน');
            if (file_put_contents($completed, gmdate(DATE_ATOM) . "\n", LOCK_EX) === false) throw new RuntimeException('บันทึกสถานะติดตั้งไม่ได้');
            $result = ['ok' => true, 'message' => 'ติดตั้งเสร็จแล้ว ตัวติดตั้งถูกปิดใช้งาน'];
        }
        $status = 200;
    } catch (RuntimeException $error) { $result['message'] = $error->getMessage(); }
    catch (Throwable $error) { error_log('Native web installer failed: ' . get_class($error)); }
    finally { if (is_resource($lock)) { flock($lock, LOCK_UN); fclose($lock); } }
    $respond($result, $status);
}
header('Content-Type: text/html; charset=utf-8');
?>
<!doctype html>
<html lang="th"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>ติดตั้ง Vengg3 • Apache/PHP/MySQL</title>
<style>
*{box-sizing:border-box}body{font:16px/1.65 system-ui,sans-serif;background:#f2f5f9;color:#17243a;margin:0}main{max-width:920px;margin:40px auto;padding:0 20px}h1{margin-bottom:6px}h2{font-size:20px}section{background:white;border:1px solid #dde4ee;border-radius:14px;padding:24px;margin:20px 0}p{margin:8px 0}.muted{color:#52627b}.grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}label{display:block;font-weight:600}input,select,button{font:inherit;border-radius:8px;padding:10px 12px}input,select{width:100%;border:1px solid #b8c5d8;background:white}button{border:0;background:#175cc5;color:white;cursor:pointer;margin:12px 8px 0 0}button:disabled{background:#a8b4c7;cursor:default}.ok{color:#086a45}.fail{color:#ae2525}#message{white-space:pre-wrap}ul{padding-left:24px}code{overflow-wrap:anywhere}a{color:#175cc5}[hidden]{display:none!important}@media(max-width:640px){.grid{grid-template-columns:1fr}main{margin:20px auto}}
</style></head><body><main>
<h1>ติดตั้ง Vengg3</h1><p class="muted">Apache + PHP + MySQL แบบแยก • เปิดจาก localhost บนเครื่องเซิร์ฟเวอร์</p>
<section><h2>1. ตรวจความพร้อม</h2><p>ตั้ง Apache/PHP/MySQL และคัดลอกไฟล์ใน payload ให้ครบก่อนใช้หน้านี้ ไม่ต้องมี Node.js, Composer หรือเรียก PowerShell จากหน้าเว็บ</p><button id="check" type="button">ตรวจความพร้อม</button><ul id="checks"></ul><p class="muted" id="phpIni"></p></section>
<section><h2>2. ตั้งค่าฐานข้อมูลและผู้ดูแล</h2><p id="existing" hidden>พบไฟล์ค่าฐานข้อมูลเดิมแล้ว ระบบจะคงค่าและบัญชีเดิม ตรวจการเชื่อมต่อแล้วไปขั้นตอน 3</p>
<form id="databaseForm" autocomplete="off">
<div class="grid"><label>วิธีติดตั้ง<select name="mode" id="mode"><option value="create">สร้างฐานข้อมูลและบัญชีแอปใหม่</option><option value="connect">เชื่อมฐานเดิมที่มีโครงสร้างแล้ว</option></select></label>
<label>โฮสต์ MySQL<input name="db_host" value="127.0.0.1" readonly></label>
<label>พอร์ต MySQL<input name="db_port" type="number" min="1" max="65535" value="3306" required></label>
<label>ชื่อฐานข้อมูล<input name="db_name" value="vengg_db" pattern="[A-Za-z][A-Za-z0-9_]{0,63}" required></label>
<label>บัญชีแอป (ไม่ใช่ root)<input name="db_user" value="vengg_app" pattern="[A-Za-z][A-Za-z0-9_]{0,31}" required></label>
<label>รหัสบัญชีแอป<input name="db_password" type="password" autocomplete="new-password" required></label>
<label>รหัสผู้ดูแลเว็บ admin<input name="app_admin_password" type="password" autocomplete="new-password"></label>
<label>ยืนยันรหัสผู้ดูแล<input name="confirm_password" type="password" autocomplete="new-password"></label></div>
<p class="muted">รหัสบัญชีแอปอย่างน้อย 12 bytes • รหัสผู้ดูแล 12–72 UTF-8 bytes • โหมดเชื่อมฐานเดิมคงผู้ดูแลเดิม ถ้ายังไม่มีผู้ดูแลต้องตั้งรหัสใหม่</p>
<div id="mysqlAdmin" class="grid"><label>บัญชีผู้ดูแล MySQL<input name="admin_user" value="root"></label><label>รหัสผู้ดูแล MySQL<input name="admin_password" type="password" autocomplete="current-password"></label></div>
<p>สร้างใหม่ใช้ได้เฉพาะชื่อฐานและบัญชีที่ยังไม่มี โหมดเชื่อมฐานเดิมจะไม่รัน SQL ตั้งต้น รหัสผู้ดูแล MySQL ใช้เฉพาะตอนสร้างและไม่บันทึกลงไฟล์</p><button id="setup" disabled>ตั้งค่าฐานข้อมูล</button></form></section>
<section><h2>3. ตรวจเว็บและเสร็จสิ้น</h2><p>ตรวจหน้าเว็บ JavaScript, API และการปิดกั้นไฟล์ภายใน ก่อนล็อกตัวติดตั้ง</p><button id="verify" type="button" disabled>ตรวจ HTTP</button><button id="finish" type="button" disabled>เสร็จสิ้นและปิดตัวติดตั้ง</button><ul id="httpChecks"></ul><a id="openApp" href="./" hidden>เข้าสู่ระบบ Vengg3</a></section>
<section aria-live="polite"><p id="message">เริ่มจากกดตรวจความพร้อม</p></section>
</main><script>
const token=<?= json_encode($token, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
const $=id=>document.getElementById(id);let report=null,httpReady=false,busy=false;
function message(text,ok=false){$('message').textContent=text;$('message').className=ok?'ok':'fail'}
function render(list,rows){list.replaceChildren();for(const row of rows){const li=document.createElement('li');li.className=row.ok?'ok':'fail';li.textContent=(row.ok?'ผ่าน: ':'ไม่ผ่าน: ')+row.label+(row.hint?' — '+row.hint:'');list.append(li)}}
function buttons(){ $('check').disabled=busy;$('setup').disabled=busy||!report?.ok||report?.configured;$('verify').disabled=busy||!report?.ok||!report?.database_ready;$('finish').disabled=busy||!httpReady; }
async function request(action,data){const response=await fetch('install-native.php?action='+action,{method:data?'POST':'GET',body:data,cache:'no-store'});const result=await response.json();if(!response.ok)throw Error(result.message||'คำขอไม่สำเร็จ');return result}
async function check(){httpReady=false;report=await request('check');render($('checks'),[...report.checks,{label:'ฐานข้อมูลและผู้ดูแล',ok:report.database_ready,hint:report.database_ready?'':'ตั้งค่าฐานข้อมูลในขั้นตอน 2 หรือแก้ค่าฐานเดิม'}]);$('phpIni').textContent='php.ini ที่ Apache ใช้อยู่: '+report.php_ini;$('existing').hidden=!report.configured;$('databaseForm').hidden=report.configured;buttons()}
async function run(task){if(busy)return;busy=true;buttons();try{await task()}catch(error){message(error.message)}finally{busy=false;buttons()}}
$('check').onclick=()=>run(async()=>{await check();message(report.ok?'ตรวจระบบผ่านแล้ว ดำเนินการขั้นตอนถัดไปได้':'แก้รายการที่ไม่ผ่านแล้วตรวจใหม่',report.ok)});
$('mode').onchange=()=>{$('mysqlAdmin').hidden=$('mode').value!=='create';for(const field of $('mysqlAdmin').querySelectorAll('input'))field.disabled=$('mysqlAdmin').hidden};
$('databaseForm').onsubmit=event=>{event.preventDefault();run(async()=>{const form=event.currentTarget||$('databaseForm');const data=new FormData(form);data.set('token',token);try{const result=await request('database',data);message(result.message,true);await check()}finally{for(const field of form.querySelectorAll('input[type=password]'))field.value=''}})};
$('verify').onclick=()=>run(async()=>{httpReady=false;const rows=[];const page=await fetch('./',{cache:'no-store'});const html=await page.text();rows.push({label:'หน้าเว็บ',ok:page.ok&&html.includes('/vengg3/assets/')});const match=html.match(/src="(\/vengg3\/assets\/[^\"]+\.js)"/);rows.push({label:'JavaScript',ok:!!match&&(await fetch(match[1],{cache:'no-store'})).ok});const api=await fetch('./api?route=test',{cache:'no-store'});rows.push({label:'API และฐานข้อมูล',ok:api.ok&&(await api.json()).status==='success'});for(const path of ['backend/src/config/database.local.php','database.sql','deploy/native/web-checks.php'])rows.push({label:'ปิดกั้น '+path,ok:(await fetch('./'+path,{cache:'no-store'})).status===403});render($('httpChecks'),rows);httpReady=rows.every(row=>row.ok);message(httpReady?'HTTP ผ่านทุกข้อ กดเสร็จสิ้นเพื่อล็อกตัวติดตั้ง':'ยังมีรายการ HTTP ไม่ผ่าน ให้ตรวจ Apache Alias, AllowOverride และ PHP handler',httpReady)});
$('finish').onclick=()=>run(async()=>{if(!httpReady)throw Error('ตรวจ HTTP ก่อน');const data=new FormData();data.set('token',token);const result=await request('finish',data);message(result.message,true);httpReady=false;report=null;$('openApp').hidden=false;$('databaseForm').hidden=true;$('check').hidden=true});
</script></body></html>
