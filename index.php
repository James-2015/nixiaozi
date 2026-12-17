<?php
session_start();
// ============================================================
// 数据存储层（JSON 文件）
// ============================================================
define('DATA_DIR', __DIR__ . '/data');
if (!is_dir(DATA_DIR)) mkdir(DATA_DIR, 0777, true);

function loadData($name, $default = []) {
    $file = DATA_DIR . '/' . $name . '.json';
    if (!file_exists($file)) return $default;
    $content = file_get_contents($file);
    $data = json_decode($content, true);
    return is_array($data) ? $data : $default;
}

function saveData($name, $data) {
    $file = DATA_DIR . '/' . $name . '.json';
    file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE), LOCK_EX);
}

// 初始化超级管理员 James
$users = loadData('users');
if (!array_filter($users, fn($u) => $u['username'] === 'James')) {
    $users[] = [
        'username' => 'James',
        'password' => password_hash('James', PASSWORD_DEFAULT),
        'role' => 'admin',
        'isSuper' => true,
        'createdAt' => time()
    ];
    saveData('users', $users);
}

// 初始化默认题目
$problems = loadData('problems');
if (count($problems) === 0) {
    $problems[] = [
        'id' => 'p_default_1',
        'title' => 'A + B',
        'difficulty' => 'easy',
        'description' => "输入两个整数 a 和 b，输出 a + b。\n\n请使用「你小子」语言编写代码。",
        'inputFormat' => '一行两个整数 a, b。',
        'outputFormat' => '一个整数，表示 a + b。',
        'sampleInput' => '1 2',
        'sampleOutput' => '3',
        'testcases' => [
            ['input' => '1 2', 'output' => '3'],
            ['input' => '10 20', 'output' => '30'],
            ['input' => '100 200', 'output' => '300']
        ],
        'author' => 'James',
        'createdAt' => time(),
        'updatedAt' => time()
    ];
    $problems[] = [
        'id' => 'p_default_2',
        'title' => 'Hello, 你小子',
        'difficulty' => 'easy',
        'description' => '输出一行 Hello, 你小子!',
        'inputFormat' => '无输入。',
        'outputFormat' => '输出 Hello, 你小子!',
        'sampleInput' => '',
        'sampleOutput' => 'Hello, 你小子!',
        'testcases' => [
            ['input' => '', 'output' => 'Hello, 你小子!']
        ],
        'author' => 'James',
        'createdAt' => time(),
        'updatedAt' => time()
    ];
    saveData('problems', $problems);
}

// ============================================================
// 辅助函数
// ============================================================
function currentUser() {
    if (!isset($_SESSION['username'])) return null;
    $users = loadData('users');
    foreach ($users as $u) {
        if ($u['username'] === $_SESSION['username']) return $u;
    }
    return null;
}
function isAdmin($user) {
    return $user && ($user['role'] === 'admin' || !empty($user['isSuper']));
}
function jsonResponse($data, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// ============================================================
// API 路由处理
// ============================================================
$action = $_POST['action'] ?? $_GET['action'] ?? '';

if ($action !== '') {
    header('Content-Type: application/json; charset=utf-8');

    // ---------- 认证 ----------
    if ($action === 'register') {
        $u = trim($_POST['username'] ?? '');
        $p = $_POST['password'] ?? '';
        $p2 = $_POST['password2'] ?? '';
        if (strlen($u) < 3 || strlen($u) > 16) jsonResponse(['ok' => false, 'msg' => '用户名长度需 3-16 位']);
        if (strlen($p) < 4) jsonResponse(['ok' => false, 'msg' => '密码至少 4 位']);
        if ($p !== $p2) jsonResponse(['ok' => false, 'msg' => '两次密码不一致']);
        $users = loadData('users');
        foreach ($users as $x) if ($x['username'] === $u) jsonResponse(['ok' => false, 'msg' => '用户名已存在']);
        $users[] = [
            'username' => $u,
            'password' => password_hash($p, PASSWORD_DEFAULT),
            'role' => 'user',
            'isSuper' => false,
            'createdAt' => time()
        ];
        saveData('users', $users);
        jsonResponse(['ok' => true, 'msg' => '注册成功']);
    }

    if ($action === 'login') {
        $u = trim($_POST['username'] ?? '');
        $p = $_POST['password'] ?? '';
        $users = loadData('users');
        foreach ($users as $x) {
            if ($x['username'] === $u && password_verify($p, $x['password'])) {
                $_SESSION['username'] = $u;
                jsonResponse(['ok' => true, 'msg' => '登录成功', 'user' => [
                    'username' => $x['username'],
                    'role' => $x['role'],
                    'isSuper' => !empty($x['isSuper'])
                ]]);
            }
        }
        jsonResponse(['ok' => false, 'msg' => '用户名或密码错误']);
    }

    if ($action === 'logout') {
        session_destroy();
        jsonResponse(['ok' => true]);
    }

    if ($action === 'me') {
        $u = currentUser();
        if (!$u) jsonResponse(['ok' => false]);
        jsonResponse(['ok' => true, 'user' => [
            'username' => $u['username'],
            'role' => $u['role'],
            'isSuper' => !empty($u['isSuper'])
        ]]);
    }

    if ($action === 'change_password') {
        $u = currentUser();
        if (!$u) jsonResponse(['ok' => false, 'msg' => '请先登录']);
        $newPass = $_POST['newPassword'] ?? '';
        if (strlen($newPass) < 4) jsonResponse(['ok' => false, 'msg' => '密码至少 4 位']);
        $users = loadData('users');
        foreach ($users as &$x) {
            if ($x['username'] === $u['username']) {
                $x['password'] = password_hash($newPass, PASSWORD_DEFAULT);
            }
        }
        saveData('users', $users);
        jsonResponse(['ok' => true, 'msg' => '密码已修改']);
    }

    // ---------- 题目 ----------
    if ($action === 'get_problems') {
        $problems = loadData('problems');
        $list = array_map(fn($p) => [
            'id' => $p['id'],
            'title' => $p['title'],
            'difficulty' => $p['difficulty'],
            'author' => $p['author'] ?? ''
        ], $problems);
        jsonResponse(['ok' => true, 'problems' => $list]);
    }

    if ($action === 'get_problem') {
        $id = $_POST['id'] ?? $_GET['id'] ?? '';
        $problems = loadData('problems');
        foreach ($problems as $p) {
            if ($p['id'] === $id) jsonResponse(['ok' => true, 'problem' => $p]);
        }
        jsonResponse(['ok' => false, 'msg' => '题目不存在']);
    }

    if ($action === 'save_problem') {
        $u = currentUser();
        if (!isAdmin($u)) jsonResponse(['ok' => false, 'msg' => '无权限']);
        $id = $_POST['id'] ?? '';
        $title = trim($_POST['title'] ?? '');
        if (!$title) jsonResponse(['ok' => false, 'msg' => '请填写题目标题']);
        $tcRaw = trim($_POST['testcases'] ?? '');
        $testcases = [];
        if ($tcRaw) {
            foreach (explode("\n", $tcRaw) as $line) {
                $parts = explode('|', $line, 2);
                if (count($parts) === 2) {
                    $testcases[] = ['input' => trim($parts[0]), 'output' => trim($parts[1])];
                }
            }
        }
        $problems = loadData('problems');
        if ($id) {
            foreach ($problems as &$p) {
                if ($p['id'] === $id) {
                    if (!$u['isSuper'] && ($p['author'] ?? '') !== $u['username']) {
                        jsonResponse(['ok' => false, 'msg' => '只能编辑自己出的题目']);
                    }
                    $p['title'] = $title;
                    $p['difficulty'] = $_POST['difficulty'] ?? 'easy';
                    $p['description'] = $_POST['description'] ?? '';
                    $p['inputFormat'] = $_POST['inputFormat'] ?? '';
                    $p['outputFormat'] = $_POST['outputFormat'] ?? '';
                    $p['sampleInput'] = $_POST['sampleInput'] ?? '';
                    $p['sampleOutput'] = $_POST['sampleOutput'] ?? '';
                    $p['testcases'] = $testcases;
                    $p['updatedAt'] = time();
                    saveData('problems', $problems);
                    jsonResponse(['ok' => true, 'msg' => '题目已更新']);
                }
            }
            jsonResponse(['ok' => false, 'msg' => '题目不存在']);
        } else {
            $problems[] = [
                'id' => 'p_' . time() . '_' . substr(md5(uniqid()), 0, 6),
                'title' => $title,
                'difficulty' => $_POST['difficulty'] ?? 'easy',
                'description' => $_POST['description'] ?? '',
                'inputFormat' => $_POST['inputFormat'] ?? '',
                'outputFormat' => $_POST['outputFormat'] ?? '',
                'sampleInput' => $_POST['sampleInput'] ?? '',
                'sampleOutput' => $_POST['sampleOutput'] ?? '',
                'testcases' => $testcases,
                'author' => $u['username'],
                'createdAt' => time(),
                'updatedAt' => time()
            ];
            saveData('problems', $problems);
            jsonResponse(['ok' => true, 'msg' => '题目已创建']);
        }
    }

    if ($action === 'delete_problem') {
        $u = currentUser();
        if (!isAdmin($u)) jsonResponse(['ok' => false, 'msg' => '无权限']);
        $id = $_POST['id'] ?? '';
        $problems = loadData('problems');
        $newProblems = [];
        $found = false;
        foreach ($problems as $p) {
            if ($p['id'] === $id) {
                $found = true;
                if (!$u['isSuper'] && ($p['author'] ?? '') !== $u['username']) {
                    jsonResponse(['ok' => false, 'msg' => '只能删除自己出的题目']);
                }
                continue;
            }
            $newProblems[] = $p;
        }
        if (!$found) jsonResponse(['ok' => false, 'msg' => '题目不存在']);
        saveData('problems', $newProblems);
        jsonResponse(['ok' => true, 'msg' => '题目已删除']);
    }

    // ---------- 成员管理 ----------
    if ($action === 'get_members') {
        $u = currentUser();
        if (!isAdmin($u)) jsonResponse(['ok' => false, 'msg' => '无权限']);
        $users = loadData('users');
        $list = array_map(fn($x) => [
            'username' => $x['username'],
            'role' => $x['role'],
            'isSuper' => !empty($x['isSuper'])
        ], $users);
        jsonResponse(['ok' => true, 'members' => $list]);
    }

    if ($action === 'add_member') {
        $u = currentUser();
        if (!isAdmin($u)) jsonResponse(['ok' => false, 'msg' => '无权限']);
        $name = trim($_POST['username'] ?? '');
        if (strlen($name) < 3 || strlen($name) > 16) jsonResponse(['ok' => false, 'msg' => '用户名长度 3-16 位']);
        $users = loadData('users');
        foreach ($users as $x) if ($x['username'] === $name) jsonResponse(['ok' => false, 'msg' => '用户名已存在']);
        $users[] = [
            'username' => $name,
            'password' => password_hash('123456', PASSWORD_DEFAULT),
            'role' => 'user',
            'isSuper' => false,
            'createdAt' => time()
        ];
        saveData('users', $users);
        jsonResponse(['ok' => true, 'msg' => '已添加成员，默认密码 123456']);
    }

    if ($action === 'delete_member') {
        $u = currentUser();
        if (!isAdmin($u)) jsonResponse(['ok' => false, 'msg' => '无权限']);
        $name = $_POST['username'] ?? '';
        if ($name === $u['username']) jsonResponse(['ok' => false, 'msg' => '不能删除自己']);
        $users = loadData('users');
        $newUsers = [];
        foreach ($users as $x) {
            if ($x['username'] === $name) {
                if (!empty($x['isSuper'])) jsonResponse(['ok' => false, 'msg' => '不能删除超级管理员']);
                continue;
            }
            $newUsers[] = $x;
        }
        saveData('users', $newUsers);
        jsonResponse(['ok' => true, 'msg' => '已删除成员']);
    }

    if ($action === 'set_role') {
        $u = currentUser();
        if (!isAdmin($u)) jsonResponse(['ok' => false, 'msg' => '无权限']);
        $name = $_POST['username'] ?? '';
        $role = $_POST['role'] ?? 'user';
        $users = loadData('users');
        foreach ($users as &$x) {
            if ($x['username'] === $name) {
                if (!empty($x['isSuper'])) jsonResponse(['ok' => false, 'msg' => '不能修改超级管理员角色']);
                $x['role'] = ($role === 'admin') ? 'admin' : 'user';
                saveData('users', $users);
                jsonResponse(['ok' => true, 'msg' => '角色已更新']);
            }
        }
        jsonResponse(['ok' => false, 'msg' => '成员不存在']);
    }

    // ---------- 排行榜 ----------
    if ($action === 'get_rank') {
        $users = loadData('users');
        $subs = loadData('submissions');
        $stats = [];
        foreach ($users as $u) {
            $acSet = [];
            $total = 0;
            foreach ($subs as $s) {
                if ($s['username'] === $u['username']) {
                    $total++;
                    if (!empty($s['ac'])) $acSet[$s['problemId']] = true;
                }
            }
            $acCount = count($acSet);
            $stats[] = [
                'username' => $u['username'],
                'role' => $u['role'],
                'isSuper' => !empty($u['isSuper']),
                'acCount' => $acCount,
                'totalSubs' => $total,
                'acRate' => $total > 0 ? round($acCount / $total * 100) : 0
            ];
        }
        usort($stats, function($a, $b) {
            if ($b['acCount'] !== $a['acCount']) return $b['acCount'] - $a['acCount'];
            return $a['totalSubs'] - $b['totalSubs'];
        });
        jsonResponse(['ok' => true, 'rank' => $stats]);
    }

    if ($action === 'add_submission') {
        $u = currentUser();
        if (!$u) jsonResponse(['ok' => false, 'msg' => '请先登录']);
        $subs = loadData('submissions');
        $subs[] = [
            'username' => $u['username'],
            'problemId' => $_POST['problemId'] ?? '',
            'passed' => intval($_POST['passed'] ?? 0),
            'total' => intval($_POST['total'] ?? 0),
            'ac' => ($_POST['ac'] ?? '0') === '1',
            'time' => time()
        ];
        saveData('submissions', $subs);
        jsonResponse(['ok' => true]);
    }

    if ($action === 'get_stats') {
        $users = loadData('users');
        $problems = loadData('problems');
        $subs = loadData('submissions');
        jsonResponse(['ok' => true, 'stats' => [
            'users' => count($users),
            'problems' => count($problems),
            'submissions' => count($subs)
        ]]);
    }

    jsonResponse(['ok' => false, 'msg' => '未知 action']);
}
?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>你小子 OJ · PHP 版</title>
<style>
    * { margin:0; padding:0; box-sizing:border-box; font-family:'Segoe UI','Fira Code',monospace; }
    body { background: radial-gradient(circle at 20% 10%, #0d1526, #05080f 90%); min-height:100vh; color:#e2ecff; }
    .top-nav { background: rgba(12,18,30,0.96); border-bottom:1px solid #24344f; padding:0.6rem 1.5rem; display:flex; align-items:center; gap:1.2rem; position:sticky; top:0; z-index:100; backdrop-filter:blur(10px); }
    .logo { font-size:1.2rem; font-weight:700; background:linear-gradient(135deg,#bdd4ff,#8fb5ff); -webkit-background-clip:text; background-clip:text; color:transparent; cursor:pointer; }
    .nav-links { display:flex; gap:1rem; margin-left:1rem; }
    .nav-links a { color:#9ab4e0; text-decoration:none; font-size:0.85rem; padding:0.3rem 0.8rem; border-radius:0.5rem; transition:0.15s; cursor:pointer; }
    .nav-links a:hover, .nav-links a.active { background:#1a2740; color:#fff; }
    .nav-right { margin-left:auto; display:flex; align-items:center; gap:0.8rem; }
    .user-badge { font-size:0.8rem; color:#7ae0b0; background:#1a3a2a; padding:0.25rem 0.8rem; border-radius:1rem; border:1px solid #3a7a5a; }
    .btn-sm { background:#1a2740; border:1px solid #2c4062; color:#b8d4ff; border-radius:0.5rem; padding:0.35rem 0.8rem; font-size:0.78rem; cursor:pointer; transition:0.12s; }
    .btn-sm:hover { background:#24365a; }
    .btn-primary { background:linear-gradient(145deg,#2f5288,#1d3460); border-color:#5a7fc0; color:#fff; font-weight:600; }
    .btn-primary:hover { background:linear-gradient(145deg,#3a66a0,#234580); }
    .btn-danger { background:#3a1a24; border-color:#7a3a4a; color:#ff9eb5; }
    .btn-danger:hover { background:#4d2230; }
    .btn-success { background:#1a3a2a; border-color:#3a7a5a; color:#7ae0b0; }
    .btn-success:hover { background:#2a4a3a; }
    .page { max-width:1400px; margin:1.2rem auto; padding:0 1.5rem; }
    .page.hidden { display:none; }
    .card { background:rgba(12,18,30,0.96); border:1px solid #24344f; border-radius:1rem; padding:1.2rem 1.4rem; margin-bottom:1rem; box-shadow:0 20px 40px rgba(0,0,0,0.5); }
    .card h2 { font-size:1.1rem; color:#bdd4ff; margin-bottom:0.8rem; display:flex; align-items:center; gap:0.5rem; }
    .card h2 .sub { font-size:0.7rem; color:#6a85b0; font-weight:400; }
    .auth-container { max-width:420px; margin:4rem auto; }
    .auth-container .card { padding:2rem; }
    .auth-tabs { display:flex; gap:0.5rem; margin-bottom:1.2rem; }
    .auth-tab { flex:1; padding:0.5rem; text-align:center; border-radius:0.6rem; cursor:pointer; font-size:0.85rem; color:#7e93bd; background:#0f1726; border:1px solid #24344f; }
    .auth-tab.active { background:#2f5288; color:#fff; border-color:#7aa2ff; }
    .form-group { margin-bottom:0.9rem; }
    .form-group label { display:block; font-size:0.75rem; color:#7e93bd; margin-bottom:0.3rem; }
    .form-group input, .form-group select, .form-group textarea { width:100%; background:#0c1220; border:1px solid #2c4062; border-radius:0.5rem; color:#d2e2ff; padding:0.5rem 0.7rem; font-size:0.82rem; outline:none; font-family:'Fira Code',monospace; }
    .form-group input:focus, .form-group select:focus, .form-group textarea:focus { border-color:#6f9aff; }
    .form-group textarea { resize:vertical; min-height:80px; }
    .auth-msg { font-size:0.8rem; text-align:center; margin-top:0.6rem; min-height:1.2rem; }
    .auth-msg.err { color:#ff9eb5; }
    .auth-msg.ok { color:#7ae0b0; }
    .problem-list { display:flex; flex-direction:column; gap:0.6rem; }
    .problem-item { display:flex; align-items:center; gap:1rem; background:#0b101a; border:1px solid #223049; border-radius:0.7rem; padding:0.7rem 1rem; transition:0.15s; cursor:pointer; }
    .problem-item:hover { border-color:#5a7fc0; background:#0e1524; }
    .problem-item .pid { font-size:0.8rem; color:#5a7fc0; font-weight:700; width:3rem; }
    .problem-item .ptitle { font-size:0.9rem; color:#d2e2ff; flex:1; }
    .problem-item .pdiff { font-size:0.7rem; padding:0.15rem 0.6rem; border-radius:1rem; }
    .pdiff.easy { background:#1a3a2a; color:#7ae0b0; }
    .pdiff.medium { background:#3a2a1a; color:#ffcc7a; }
    .pdiff.hard { background:#3b1f2a; color:#ff9eb5; }
    .solve-layout { display:flex; gap:1rem; flex-wrap:wrap; }
    .solve-left { flex:1 1 420px; min-width:300px; }
    .solve-right { flex:1 1 520px; min-width:300px; display:flex; flex-direction:column; gap:0.8rem; }
    .code-editor { width:100%; min-height:360px; background:#0b101a; color:#d2e2ff; border:1px solid #223049; border-radius:0.7rem; padding:0.8rem 1rem; font-family:'Fira Code',monospace; font-size:0.8rem; line-height:1.55; resize:vertical; outline:none; }
    .code-editor:focus { border-color:#6f9aff; }
    .output-view { background:#0b101a; color:#cde0ff; border:1px solid #223049; border-radius:0.7rem; padding:0.8rem 1rem; font-family:'Fira Code',monospace; font-size:0.78rem; line-height:1.55; white-space:pre-wrap; min-height:160px; max-height:400px; overflow:auto; }
    .output-view .ok { color:#7ae0b0; } .output-view .err { color:#ff9eb5; } .output-view .info { color:#8aa4d4; } .output-view .warn { color:#ffcc7a; }
    .solve-actions { display:flex; gap:0.6rem; flex-wrap:wrap; margin-top:0.8rem; }
    .testcase-row { display:flex; gap:0.6rem; align-items:center; flex-wrap:wrap; }
    .testcase-row .tc-result { font-size:0.75rem; padding:0.2rem 0.6rem; border-radius:0.4rem; }
    .tc-result.pass { background:#1a3a2a; color:#7ae0b0; } .tc-result.fail { background:#3b1f2a; color:#ff9eb5; } .tc-result.wait { background:#3a2a1a; color:#ffcc7a; }
    .rank-table { width:100%; border-collapse:collapse; font-size:0.82rem; }
    .rank-table th { text-align:left; color:#7e93bd; font-weight:500; padding:0.5rem 0.8rem; border-bottom:1px solid #223049; font-size:0.72rem; }
    .rank-table td { padding:0.5rem 0.8rem; border-bottom:1px solid #1a2438; color:#cde0ff; }
    .rank-table tr:hover td { background:#0e1524; }
    .rank-table .rank-1 { color:#ffd700; font-weight:700; } .rank-table .rank-2 { color:#c0c0c0; font-weight:600; } .rank-table .rank-3 { color:#cd7f32; font-weight:600; }
    .syntax-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(320px,1fr)); gap:0.8rem; }
    .syntax-card { background:#0b101a; border:1px solid #223049; border-radius:0.7rem; padding:0.8rem 1rem; }
    .syntax-card .orig { font-size:0.82rem; color:#ff9eb5; font-family:'Fira Code',monospace; }
    .syntax-card .arrow { color:#6a85b0; margin:0 0.4rem; }
    .syntax-card .mapped { font-size:0.82rem; color:#7ae0b0; font-family:'Fira Code',monospace; }
    .syntax-card .note { font-size:0.7rem; color:#6a85b0; margin-top:0.3rem; }
    .admin-layout { display:flex; gap:1rem; flex-wrap:wrap; }
    .admin-left { flex:1 1 360px; min-width:280px; }
    .admin-right { flex:1 1 600px; min-width:300px; }
    .member-item { display:flex; align-items:center; gap:0.6rem; background:#0b101a; border:1px solid #223049; border-radius:0.6rem; padding:0.5rem 0.8rem; margin-bottom:0.5rem; }
    .member-item .mname { font-size:0.85rem; color:#d2e2ff; flex:1; }
    .member-item .mrole { font-size:0.7rem; padding:0.15rem 0.6rem; border-radius:1rem; }
    .mrole.admin { background:#3a2a1a; color:#ffcc7a; border:1px solid #7a5a3a; }
    .mrole.user { background:#1a2740; color:#8aa4d4; border:1px solid #2c4062; }
    .member-item button { font-size:0.68rem; padding:0.2rem 0.5rem; }
    .toast { position:fixed; bottom:1.2rem; left:50%; transform:translateX(-50%) translateY(100px); background:#1e3458; color:#e0f0ff; padding:0.5rem 1.4rem; border-radius:3rem; border:1px solid #5f8ae0; font-family:'Fira Code',monospace; font-size:0.75rem; opacity:0; transition:0.22s; pointer-events:none; z-index:999; }
    .toast.show { opacity:1; transform:translateX(-50%) translateY(0); }
    .empty { text-align:center; color:#5f7aa8; font-size:0.8rem; padding:1.5rem; }
    .modal-mask { position:fixed; inset:0; background:rgba(0,0,0,0.7); z-index:200; display:none; justify-content:center; align-items:center; }
    .modal-mask.show { display:flex; }
    .modal { background:#121b2b; border:1px solid #2c4062; border-radius:1rem; padding:1.2rem 1.4rem; max-width:500px; width:90%; max-height:85vh; overflow:auto; }
    .modal h3 { font-size:1rem; color:#bdd4ff; margin-bottom:0.8rem; }
    .modal-actions { display:flex; gap:0.6rem; justify-content:flex-end; margin-top:1rem; }
</style>
</head>
<body>

<div class="top-nav">
    <div class="logo" onclick="showPage('home')">🧭 你小子 OJ</div>
    <div class="nav-links" id="navLinks">
        <a data-page="home" class="active" onclick="showPage('home')">首页</a>
        <a data-page="problems" onclick="showPage('problems')">题目</a>
        <a data-page="rank" onclick="showPage('rank')">排行榜</a>
        <a data-page="syntax" onclick="showPage('syntax')">语法手册</a>
        <a data-page="admin" id="adminNav" style="display:none" onclick="showPage('admin')">管理</a>
    </div>
    <div class="nav-right" id="navRight"></div>
</div>

<div class="page" id="page-auth">
    <div class="auth-container">
        <div class="card">
            <div class="auth-tabs">
                <div class="auth-tab active" id="tabLogin" onclick="switchAuthTab('login')">登录</div>
                <div class="auth-tab" id="tabRegister" onclick="switchAuthTab('register')">注册</div>
            </div>
            <div id="authForm"></div>
            <div class="auth-msg" id="authMsg"></div>
        </div>
    </div>
</div>

<div class="page hidden" id="page-home">
    <div class="card">
        <h2>🏠 欢迎来到你小子 OJ</h2>
        <p style="font-size:0.85rem;color:#8aa4d4;line-height:1.8;">
            这是一个以 C++ 为模板创造的「你小子」编程语言在线评测平台。<br>
            在这里，你可以用 <code style="color:#7ae0b0;">#include &lt;nixiaozi&gt;</code> 和 <code style="color:#7ae0b0;">using namespace nixiaozi;</code> 编写代码，<br>
            用 <code style="color:#7ae0b0;">playgame</code> 代替 <code>int</code>，用 <code style="color:#7ae0b0;">vomit</code> 代替 <code>cout</code>……<br>
            一切语法都变得有趣起来！
        </p>
        <div style="margin-top:1rem; display:flex; gap:0.8rem; flex-wrap:wrap;">
            <button class="btn-sm btn-primary" onclick="showPage('problems')">开始做题</button>
            <button class="btn-sm" onclick="showPage('syntax')">查看语法手册</button>
            <button class="btn-sm" onclick="showPage('rank')">排行榜</button>
        </div>
    </div>
    <div class="card">
        <h2>📊 平台统计</h2>
        <div id="homeStats" style="display:flex; gap:2rem; flex-wrap:wrap; font-size:0.85rem; color:#8aa4d4;"></div>
    </div>
</div>

<div class="page hidden" id="page-problems">
    <div class="card">
        <h2>📋 题目列表 <span class="sub">点击题目开始做题</span></h2>
        <div class="problem-list" id="problemList"></div>
        <div class="empty" id="emptyProblems">暂无题目</div>
    </div>
</div>

<div class="page hidden" id="page-solve">
    <div class="card" id="solveHeader"></div>
    <div class="solve-layout">
        <div class="solve-left">
            <div class="card">
                <h2>📝 题目描述</h2>
                <div id="problemDesc" style="font-size:0.85rem; color:#cde0ff; line-height:1.7; white-space:pre-wrap;"></div>
                <div id="problemSamples" style="margin-top:0.8rem;"></div>
            </div>
        </div>
        <div class="solve-right">
            <div class="card">
                <h2>💻 代码编辑器 <span class="sub">使用「你小子」语言</span></h2>
                <textarea class="code-editor" id="solveCode" spellcheck="false" placeholder="#include &lt;nixiaozi&gt;&#10;using namespace nixiaozi;&#10;&#10;playgame main() {&#10;    ...&#10;}"></textarea>
                <div class="solve-actions">
                    <button class="btn-sm btn-primary" onclick="runSolve()">▶ 运行</button>
                    <button class="btn-sm btn-success" onclick="submitSolve()">🏁 提交评测</button>
                    <button class="btn-sm" onclick="formatSolveCode()">✨ 格式化</button>
                    <button class="btn-sm" onclick="clearSolveOutput()">🗑 清空输出</button>
                    <button class="btn-sm" onclick="showPage('problems')">← 返回题目列表</button>
                </div>
            </div>
            <div class="card">
                <h2>📤 运行输出</h2>
                <div class="output-view" id="solveOutput"></div>
            </div>
            <div class="card" id="solveTestcasesCard" style="display:none;">
                <h2>🧪 评测结果</h2>
                <div id="solveTestcases"></div>
            </div>
        </div>
    </div>
</div>

<div class="page hidden" id="page-rank">
    <div class="card">
        <h2>🏆 做题排行榜 <span class="sub">按通过题目数排序</span></h2>
        <table class="rank-table">
            <thead><tr><th>排名</th><th>用户名</th><th>通过题目</th><th>提交次数</th><th>AC 率</th></tr></thead>
            <tbody id="rankBody"></tbody>
        </table>
        <div class="empty" id="emptyRank">暂无排行数据</div>
    </div>
</div>

<div class="page hidden" id="page-syntax">
    <div class="card">
        <h2>📖 你小子语言语法手册 <span class="sub">C++ → 你小子</span></h2>
        <div class="syntax-grid" id="syntaxGrid"></div>
        <div style="margin-top:1rem; background:#0b101a; border:1px solid #223049; border-radius:0.7rem; padding:0.8rem 1rem;">
            <div style="font-size:0.8rem; color:#bdd4ff; margin-bottom:0.5rem;">示例程序：A + B</div>
            <pre style="font-size:0.78rem; color:#7ae0b0; font-family:'Fira Code',monospace; line-height:1.6; white-space:pre-wrap;">#include &lt;nixiaozi&gt;
using namespace nixiaozi;

playgame main() {
    playgame a, b;
    eat &gt;&gt; a &gt;&gt; b;
    vomit &lt;&lt; a + b &lt;&lt; endl;
    return 0;
}</pre>
        </div>
    </div>
</div>

<div class="page hidden" id="page-admin">
    <div class="admin-layout">
        <div class="admin-left">
            <div class="card">
                <h2>👥 成员管理</h2>
                <div id="memberList"></div>
                <div class="empty" id="emptyMembers">暂无成员</div>
                <div style="margin-top:0.8rem; display:flex; gap:0.5rem;">
                    <input type="text" id="newMemberName" placeholder="新成员用户名" style="flex:1; background:#0c1220; border:1px solid #2c4062; border-radius:0.5rem; color:#d2e2ff; padding:0.4rem 0.6rem; font-size:0.8rem; outline:none;">
                    <button class="btn-sm btn-success" onclick="adminAddMember()">+ 添加成员</button>
                </div>
            </div>
            <div class="card">
                <h2>⚙️ 我的账号</h2>
                <div class="form-group"><label>修改密码</label><input type="password" id="newPasswordInput" placeholder="新密码"></div>
                <button class="btn-sm btn-primary" onclick="changePassword()">修改密码</button>
            </div>
        </div>
        <div class="admin-right">
            <div class="card">
                <h2>📝 题目管理</h2>
                <div style="margin-bottom:0.8rem;">
                    <button class="btn-sm btn-success" onclick="openProblemEditor()">+ 新建题目</button>
                </div>
                <div id="adminProblemList"></div>
                <div class="empty" id="emptyAdminProblems">暂无题目</div>
            </div>
        </div>
    </div>
</div>

<div class="modal-mask" id="problemModal">
    <div class="modal">
        <h3 id="problemModalTitle">新建题目</h3>
        <div class="form-group"><label>题目标题</label><input type="text" id="editProblemTitle"></div>
        <div class="form-group"><label>难度</label><select id="editProblemDiff"><option value="easy">简单</option><option value="medium">中等</option><option value="hard">困难</option></select></div>
        <div class="form-group"><label>题目描述</label><textarea id="editProblemDesc"></textarea></div>
        <div class="form-group"><label>输入格式</label><textarea id="editProblemInput"></textarea></div>
        <div class="form-group"><label>输出格式</label><textarea id="editProblemOutput"></textarea></div>
        <div class="form-group"><label>样例输入</label><textarea id="editProblemSampleIn"></textarea></div>
        <div class="form-group"><label>样例输出</label><textarea id="editProblemSampleOut"></textarea></div>
        <div class="form-group"><label>测试数据（每行一组，格式：输入 | 期望输出）</label><textarea id="editProblemTestcases" style="min-height:100px;"></textarea></div>
        <div class="modal-actions">
            <button class="btn-sm" onclick="closeProblemModal()">取消</button>
            <button class="btn-sm btn-primary" onclick="saveProblem()">保存</button>
        </div>
    </div>
</div>

<div class="toast" id="toast"></div>

<script>
// ============================================================
// 语法映射表
// ============================================================
const SYNTAX_MAP = [
    { orig: '#include <iostream>', mapped: '#include <nixiaozi>', note: '头文件替换' },
    { orig: 'using namespace std;', mapped: 'using namespace nixiaozi;', note: '命名空间替换' },
    { orig: 'int / long', mapped: 'playgame', note: '整型' },
    { orig: 'float', mapped: 'goto8pieces', note: '单精度浮点' },
    { orig: 'double', mapped: 'goto18pieces', note: '双精度浮点' },
    { orig: 'char', mapped: 'closeyoursweetmouth', note: '字符' },
    { orig: 'string', mapped: 'Knixiaozi', note: '字符串' },
    { orig: 'long long', mapped: 'playslope2', note: '长整型' },
    { orig: 'stack', mapped: 'box', note: '栈' },
    { orig: 'queue', mapped: 'line', note: '队列' },
    { orig: 'deque', mapped: 'tube', note: '双端队列' },
    { orig: 'vector', mapped: 'elements', note: '动态数组' },
    { orig: 'map', mapped: 'paper', note: '映射' },
    { orig: 'pair', mapped: 'pear', note: '对' },
    { orig: 'sort', mapped: 'catmario', note: '排序' },
    { orig: 'bool', mapped: 'binary', note: '布尔' },
    { orig: 'if', mapped: 'if', note: '条件（不变）' },
    { orig: 'for', mapped: 'fox', note: '循环' },
    { orig: 'while', mapped: 'when', note: '循环' },
    { orig: 'cin', mapped: 'eat', note: '输入' },
    { orig: 'cout', mapped: 'vomit', note: '输出' }
];

let currentUser = null;
let currentProblem = null;
let authMode = 'login';
let editingProblemId = null;

// ============================================================
// 工具
// ============================================================
function showToast(msg) {
    const t = document.getElementById('toast');
    t.textContent = msg; t.classList.add('show');
    clearTimeout(window._toastT);
    window._toastT = setTimeout(() => t.classList.remove('show'), 2000);
}
function esc(s) {
    return String(s).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
}
async function api(action, data = {}) {
    const fd = new FormData();
    fd.append('action', action);
    for (const k in data) fd.append(k, data[k]);
    const resp = await fetch(location.pathname, { method: 'POST', body: fd });
    return await resp.json();
}

// ============================================================
// 页面切换
// ============================================================
function showPage(name) {
    ['auth','home','problems','solve','rank','syntax','admin'].forEach(p => {
        const el = document.getElementById('page-' + p);
        if (el) el.classList.toggle('hidden', p !== name);
    });
    document.querySelectorAll('.nav-links a').forEach(a => {
        a.classList.toggle('active', a.dataset.page === name);
    });
    if (name === 'home') renderHomeStats();
    if (name === 'problems') renderProblems();
    if (name === 'rank') renderRank();
    if (name === 'syntax') renderSyntax();
    if (name === 'admin') renderAdmin();
}

// ============================================================
// 认证
// ============================================================
function switchAuthTab(mode) {
    authMode = mode;
    document.getElementById('tabLogin').classList.toggle('active', mode === 'login');
    document.getElementById('tabRegister').classList.toggle('active', mode === 'register');
    renderAuthForm();
    document.getElementById('authMsg').textContent = '';
}
function renderAuthForm() {
    const el = document.getElementById('authForm');
    if (authMode === 'login') {
        el.innerHTML = `
            <div class="form-group"><label>用户名</label><input type="text" id="loginUser"></div>
            <div class="form-group"><label>密码</label><input type="password" id="loginPass"></div>
            <button class="btn-sm btn-primary" style="width:100%; padding:0.6rem;" onclick="doLogin()">登录</button>`;
    } else {
        el.innerHTML = `
            <div class="form-group"><label>用户名</label><input type="text" id="regUser"></div>
            <div class="form-group"><label>密码</label><input type="password" id="regPass"></div>
            <div class="form-group"><label>确认密码</label><input type="password" id="regPass2"></div>
            <button class="btn-sm btn-success" style="width:100%; padding:0.6rem;" onclick="doRegister()">注册</button>`;
    }
}
async function doLogin() {
    const u = document.getElementById('loginUser').value.trim();
    const p = document.getElementById('loginPass').value;
    const msg = document.getElementById('authMsg');
    const res = await api('login', { username: u, password: p });
    if (!res.ok) { msg.textContent = res.msg; msg.className = 'auth-msg err'; return; }
    currentUser = res.user;
    msg.textContent = '登录成功！'; msg.className = 'auth-msg ok';
    updateNavUI();
    setTimeout(() => { showPage('home'); showToast('欢迎回来，' + currentUser.username); }, 300);
}
async function doRegister() {
    const u = document.getElementById('regUser').value.trim();
    const p = document.getElementById('regPass').value;
    const p2 = document.getElementById('regPass2').value;
    const msg = document.getElementById('authMsg');
    const res = await api('register', { username: u, password: p, password2: p2 });
    if (!res.ok) { msg.textContent = res.msg; msg.className = 'auth-msg err'; return; }
    msg.textContent = '注册成功！请登录'; msg.className = 'auth-msg ok';
    switchAuthTab('login');
    document.getElementById('loginUser').value = u;
}
async function doLogout() {
    await api('logout');
    currentUser = null;
    updateNavUI();
    showPage('auth');
    showToast('已退出登录');
}
function updateNavUI() {
    const right = document.getElementById('navRight');
    if (currentUser) {
        const roleText = currentUser.isSuper ? '超级管理员' : (currentUser.role === 'admin' ? '管理员' : '普通成员');
        right.innerHTML = `
            <span class="user-badge">${esc(currentUser.username)} · ${roleText}</span>
            <button class="btn-sm" onclick="doLogout()">退出</button>`;
        document.getElementById('adminNav').style.display = (currentUser.role === 'admin' || currentUser.isSuper) ? 'inline-block' : 'none';
    } else {
        right.innerHTML = `<button class="btn-sm btn-primary" onclick="showPage('auth')">登录 / 注册</button>`;
        document.getElementById('adminNav').style.display = 'none';
    }
}

// ============================================================
// 首页统计
// ============================================================
async function renderHomeStats() {
    const res = await api('get_stats');
    if (!res.ok) return;
    document.getElementById('homeStats').innerHTML = `
        <div>👥 用户数：<strong style="color:#bdd4ff">${res.stats.users}</strong></div>
        <div>📋 题目数：<strong style="color:#bdd4ff">${res.stats.problems}</strong></div>
        <div>📨 提交数：<strong style="color:#bdd4ff">${res.stats.submissions}</strong></div>`;
}

// ============================================================
// 题目列表
// ============================================================
async function renderProblems() {
    const res = await api('get_problems');
    const list = document.getElementById('problemList');
    const empty = document.getElementById('emptyProblems');
    if (!res.ok || res.problems.length === 0) {
        list.innerHTML = ''; empty.style.display = 'block'; return;
    }
    empty.style.display = 'none';
    list.innerHTML = res.problems.map((p, idx) => `
        <div class="problem-item" onclick="openSolve('${p.id}')">
            <div class="pid">#${idx + 1}</div>
            <div class="ptitle">${esc(p.title)}</div>
            <div class="pdiff ${p.difficulty}">${p.difficulty === 'easy' ? '简单' : p.difficulty === 'medium' ? '中等' : '困难'}</div>
        </div>`).join('');
}

// ============================================================
// 做题
// ============================================================
async function openSolve(problemId) {
    const res = await api('get_problem', { id: problemId });
    if (!res.ok) { showToast(res.msg); return; }
    currentProblem = res.problem;
    document.getElementById('solveHeader').innerHTML = `
        <h2>📝 ${esc(currentProblem.title)} <span class="pdiff ${currentProblem.difficulty}" style="font-size:0.7rem; margin-left:0.5rem;">${currentProblem.difficulty === 'easy' ? '简单' : currentProblem.difficulty === 'medium' ? '中等' : '困难'}</span></h2>`;
    document.getElementById('problemDesc').textContent = currentProblem.description || '（无描述）';
    document.getElementById('problemSamples').innerHTML = `
        <div style="margin-top:0.8rem; background:#0b101a; border:1px solid #223049; border-radius:0.6rem; padding:0.6rem 0.8rem;">
            <div style="font-size:0.7rem; color:#7e93bd; margin-bottom:0.3rem;">样例输入</div>
            <pre style="font-size:0.78rem; color:#cde0ff; font-family:'Fira Code',monospace; margin:0; white-space:pre-wrap;">${esc(currentProblem.sampleInput || '')}</pre>
        </div>
        <div style="margin-top:0.5rem; background:#0b101a; border:1px solid #223049; border-radius:0.6rem; padding:0.6rem 0.8rem;">
            <div style="font-size:0.7rem; color:#7e93bd; margin-bottom:0.3rem;">样例输出</div>
            <pre style="font-size:0.78rem; color:#cde0ff; font-family:'Fira Code',monospace; margin:0; white-space:pre-wrap;">${esc(currentProblem.sampleOutput || '')}</pre>
        </div>`;
    document.getElementById('solveCode').value = '#include <nixiaozi>\nusing namespace nixiaozi;\n\nplaygame main() {\n    playgame a, b;\n    eat >> a >> b;\n    vomit << a + b << endl;\n    return 0;\n}';
    document.getElementById('solveOutput').innerHTML = '';
    document.getElementById('solveTestcasesCard').style.display = 'none';
    showPage('solve');
}

function convertToCpp(code) {
    let s = code;
    const rules = [
        [/#include\s*<nixiaozi>/g, '#include <iostream>'],
        [/using\s+namespace\s+nixiaozi\s*;/g, 'using namespace std;'],
        [/\bplaygame\b/g, 'int'],
        [/\bgoto8pieces\b/g, 'float'],
        [/\bgoto18pieces\b/g, 'double'],
        [/\bcloseyoursweetmouth\b/g, 'char'],
        [/\bKnixiaozi\b/g, 'string'],
        [/\bplayslope2\b/g, 'long long'],
        [/\bbox\b/g, 'stack'],
        [/\bline\b/g, 'queue'],
        [/\btube\b/g, 'deque'],
        [/\belements\b/g, 'vector'],
        [/\bpaper\b/g, 'map'],
        [/\bpear\b/g, 'pair'],
        [/\bcatmario\b/g, 'sort'],
        [/\bbinary\b/g, 'bool'],
        [/\bfox\b/g, 'for'],
        [/\bwhen\b/g, 'while'],
        [/\beat\b/g, 'cin'],
        [/\bvomit\b/g, 'cout']
    ];
    rules.forEach(([re, rep]) => { s = s.replace(re, rep); });
    return s;
}

function appendSolveLine(text, cls) {
    const output = document.getElementById('solveOutput');
    const span = document.createElement('span');
    if (cls) span.className = cls;
    span.textContent = text;
    output.appendChild(span);
    output.scrollTop = output.scrollHeight;
}
function clearSolveOutput() { document.getElementById('solveOutput').innerHTML = ''; }
function formatSolveCode() {
    const el = document.getElementById('solveCode');
    const lines = el.value.split('\n');
    let level = 0; const out = [];
    for (let raw of lines) {
        const trimmed = raw.trim();
        if (!trimmed) { out.push(''); continue; }
        if (/^[}\)]/.test(trimmed)) level = Math.max(0, level - 1);
        out.push('    '.repeat(level) + trimmed);
        if (/[{\(\[]\s*$/.test(trimmed)) level++;
    }
    el.value = out.join('\n');
    showToast('✨ 已格式化');
}

async function runSolve() {
    const code = document.getElementById('solveCode').value;
    if (!code.trim()) { showToast('代码为空'); return; }
    const output = document.getElementById('solveOutput');
    output.innerHTML = '';
    appendSolveLine('▶ 转换为 C++ 并提交到 Judge0...\n', 'info');
    const cppCode = convertToCpp(code);
    appendSolveLine('--- 转换后的 C++ 代码 ---\n', 'info');
    appendSolveLine(cppCode + '\n', 'cmd');
    try {
        const token = await judgeCreate(cppCode, '1 2');
        appendSolveLine('提交成功，token: ' + token + '\n', 'info');
        const result = await judgePollSingle(token);
        displayJudgeResult(result);
    } catch (e) {
        appendSolveLine('\n[运行异常] ' + e.message, 'err');
    }
}

async function submitSolve() {
    if (!currentUser) { showToast('请先登录'); showPage('auth'); return; }
    const code = document.getElementById('solveCode').value;
    if (!code.trim()) { showToast('代码为空'); return; }
    if (!currentProblem) { showToast('未选择题目'); return; }
    const testcases = currentProblem.testcases || [];
    if (testcases.length === 0) { showToast('该题目暂无测试数据'); return; }

    const tcCard = document.getElementById('solveTestcasesCard');
    const tcEl = document.getElementById('solveTestcases');
    tcCard.style.display = 'block';
    tcEl.innerHTML = testcases.map((t, i) => `
        <div class="testcase-row" id="tc-row-${i}">
            <span style="font-size:0.75rem; color:#7e93bd; width:3rem;">#${i + 1}</span>
            <span class="tc-result wait" id="tc-res-${i}">等待</span>
            <span style="font-size:0.72rem; color:#6a85b0;" id="tc-detail-${i}"></span>
        </div>`).join('');

    const cppCode = convertToCpp(code);
    const t0 = performance.now();
    let passed = 0;

    try {
        const submissions = testcases.map(t => ({
            source_code: cppCode,
            language_id: 105,
            stdin: t.input || ''
        }));
        const tokens = await judgeCreateBatch(submissions);
        const results = await judgePollBatch(tokens);

        for (let i = 0; i < testcases.length; i++) {
            const res = results[i];
            const resEl = document.getElementById('tc-res-' + i);
            const detEl = document.getElementById('tc-detail-' + i);
            if (!res) { resEl.textContent = '无结果'; resEl.className = 'tc-result fail'; continue; }
            if (res.status && res.status.id === 6) {
                resEl.textContent = '编译错误'; resEl.className = 'tc-result fail';
                detEl.textContent = (res.compile_output || '').substring(0, 60);
                continue;
            }
            const actual = (res.stdout || '').trim();
            const expected = (testcases[i].output || '').trim();
            const ok = normalize(actual) === normalize(expected);
            resEl.textContent = ok ? '通过' : '失败';
            resEl.className = 'tc-result ' + (ok ? 'pass' : 'fail');
            detEl.textContent = ok ? '' : `期望: ${expected.substring(0, 40)} 实际: ${actual.substring(0, 40)}`;
            if (ok) passed++;
        }

        const ms = Math.round(performance.now() - t0);
        showToast(`评测完成：${passed}/${testcases.length} 通过（${ms}ms）`);
        if (passed === testcases.length) appendSolveLine(`\n✅ 全部通过！（${ms}ms）`, 'ok');
        else appendSolveLine(`\n❌ ${passed}/${testcases.length} 通过（${ms}ms）`, 'err');

        await api('add_submission', {
            problemId: currentProblem.id,
            passed: passed,
            total: testcases.length,
            ac: passed === testcases.length ? '1' : '0'
        });
    } catch (e) {
        showToast('评测异常：' + e.message);
        appendSolveLine('\n[评测异常] ' + e.message, 'err');
    }
}

function normalize(s) { return String(s || '').trim().replace(/\s+/g, ' '); }

// ============================================================
// Judge0 API
// ============================================================
const JUDGE0_BASE = 'https://ce.judge0.com';
async function judgeCreate(code, stdin) {
    const resp = await fetch(`${JUDGE0_BASE}/submissions?base64_encoded=false&wait=false`, {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ source_code: code, language_id: 105, stdin: stdin || '' })
    });
    if (!resp.ok) throw new Error('提交失败 HTTP ' + resp.status);
    return (await resp.json()).token;
}
async function judgeCreateBatch(submissions) {
    const resp = await fetch(`${JUDGE0_BASE}/submissions/batch?base64_encoded=false`, {
        method: 'POST', headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ submissions })
    });
    if (!resp.ok) throw new Error('批量提交失败 HTTP ' + resp.status);
    return (await resp.json()).map(item => item.token);
}
async function judgePollSingle(token, maxTries = 40) {
    let delay = 50;
    for (let i = 0; i < maxTries; i++) {
        await new Promise(r => setTimeout(r, delay));
        const resp = await fetch(`${JUDGE0_BASE}/submissions/${token}?base64_encoded=false`);
        const data = await resp.json();
        if (data.status && data.status.id >= 3) return data;
        delay = Math.min(delay * 1.4, 800);
    }
    throw new Error('轮询超时');
}
async function judgePollBatch(tokens, maxTries = 40) {
    const tokensStr = tokens.join(',');
    let delay = 100;
    for (let i = 0; i < maxTries; i++) {
        await new Promise(r => setTimeout(r, delay));
        const resp = await fetch(`${JUDGE0_BASE}/submissions/batch?tokens=${tokensStr}&base64_encoded=false`);
        const data = await resp.json();
        const subs = data.submissions || [];
        if (subs.every(s => s.status && s.status.id >= 3) && subs.length === tokens.length) {
            const map = {}; subs.forEach(s => { map[s.token] = s; });
            return tokens.map(t => map[t] || null);
        }
        delay = Math.min(delay * 1.3, 1000);
    }
    throw new Error('批量轮询超时');
}
function displayJudgeResult(data) {
    const status = data.status || {};
    const desc = status.description || '未知状态';
    if (status.id === 3) appendSolveLine('\n✅ ' + desc + '\n', 'ok');
    else if (status.id === 6) appendSolveLine('\n❌ ' + desc + '\n', 'err');
    else appendSolveLine('\n⚠️ ' + desc + '\n', 'err');
    if (data.compile_output) { appendSolveLine('--- 编译输出 ---\n', 'info'); appendSolveLine(data.compile_output); }
    if (data.stdout) { appendSolveLine('--- 标准输出 ---\n', 'info'); appendSolveLine(data.stdout); }
    if (data.stderr) { appendSolveLine('--- 标准错误 ---\n', 'info'); appendSolveLine(data.stderr, 'err'); }
}

// ============================================================
// 排行榜
// ============================================================
async function renderRank() {
    const res = await api('get_rank');
    const body = document.getElementById('rankBody');
    const empty = document.getElementById('emptyRank');
    if (!res.ok || res.rank.length === 0) { body.innerHTML = ''; empty.style.display = 'block'; return; }
    empty.style.display = 'none';
    body.innerHTML = res.rank.map((s, idx) => {
        let rankCls = idx === 0 ? 'rank-1' : idx === 1 ? 'rank-2' : idx === 2 ? 'rank-3' : '';
        const roleTag = s.isSuper ? '👑 超管' : (s.role === 'admin' ? '🛡 管理员' : '');
        return `<tr>
            <td class="${rankCls}">${idx + 1}</td>
            <td>${esc(s.username)} ${roleTag}</td>
            <td>${s.acCount}</td>
            <td>${s.totalSubs}</td>
            <td>${s.acRate}%</td>
        </tr>`;
    }).join('');
}

// ============================================================
// 语法手册
// ============================================================
function renderSyntax() {
    document.getElementById('syntaxGrid').innerHTML = SYNTAX_MAP.map(item => `
        <div class="syntax-card">
            <div class="orig">${esc(item.orig)}</div>
            <div class="arrow">→</div>
            <div class="mapped">${esc(item.mapped)}</div>
            <div class="note">${esc(item.note)}</div>
        </div>`).join('');
}

// ============================================================
// 管理面板
// ============================================================
async function renderAdmin() {
    if (!currentUser || (currentUser.role !== 'admin' && !currentUser.isSuper)) {
        showToast('无权限访问管理面板'); showPage('home'); return;
    }
    renderMemberList();
    renderAdminProblemList();
}
async function renderMemberList() {
    const res = await api('get_members');
    if (!res.ok) return;
    const el = document.getElementById('memberList');
    const empty = document.getElementById('emptyMembers');
    if (res.members.length === 0) { el.innerHTML = ''; empty.style.display = 'block'; return; }
    empty.style.display = 'none';
    el.innerHTML = res.members.map(u => {
        const isSelf = u.username === currentUser.username;
        const roleTag = u.isSuper ? '超级管理员' : (u.role === 'admin' ? '管理员' : '普通成员');
        const roleCls = u.isSuper || u.role === 'admin' ? 'admin' : 'user';
        let btns = '';
        if (!isSelf && !u.isSuper) {
            if (u.role === 'admin') btns += `<button class="btn-sm" onclick="adminSetRole('${esc(u.username)}','user')">设为普通</button>`;
            else btns += `<button class="btn-sm btn-primary" onclick="adminSetRole('${esc(u.username)}','admin')">设为管理员</button>`;
            btns += `<button class="btn-sm btn-danger" onclick="adminDeleteMember('${esc(u.username)}')">删除</button>`;
        }
        return `<div class="member-item">
            <span class="mname">${esc(u.username)} ${isSelf ? '（我）' : ''}</span>
            <span class="mrole ${roleCls}">${roleTag}</span>
            ${btns}
        </div>`;
    }).join('');
}
async function adminAddMember() {
    const name = document.getElementById('newMemberName').value.trim();
    if (!name) { showToast('请输入用户名'); return; }
    const res = await api('add_member', { username: name });
    if (!res.ok) { showToast(res.msg); return; }
    document.getElementById('newMemberName').value = '';
    showToast(res.msg);
    renderMemberList();
}
async function adminDeleteMember(name) {
    if (!confirm('确定删除成员 ' + name + ' ？')) return;
    const res = await api('delete_member', { username: name });
    if (!res.ok) { showToast(res.msg); return; }
    showToast(res.msg);
    renderMemberList();
    renderRank();
}
async function adminSetRole(name, role) {
    const res = await api('set_role', { username: name, role });
    if (!res.ok) { showToast(res.msg); return; }
    showToast(res.msg);
    renderMemberList();
    renderRank();
}
async function changePassword() {
    if (!currentUser) { showToast('请先登录'); return; }
    const newPass = document.getElementById('newPasswordInput').value;
    const res = await api('change_password', { newPassword: newPass });
    if (!res.ok) { showToast(res.msg); return; }
    document.getElementById('newPasswordInput').value = '';
    showToast(res.msg);
}

// ============================================================
// 题目管理
// ============================================================
function openProblemEditor(problemId) {
    if (!currentUser || (currentUser.role !== 'admin' && !currentUser.isSuper)) { showToast('无权限'); return; }
    editingProblemId = problemId || null;
    const modal = document.getElementById('problemModal');
    if (problemId) {
        api('get_problem', { id: problemId }).then(res => {
            if (!res.ok) { showToast(res.msg); return; }
            const p = res.problem;
            document.getElementById('problemModalTitle').textContent = '编辑题目';
            document.getElementById('editProblemTitle').value = p.title || '';
            document.getElementById('editProblemDiff').value = p.difficulty || 'easy';
            document.getElementById('editProblemDesc').value = p.description || '';
            document.getElementById('editProblemInput').value = p.inputFormat || '';
            document.getElementById('editProblemOutput').value = p.outputFormat || '';
            document.getElementById('editProblemSampleIn').value = p.sampleInput || '';
            document.getElementById('editProblemSampleOut').value = p.sampleOutput || '';
            document.getElementById('editProblemTestcases').value = (p.testcases || []).map(t => `${t.input} | ${t.output}`).join('\n');
            modal.classList.add('show');
        });
    } else {
        document.getElementById('problemModalTitle').textContent = '新建题目';
        document.getElementById('editProblemTitle').value = '';
        document.getElementById('editProblemDiff').value = 'easy';
        document.getElementById('editProblemDesc').value = '';
        document.getElementById('editProblemInput').value = '';
        document.getElementById('editProblemOutput').value = '';
        document.getElementById('editProblemSampleIn').value = '';
        document.getElementById('editProblemSampleOut').value = '';
        document.getElementById('editProblemTestcases').value = '';
        modal.classList.add('show');
    }
}
function closeProblemModal() { document.getElementById('problemModal').classList.remove('show'); }
async function saveProblem() {
    const title = document.getElementById('editProblemTitle').value.trim();
    if (!title) { showToast('请填写题目标题'); return; }
    const data = {
        id: editingProblemId || '',
        title,
        difficulty: document.getElementById('editProblemDiff').value,
        description: document.getElementById('editProblemDesc').value,
        inputFormat: document.getElementById('editProblemInput').value,
        outputFormat: document.getElementById('editProblemOutput').value,
        sampleInput: document.getElementById('editProblemSampleIn').value,
        sampleOutput: document.getElementById('editProblemSampleOut').value,
        testcases: document.getElementById('editProblemTestcases').value
    };
    const res = await api('save_problem', data);
    if (!res.ok) { showToast(res.msg); return; }
    closeProblemModal();
    showToast(res.msg);
    renderAdminProblemList();
    renderProblems();
}
async function adminDeleteProblem(id) {
    if (!confirm('确定删除该题目？')) return;
    const res = await api('delete_problem', { id });
    if (!res.ok) { showToast(res.msg); return; }
    showToast(res.msg);
    renderAdminProblemList();
    renderProblems();
}
async function renderAdminProblemList() {
    const res = await api('get_problems');
    if (!res.ok) return;
    const el = document.getElementById('adminProblemList');
    const empty = document.getElementById('emptyAdminProblems');
    if (res.problems.length === 0) { el.innerHTML = ''; empty.style.display = 'block'; return; }
    empty.style.display = 'none';
    el.innerHTML = res.problems.map(p => {
        const canEdit = currentUser.isSuper || p.author === currentUser.username;
        return `<div class="member-item">
            <span class="mname">${esc(p.title)} <span style="font-size:0.68rem; color:#6a85b0;">by ${esc(p.author || '未知')}</span></span>
            <span class="pdiff ${p.difficulty}" style="font-size:0.65rem;">${p.difficulty === 'easy' ? '简单' : p.difficulty === 'medium' ? '中等' : '困难'}</span>
            ${canEdit ? `<button class="btn-sm" onclick="openProblemEditor('${p.id}')">编辑</button>
            <button class="btn-sm btn-danger" onclick="adminDeleteProblem('${p.id}')">删除</button>` : ''}
        </div>`;
    }).join('');
}

// ============================================================
// 初始化
// ============================================================
async function init() {
    renderSyntax();
    // 检查登录态
    const res = await api('me');
    if (res.ok) currentUser = res.user;
    updateNavUI();
    if (currentUser) showPage('home');
    else { showPage('auth'); switchAuthTab('login'); }
    renderAuthForm();
}
init();
</script>
</body>
</html>
