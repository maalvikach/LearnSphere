<?php
// Full-featured PHP To-Do App (No JavaScript) — MySQL version
// Save as index.php and run with: php -S localhost:8000
// BEFORE RUNNING: create a MySQL database and user, then update DB config below.

/*
SQL to create the database (run in MySQL / MariaDB):

CREATE DATABASE todo_app CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'todo_user'@'localhost' IDENTIFIED BY 'strong_password';
GRANT ALL PRIVILEGES ON todo_app.* TO 'todo_user'@'localhost';
FLUSH PRIVILEGES;

Or adapt names as you prefer. The script will create tables automatically if they do not exist.
*/

session_start();

// === CONFIGURE THESE ===
$dbHost = '127.0.0.1';
$dbName = 'todo_app';
$dbUser = 'todo_user';
$dbPass = 'strong_password';
$dsn = "mysql:host={$dbHost};dbname={$dbName};charset=utf8mb4";
// =======================

function getDB(){
    global $dsn, $dbUser, $dbPass;
    static $db = null;
    if ($db === null) {
        try {
            $db = new PDO($dsn, $dbUser, $dbPass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4"
            ]);
        } catch (PDOException $e) {
            // Friendly error for local dev
            echo "<h2>Database connection failed</h2><pre>" . htmlspecialchars($e->getMessage()) . "</pre>";
            exit;
        }
    }
    return $db;
}

function initDB(){
    $db = getDB();
    // Create tables if they don't exist
    $db->exec("CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(191) NOT NULL UNIQUE,
        password VARCHAR(255) NOT NULL,
        created_at DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    $db->exec("CREATE TABLE IF NOT EXISTS categories (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        name VARCHAR(191) NOT NULL,
        color VARCHAR(31) DEFAULT '#9CA3AF',
        UNIQUE (user_id, name),
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

    $db->exec("CREATE TABLE IF NOT EXISTS tasks (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        category_id INT NULL,
        title TEXT NOT NULL,
        details TEXT NULL,
        priority TINYINT NOT NULL DEFAULT 2,
        done TINYINT NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
        FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
}

initDB();
$db = getDB();

// Helpers
function currentUser(){ return $_SESSION['user'] ?? null; }
function requireLogin(){ if(!currentUser()){ header('Location: ?page=login'); exit; } }
function h($s){ return htmlspecialchars($s, ENT_QUOTES); }
function flash($msg){ $_SESSION['flash'] = $msg; }
function getFlash(){ $f = $_SESSION['flash'] ?? null; unset($_SESSION['flash']); return $f; }

// Routing & actions
$page = $_GET['page'] ?? 'home';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    // Registration
    if ($action === 'register') {
        $u = trim($_POST['username'] ?? '');
        $p = $_POST['password'] ?? '';
        if ($u === '' || $p === '') { flash('Username and password required'); header('Location: ?page=register'); exit; }
        $hash = password_hash($p, PASSWORD_DEFAULT);
        try{
            $stmt = $db->prepare('INSERT INTO users (username, password, created_at) VALUES (?, ?, ?)');
            $stmt->execute([$u, $hash, date('Y-m-d H:i:s')]);
            flash('Registered. Please log in.');
            header('Location: ?page=login'); exit;
        } catch (PDOException $e){
            flash('Username taken or DB error'); header('Location: ?page=register'); exit;
        }
    }

    // Login
    if ($action === 'login'){
        $u = trim($_POST['username'] ?? ''); $p = $_POST['password'] ?? '';
        $stmt = $db->prepare('SELECT * FROM users WHERE username = ? LIMIT 1'); $stmt->execute([$u]); $user = $stmt->fetch();
        if ($user && password_verify($p, $user['password'])){ $_SESSION['user'] = ['id'=>$user['id'],'username'=>$user['username']]; flash('Welcome back!'); header('Location: index.php'); exit; }
        flash('Invalid credentials'); header('Location: ?page=login'); exit;
    }

    // Logout
    if ($action === 'logout'){
        unset($_SESSION['user']); flash('Logged out'); header('Location: ?page=login'); exit;
    }

    // Actions that require login
    if (in_array($action, ['add_task','edit_task','delete_task','toggle_task','add_category','delete_category','edit_category','clear_completed'])){
        requireLogin();
        $uid = currentUser()['id'];

        if ($action === 'add_category'){
            $name = trim($_POST['name'] ?? ''); $color = trim($_POST['color'] ?? '#9CA3AF');
            if ($name !== ''){
                $stmt = $db->prepare('INSERT IGNORE INTO categories (user_id, name, color) VALUES (?, ?, ?)');
                $stmt->execute([$uid, $name, $color]);
            }
            header('Location: index.php?page=categories'); exit;
        }

        if ($action === 'edit_category'){
            $cid = (int)($_POST['id'] ?? 0); $name = trim($_POST['name'] ?? ''); $color = trim($_POST['color'] ?? '#9CA3AF');
            if ($cid && $name !== ''){
                $stmt = $db->prepare('UPDATE categories SET name=?, color=? WHERE id=? AND user_id=?');
                $stmt->execute([$name,$color,$cid,$uid]);
            }
            header('Location: index.php?page=categories'); exit;
        }

        if ($action === 'delete_category'){
            $cid = (int)($_POST['id'] ?? 0);
            if ($cid){
                $stmt = $db->prepare('UPDATE tasks SET category_id=NULL WHERE category_id=? AND user_id=?'); $stmt->execute([$cid,$uid]);
                $stmt = $db->prepare('DELETE FROM categories WHERE id=? AND user_id=?'); $stmt->execute([$cid,$uid]);
            }
            header('Location: index.php?page=categories'); exit;
        }

        if ($action === 'add_task'){
            $title = trim($_POST['title'] ?? ''); $details = trim($_POST['details'] ?? ''); $priority = (int)($_POST['priority'] ?? 2); $category = $_POST['category'] ?? null;
            $category = $category === '' ? null : (int)$category;
            if ($title !== ''){
                $stmt = $db->prepare('INSERT INTO tasks (user_id, category_id, title, details, priority, done, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?)');
                $now = date('Y-m-d H:i:s');
                $stmt->execute([$uid, $category, $title, $details, $priority, 0, $now, $now]);
            }
            header('Location: index.php'); exit;
        }

        if ($action === 'edit_task'){
            $id = (int)($_POST['id'] ?? 0); $title = trim($_POST['title'] ?? ''); $details = trim($_POST['details'] ?? ''); $priority = (int)($_POST['priority'] ?? 2); $category = $_POST['category'] ?? null; $category = $category === '' ? null : (int)$category;
            if ($id && $title !== ''){
                $stmt = $db->prepare('UPDATE tasks SET title=?, details=?, priority=?, category_id=?, updated_at=? WHERE id=? AND user_id=?');
                $stmt->execute([$title,$details,$priority,$category,date('Y-m-d H:i:s'),$id,$uid]);
            }
            header('Location: index.php'); exit;
        }

        if ($action === 'delete_task'){
            $id = (int)($_POST['id'] ?? 0);
            if ($id){ $stmt = $db->prepare('DELETE FROM tasks WHERE id=? AND user_id=?'); $stmt->execute([$id,$uid]); }
            header('Location: index.php'); exit;
        }

        if ($action === 'toggle_task'){
            $id = (int)($_POST['id'] ?? 0);
            if ($id){
                $stmt = $db->prepare('UPDATE tasks SET done = CASE WHEN done=1 THEN 0 ELSE 1 END, updated_at=? WHERE id=? AND user_id=?');
                $stmt->execute([date('Y-m-d H:i:s'),$id,$uid]);
            }
            header('Location: index.php'); exit;
        }

        if ($action === 'clear_completed'){
            $stmt = $db->prepare('DELETE FROM tasks WHERE user_id=? AND done=1'); $stmt->execute([$uid]); header('Location: index.php'); exit;
        }
    }
}

// UI rendering (server-side)
function layout($title, $content){
    $user = currentUser();
    $flash = getFlash();
    echo "<!doctype html><html lang=\"en\"><head><meta charset=\"utf-8\"><meta name=\"viewport\" content=\"width=device-width,initial-scale=1\"><title>".h($title)."</title><style>
    body{font-family:Arial,Helvetica,sans-serif;background:#0b1220;color:#e6eef8;padding:20px}
    .wrap{max-width:900px;margin:0 auto;background:#071026;padding:18px;border-radius:10px}
    a{color:#60a5fa;text-decoration:none}
    .top{display:flex;justify-content:space-between;align-items:center}
    .grid{display:grid;grid-template-columns:1fr 300px;gap:16px;margin-top:12px}
    .card{background:#0f1724;padding:12px;border-radius:10px}
    .task{background:#071428;padding:10px;border-radius:8px;margin-bottom:8px}
    .muted{color:#94a3b8}
    form.inline{display:inline}
    .btn{background:#3b82f6;color:#07263a;padding:8px 10px;border-radius:8px;border:none}
    .danger{background:#ef4444;color:#fff;padding:8px 10px;border-radius:8px;border:none}
    input,textarea,select{width:100%;padding:8px;border-radius:6px;border:1px solid #111827;background:#0b1220;color:#e6eef8}
    table{width:100%;border-collapse:collapse}
    th,td{padding:8px;border-bottom:1px solid #071428}
    </style></head><body><div class=\"wrap\">";
    echo "<div class=\"top\"><h1>To‑Do App</h1>";
    if ($user) {
        echo "<div><span class=\"muted\">Logged in as ".h($user['username'])."</span> <form method=\"POST\" class=\"inline\"><button class=\"btn\" name=\"action\" value=\"logout\">Logout</button></form></div>";
    } else {
        echo "<div><a href='?page=login'>Login</a> • <a href='?page=register'>Register</a></div>";
    }
    echo "</div>";
    if ($flash) echo "<p class=\"muted\">".h($flash)."</p>";
    echo "<div class=\"grid\">";
    echo "<div>".$content."</div>";
    echo "<aside class=\"card\"><h3>Quick Links</h3><p><a href=\"index.php\">My Tasks</a><br><a href=\"?page=categories\">Categories</a></p></aside>";
    echo "</div></div></body></html>";
}

// Pages
if ($page === 'register'){
    ob_start();
    echo "<div class=\"card\"><h2>Register</h2><form method=\"POST\"><label>Username<input name=\"username\"></label><label>Password<input type=\"password\" name=\"password\"></label><button class=\"btn\" name=\"action\" value=\"register\">Register</button></form></div>";
    layout('Register', ob_get_clean()); exit;
}

if ($page === 'login'){
    ob_start();
    echo "<div class=\"card\"><h2>Login</h2><form method=\"POST\"><label>Username<input name=\"username\"></label><label>Password<input type=\"password\" name=\"password\"></label><button class=\"btn\" name=\"action\" value=\"login\">Login</button></form></div>";
    layout('Login', ob_get_clean()); exit;
}

if ($page === 'categories'){
    requireLogin();
    $uid = currentUser()['id'];
    $stmt = $db->prepare('SELECT * FROM categories WHERE user_id=? ORDER BY name'); $stmt->execute([$uid]); $cats = $stmt->fetchAll();
    ob_start();
    echo "<div class=\"card\"><h2>Categories</h2><form method=\"POST\"><label>Name<input name=\"name\" required></label><label>Color<input name=\"color\" placeholder=\"#9CA3AF\"></label><button class=\"btn\" name=\"action\" value=\"add_category\">Add</button></form><hr>";
    if ($cats){ echo "<table><tr><th>Name</th><th>Color</th><th>Actions</th></tr>"; foreach($cats as $c){ echo "<tr><td>".h($c['name'])."</td><td>".h($c['color'])."</td><td><form method=\"POST\" class=\"inline\"><input type=\"hidden\" name=\"id\" value=\"".h($c['id'])."\"><button name=\"action\" value=\"delete_category\" class=\"danger\">Delete</button></form></td></tr>"; } echo "</table>"; }
    echo "</div>";
    layout('Categories', ob_get_clean()); exit;
}

// Main tasks page (requires login)
requireLogin();
$uid = currentUser()['id'];
// Filters & pagination
$filter = $_GET['filter'] ?? 'all';
$catFilter = isset($_GET['cat']) ? (int)$_GET['cat'] : null;
$pageNum = max(1, (int)($_GET['p'] ?? 1));
$perPage = 8;
$offset = ($pageNum-1)*$perPage;

$where = ['user_id = ?']; $params = [$uid];
if ($filter === 'active') { $where[] = 'done = 0'; }
if ($filter === 'completed') { $where[] = 'done = 1'; }
if ($catFilter) { $where[] = 'category_id = ?'; $params[] = $catFilter; }
$whereSQL = implode(' AND ', $where);

$totalStmt = $db->prepare("SELECT COUNT(*) FROM tasks WHERE $whereSQL"); $totalStmt->execute($params); $total = $totalStmt->fetchColumn();
$stmt = $db->prepare("SELECT t.*, c.name as category_name, c.color as category_color FROM tasks t LEFT JOIN categories c ON t.category_id=c.id WHERE $whereSQL ORDER BY done ASC, priority DESC, created_at DESC LIMIT ? OFFSET ?");
$paramsForQuery = array_merge($params, [$perPage, $offset]);
$stmt->execute($paramsForQuery);
$tasks = $stmt->fetchAll();

// categories list for forms
$catStmt = $db->prepare('SELECT * FROM categories WHERE user_id=? ORDER BY name'); $catStmt->execute([$uid]); $categories = $catStmt->fetchAll();

ob_start();
// Add task form
echo "<div class=\"card\"><h2>Add Task</h2><form method=\"POST\"><label>Title<input name=\"title\" required></label><label>Details<textarea name=\"details\"></textarea></label><label>Category<select name=\"category\"><option value=\"\">-- none --</option>";
foreach($categories as $c) echo "<option value=\"".h($c['id'])."\">".h($c['name'])."</option>";
echo "</select></label><label>Priority<select name=\"priority\"><option value=\"3\">High</option><option value=\"2\" selected>Normal</option><option value=\"1\">Low</option></select></label><button class=\"btn\" name=\"action\" value=\"add_task\">Add Task</button></form></div>";

// Tasks list
echo "<div class=\"card\"><h2>My Tasks</h2><p class=\"muted\">Showing ".h($filter)."";
if ($catFilter){ $catName = array_values(array_filter($categories, fn($c)=>$c['id']==$catFilter)); echo isset($catName[0])? ' in '.h($catName[0]['name']):''; }
echo "</p>";

if (empty($tasks)) echo "<p class=\"muted\">No tasks found.</p>";
foreach($tasks as $t){
    echo "<div class=\"task\"><div><strong>".h($t['title'])."</strong>";
    if ($t['category_name']) echo " <small style=\"color:{$t['category_color']};background:#071426;padding:2px 6px;border-radius:4px;margin-left:6px;\">".h($t['category_name'])."</small>";
    echo "<div class=\"muted\">".h($t['details'])."</div></div><div>";
    // Toggle
    echo "<form method=\"POST\" class=\"inline\"><input type=\"hidden\" name=\"id\" value=\"".h($t['id'])."\"><button name=\"action\" value=\"toggle_task\" class=\"btn\">".($t['done']? 'Unmark':'Done')."</button></form> ";
    // Edit -> show edit form inline as separate page to keep no-JS
    echo "<form method=\"GET\" class=\"inline\" action=\"index.php\"><input type=\"hidden\" name=\"edit_id\" value=\"".h($t['id'])."\"><button class=\"btn\">Edit</button></form> ";
    // Delete
    echo "<form method=\"POST\" class=\"inline\"><input type=\"hidden\" name=\"id\" value=\"".h($t['id'])."\"><button name=\"action\" value=\"delete_task\" class=\"danger\">Delete</button></form>";
    echo "</div></div>";
}

// Pagination links
$totalPages = (int)ceil($total / $perPage);
if ($totalPages > 1){
    echo "<div class=\"muted\">Pages: ";
    for($i=1;$i<=$totalPages;$i++){
        if ($i == $pageNum) echo " <strong>".$i."</strong> "; else echo " <a href=\"?p=$i&filter=".h($filter).( $catFilter? '&cat='.$catFilter : '' )."\">$i</a> ";
    }
    echo "</div>";
}

// Clear completed
echo "<form method=\"POST\"><button name=\"action\" value=\"clear_completed\" class=\"danger\">Clear Completed Tasks</button></form>";

// Quick filters
echo "<hr><div class=\"muted\">Filter: <a href=\"index.php?filter=all\">All</a> • <a href=\"index.php?filter=active\">Active</a> • <a href=\"index.php?filter=completed\">Completed</a></div>";

// If edit requested, show edit form
$editId = (int)($_GET['edit_id'] ?? 0);
if ($editId){
    $stmt = $db->prepare('SELECT * FROM tasks WHERE id=? AND user_id=?'); $stmt->execute([$editId,$uid]); $et = $stmt->fetch();
    if ($et){
        echo "<hr><h3>Edit Task</h3><form method=\"POST\"><input type=\"hidden\" name=\"id\" value=\"".h($et['id'])."\"><label>Title<input name=\"title\" value=\"".h($et['title'])."\" required></label><label>Details<textarea name=\"details\">".h($et['details'])."</textarea></label><label>Category<select name=\"category\"><option value=\"\">-- none --</option>";
        foreach($categories as $c) echo "<option value=\"".h($c['id'])."\"".($et['category_id']==$c['id']? ' selected':'' ).">".h($c['name'])."</option>";
        echo "</select></label><label>Priority<select name=\"priority\"><option value=\"3\"".($et['priority']==3? ' selected':'').">High</option><option value=\"2\"".($et['priority']==2? ' selected':'').">Normal</option><option value=\"1\"".($et['priority']==1? ' selected':'').">Low</option></select></label><button class=\"btn\" name=\"action\" value=\"edit_task\">Save</button></form>";
    }
}

$content = ob_get_clean();
layout('My Tasks', $content);
exit;
?>
