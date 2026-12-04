<?php
declare(strict_types=1);
require_once __DIR__ . '/../../src/Models/BackupModel.php';
require_once __DIR__ . '/../../src/Controllers/BackupController.php';
require_once __DIR__ . '/../../src/Controllers/UserController.php';
require_once __DIR__ . '/../../src/Controllers/AuthController.php';
require_once __DIR__ . '/../../src/Controllers/ProgramUpdateController.php';
$root = getenv('SECURITY_EXPORT_FIXTURE');
$localApacheFixture = PHP_SAPI === 'apache2handler' && getenv('SECURITY_EXPORT_ALLOW_APACHE') === '1' &&
    in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1','::1','::ffff:127.0.0.1'], true) && ($_SERVER['HTTP_HOST'] ?? '') === 'localhost';
if ((PHP_SAPI !== 'cli-server' && !$localApacheFixture) || !$root || !is_dir($root)) exit;
$db = new PDO('sqlite:' . $root . '/audit.sqlite', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$db->exec('CREATE TABLE IF NOT EXISTS system_logs (user_id TEXT, action TEXT, module TEXT, description TEXT, old_data TEXT, new_data TEXT)');
SecurityAudit::initialize($db);
SecurityAudit::setActor('fixture-admin');
$action = $_GET['action'] ?? '';
$model = new class extends BackupModel {
    public function __construct() { parent::__construct(null); }
    public function getDatabaseBackupSql() { return '-- fixture SQL only'; }
};
if (in_array($action, ['login','logout','me','protected'], true)) {
    SecurityAudit::setActor(null);
    $db->exec('CREATE TABLE IF NOT EXISTS user (id TEXT PRIMARY KEY, username TEXT, password_hash TEXT, role INTEGER, status INTEGER, is_deleted INTEGER, auth_key TEXT)');
    $db->exec('CREATE TABLE IF NOT EXISTS profile (user_id TEXT, prefix_name TEXT, first_name TEXT, last_name TEXT, avatar TEXT)');
    $db->exec('CREATE TABLE IF NOT EXISTS system_settings (id INTEGER, maintenance_mode INTEGER)');
    if (!(int)$db->query('SELECT COUNT(*) FROM user')->fetchColumn()) {
        $db->prepare('INSERT INTO user VALUES (?,?,?,?,?,?,NULL)')->execute(['fixture-user','fixture-user',password_hash('Fixture-login-password!', PASSWORD_DEFAULT),1,10,0]);
        $db->exec("INSERT INTO profile VALUES ('fixture-user','','Fixture','User','')");
        $db->exec('INSERT INTO system_settings VALUES (1,0)');
    }
    putenv('LOGIN_RATE_DIR=' . $root . '/limits');
    if ($action === 'login') (new AuthController($db))->login();
    elseif ($action === 'me') (new AuthController($db))->getMe();
    elseif ($action === 'protected') { AuthMiddleware::checkToken($db); echo json_encode(['success' => true]); }
    else {
        $user = AuthMiddleware::checkToken($db);
        (new User($db))->revokeSession($user['id']);
        CookieSession::clear();
        SecurityAudit::record('LOGOUT', 'AUTH', 'success', $user['id']);
        echo json_encode(['success' => true]);
    }
} elseif (in_array($action, ['user-status', 'user-create', 'user-update', 'user-delete'], true)) {
    $user = new class {
        public function toggleStatus($id, $status): bool { return $id !== 'last-admin'; }
        public function setLowestSeniority($id): void {}
        public function createUser($data): array { return ['success' => true, 'id' => 'new-fixture', 'message' => 'fixture']; }
        public function updateUser($data): array { return ['success' => true, 'message' => 'fixture']; }
        public function deleteUser($id): bool { return $id !== 'last-admin'; }
    };
    $controller = new UserController($user);
    $method = ['user-status' => 'changeStatus', 'user-create' => 'createUser', 'user-update' => 'updateUser', 'user-delete' => 'deleteUser'][$action];
    $controller->$method();
} elseif ($action === 'update-invalid') {
    // Test only validation; never start the real updater from this fixture.
    (new ProgramUpdateController())->update();
} elseif ($action === 'sql') {
    (new BackupController($model))->downloadSql();
} elseif ($action === 'zip' || $action === 'fail-stream') {
    $controller = $action === 'zip' ? new BackupController($model) : new class($model) extends BackupController {
        protected function streamFile(string $path): int|false { return false; }
    };
    $controller->downloadImages($root . '/backend/public');
} else {
    http_response_code(404);
}
