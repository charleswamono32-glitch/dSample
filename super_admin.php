<?php
session_start();

define('SA_USERNAME', 'dschools');
define('SA_PASSWORD', 'Rosemary');

// ── LOGOUT ──
if (isset($_GET['logout'])) {
    session_destroy();
    header("Location: super_admin.php");
    exit;
}

// ── HANDLE LOGIN ──
$login_error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['sa_login'])) {
    $u = trim($_POST['sa_username'] ?? '');
    $p = $_POST['sa_password'] ?? '';
    if ($u === SA_USERNAME && $p === SA_PASSWORD) {
        $_SESSION['sa_logged_in'] = true;
        header("Location: super_admin.php");
        exit;
    } else {
        $login_error = "Incorrect username or password. Please try again.";
    }
}

$logged_in = !empty($_SESSION['sa_logged_in']);
$msg = ''; $msgType = '';
$schools = [];

if ($logged_in) {
    $conn = mysqli_connect("localhost","root","","dschools");
    if (!$conn) die("DB connection failed: " . mysqli_connect_error());

    // ── Reliable absolute base path (works on XAMPP/WAMP) ──
    define('SA_BASE', rtrim(str_replace('\\','/', dirname(__FILE__)), '/'));

    // ── Ensure status column exists safely ──
    $col_check = mysqli_query($conn, "SHOW COLUMNS FROM school LIKE 'status'");
    if ($col_check && mysqli_num_rows($col_check) === 0) {
        mysqli_query($conn, "ALTER TABLE school ADD COLUMN status ENUM('active','inactive') NOT NULL DEFAULT 'active'");
    }

    // ── Ensure school_type column exists ──
    $col_type = mysqli_query($conn, "SHOW COLUMNS FROM school LIKE 'school_type'");
    if ($col_type && mysqli_num_rows($col_type) === 0) {
        mysqli_query($conn, "ALTER TABLE school ADD COLUMN school_type VARCHAR(50) NULL DEFAULT 'Secondary'");
    }

    // ── TOGGLE ACTIVE / INACTIVE ──
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_status') {
        $t_id     = (int)($_POST['school_id'] ?? 0);
        $t_status = ($_POST['new_status'] ?? '') === 'active' ? 'active' : 'inactive';
        if ($t_id > 0) {
            mysqli_query($conn, "UPDATE school SET status='$t_status' WHERE school_id=$t_id");
            $msg     = $t_status === 'active' ? "✅ School activated." : "⏸️ School deactivated.";
            $msgType = 'success';
        }
    }

    // ── REGISTER SCHOOL + ADMIN ──
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'register_school') {
        $school_name  = strtoupper(trim(mysqli_real_escape_string($conn, $_POST['school_name'] ?? '')));
        $school_type  = mysqli_real_escape_string($conn, $_POST['school_type'] ?? 'Secondary');
        $location    = trim(mysqli_real_escape_string($conn, $_POST['location']    ?? ''));
        $motto       = trim(mysqli_real_escape_string($conn, $_POST['motto']       ?? ''));
        $p_o_box     = trim(mysqli_real_escape_string($conn, $_POST['p_o_box']     ?? ''));
        $admin_first = strtoupper(trim(mysqli_real_escape_string($conn, $_POST['admin_first_name'] ?? '')));
        $admin_last  = strtoupper(trim(mysqli_real_escape_string($conn, $_POST['admin_last_name']  ?? '')));
        $admin_user  = trim(mysqli_real_escape_string($conn, $_POST['admin_username']   ?? ''));
        $admin_pass  = $_POST['admin_password'] ?? '';

        if ($school_name && $admin_first && $admin_last && $admin_user && $admin_pass) {

            // School badge upload
            $badge_path = '';
            if (!empty($_FILES['badge']['name'])) {
                $bdir = 'assets/uploads/badges/';
                if (!is_dir($bdir)) mkdir($bdir, 0755, true);
                $ext = strtolower(pathinfo($_FILES['badge']['name'], PATHINFO_EXTENSION));
                if (in_array($ext, ['jpg','jpeg','png','gif','webp'])) {
                    $fn = 'school_'.time().'.'.$ext;
                    $badge_path = $bdir.$fn;
                    if (!move_uploaded_file($_FILES['badge']['tmp_name'], $badge_path)) $badge_path = '';
                }
            }

            $sql = "INSERT INTO school (school_name, location, motto, p_o_box, badge, status, school_type)
                    VALUES ('$school_name','$location','$motto','$p_o_box','$badge_path','active','$school_type')";
            if (mysqli_query($conn, $sql)) {
                $sid  = mysqli_insert_id($conn);
                $hash = password_hash($admin_pass, PASSWORD_BCRYPT);

                // ── BUILD SCHOOL FOLDER STRUCTURE ──
                // Use dirname(__FILE__) — most reliable on XAMPP/WAMP
                $base        = rtrim(str_replace('\\', '/', dirname(__FILE__)), '/');
                $slug        = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '_', $school_name), '_'));
                $folder_name = $sid . '_' . $slug;
                $school_root = $base . '/schools/' . $folder_name;

                $sub_dirs = [
                    '',
                    '/uploads',
                    '/uploads/students',
                    '/uploads/teachers',
                    '/uploads/admins',
                    '/uploads/badges',
                    '/uploads/documents',
                    '/admin',
                    '/teacher',
                    '/student',
                ];

                $folder_ok = true;
                $failed_path = '';
                foreach ($sub_dirs as $sub) {
                    $p = $school_root . $sub;
                    if (!is_dir($p) && !mkdir($p, 0755, true)) {
                        $folder_ok   = false;
                        $failed_path = $p;
                        break;
                    }
                }

                if (!$folder_ok) {
                    // Roll back school insert and show clear error
                    mysqli_query($conn, "DELETE FROM school WHERE school_id=$sid");
                    $msg = "❌ <strong>Folder creation failed.</strong> PHP cannot write to your project directory.<br>"
                         . "<small>Failed: <code>" . htmlspecialchars($failed_path) . "</code><br>"
                         . "Fix: right-click your <code>htdocs</code> folder → Properties → Security → give full control to your user.</small>";
                    $msgType = 'error';
                } else {
                    // ── ADMIN PHOTO → school folder /uploads/admins/ ──
                    $admin_photo_path = '';
                    $photo_dir  = $school_root . '/uploads/admins/';

                    // ── Camera capture (base64 via hidden field) ──
                    $camera_data = $_POST['camera_photo_data'] ?? '';
                    if (!empty($camera_data) && strpos($camera_data, 'data:image') === 0) {
                        $img_parts  = explode(',', $camera_data, 2);
                        $img_base64 = $img_parts[1] ?? '';
                        $img_bytes  = base64_decode($img_base64);
                        if ($img_bytes) {
                            $photo_name = 'admin_cam_'
                                . strtolower(preg_replace('/[^a-zA-Z0-9]/', '_', $admin_first))
                                . '_' . strtolower(preg_replace('/[^a-zA-Z0-9]/', '_', $admin_last))
                                . '_' . $slug . '.jpg';
                            file_put_contents($photo_dir . $photo_name, $img_bytes);
                            $admin_photo_path = "schools/$folder_name/uploads/admins/$photo_name";
                        }

                    // ── File upload (traditional) ──
                    } elseif (!empty($_FILES['admin_photo']['name']) && $_FILES['admin_photo']['error'] === 0) {
                        $ext2 = strtolower(pathinfo($_FILES['admin_photo']['name'], PATHINFO_EXTENSION));
                        if (in_array($ext2, ['jpg','jpeg','png','gif','webp'])) {
                            $photo_name = 'admin_'
                                . strtolower(preg_replace('/[^a-zA-Z0-9]/', '_', $admin_first))
                                . '_'
                                . strtolower(preg_replace('/[^a-zA-Z0-9]/', '_', $admin_last))
                                . '_' . $slug . '.' . $ext2;
                            $photo_dest = $photo_dir . $photo_name;
                            if (move_uploaded_file($_FILES['admin_photo']['tmp_name'], $photo_dest)) {
                                $admin_photo_path = "schools/$folder_name/uploads/admins/$photo_name";
                            }
                        }
                    }

                    $admin_photo_esc = mysqli_real_escape_string($conn, $admin_photo_path);
                    $sql2 = "INSERT INTO admin (school_id, first_name, last_name, username, password, photo)
                             VALUES ('$sid','$admin_first','$admin_last','$admin_user','$hash','$admin_photo_esc')";

                    if (mysqli_query($conn, $sql2)) {
                        // ── COPY login.php with school_id baked in ──
                        $login_src = $base . '/login.php';
                        if (file_exists($login_src)) {
                            $login_contents = file_get_contents($login_src);
                            $login_out = preg_replace(
                                '/\$school_id\s*=\s*\d+\s*;/',
                                "\$school_id = $sid;",
                                $login_contents
                            );
                            file_put_contents($school_root . '/login.php', $login_out);
                        }

                        // ── COPY dashboards ──
                        foreach ([
                            $base.'/dashboard.php'         => $school_root.'/admin/dashboard.php',
                            $base.'/teacher_dashboard.php' => $school_root.'/teacher/dashboard.php',
                            $base.'/student_dashboard.php' => $school_root.'/student/dashboard.php',
                        ] as $src => $dest) {
                            if (file_exists($src)) copy($src, $dest);
                        }

                        // ── school.json metadata ──
                        file_put_contents($school_root . '/school.json', json_encode([
                            'school_id'   => $sid,
                            'school_name' => $school_name,
                            'folder_name' => $folder_name,
                            'slug'        => $slug,
                            'created_at'  => date('Y-m-d H:i:s'),
                        ], JSON_PRETTY_PRINT));

                        $msg     = "✅ <strong>$school_name</strong> registered successfully!";
                        $msgType = 'success';
                        mysqli_close($conn);
                        $_SESSION['sa_flash_msg']  = $msg;
                        $_SESSION['sa_flash_type'] = $msgType;
                        header("Location: super_admin.php");
                        exit;
                    } else {
                        mysqli_query($conn, "DELETE FROM school WHERE school_id=$sid");
                        $msg = "❌ Admin insert failed: " . mysqli_error($conn); $msgType = 'error';
                    }
                }
            } else {
                $msg = "❌ School insert failed: " . mysqli_error($conn); $msgType = 'error';
            }
        } else {
            $msg = "⚠️ Please fill in all required fields."; $msgType = 'warning';
        }
    }

    // ── DELETE SCHOOL ──
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_school') {
        $del_id = (int)($_POST['school_id'] ?? 0);
        if ($del_id > 0) {
            // Get folder name before deleting DB record
            $school_row = mysqli_fetch_assoc(mysqli_query($conn, "SELECT school_name FROM school WHERE school_id=$del_id LIMIT 1"));
            if ($school_row) {
                $del_slug   = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '_', $school_row['school_name']), '_'));
                $del_folder = SA_BASE . '/schools/' . $del_id . '_' . $del_slug;
                // Recursively delete folder
                if (is_dir($del_folder)) {
                    $it = new RecursiveIteratorIterator(
                        new RecursiveDirectoryIterator($del_folder, RecursiveDirectoryIterator::SKIP_DOTS),
                        RecursiveIteratorIterator::CHILD_FIRST
                    );
                    foreach ($it as $file) {
                        $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
                    }
                    rmdir($del_folder);
                }
            }
            mysqli_query($conn, "DELETE FROM school WHERE school_id=$del_id"); // CASCADE deletes all related data
            $msg = "🗑️ School and all related data deleted."; $msgType = 'success';
        }
    }

    // ── EDIT ADMIN ──
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'edit_admin') {
        $edit_admin_id   = (int)($_POST['admin_id']      ?? 0);
        $edit_school_id  = (int)($_POST['edit_school_id'] ?? 0);
        $edit_first      = strtoupper(trim(mysqli_real_escape_string($conn, $_POST['edit_first'] ?? '')));
        $edit_last       = strtoupper(trim(mysqli_real_escape_string($conn, $_POST['edit_last']  ?? '')));
        $edit_username   = trim(mysqli_real_escape_string($conn, $_POST['edit_username'] ?? ''));
        $edit_pass       = $_POST['edit_password'] ?? '';
        if ($edit_admin_id && $edit_first && $edit_last && $edit_username) {
            $set_pass = '';
            if (!empty($edit_pass)) {
                $hash = password_hash($edit_pass, PASSWORD_BCRYPT);
                $set_pass = ", password='$hash'";
            }
            mysqli_query($conn, "UPDATE admin SET first_name='$edit_first',last_name='$edit_last',username='$edit_username'$set_pass WHERE admin_id=$edit_admin_id AND school_id=$edit_school_id");
            $msg = "✅ Admin updated."; $msgType = 'success';
        }
    }

    // Flash message pickup
    if (!$msg && !empty($_SESSION['sa_flash_msg'])) {
        $msg     = $_SESSION['sa_flash_msg'];
        $msgType = $_SESSION['sa_flash_type'];
        unset($_SESSION['sa_flash_msg'], $_SESSION['sa_flash_type']);
    }

    // Fetch all schools
    $res = mysqli_query($conn,
        "SELECT s.school_id, s.school_name, s.location, s.motto, s.p_o_box, s.badge,
                s.created_at, s.status,
                a.first_name, a.last_name, a.username, a.photo
         FROM school s
         LEFT JOIN admin a ON a.school_id = s.school_id
         ORDER BY s.created_at DESC");
    if ($res) while ($row = mysqli_fetch_assoc($res)) $schools[] = $row;

    mysqli_close($conn);
}

$active_count   = count(array_filter($schools, fn($s) => ($s['status'] ?? 'active') === 'active'));
$inactive_count = count($schools) - $active_count;

$uganda_districts = [
    "Abim","Adjumani","Agago","Alebtong","Amolatar","Amudat","Amuria","Amuru","Apac","Arua",
    "Budaka","Bududa","Bugiri","Buhweju","Buikwe","Bukedea","Bukomansimbi","Bukwo","Bulambuli",
    "Buliisa","Bundibugyo","Bunyangabu","Bushenyi","Busia","Butaleja","Butebo","Buvuma","Buyende",
    "Dokolo","Gomba","Gulu","Hoima","Ibanda","Iganga","Isingiro","Jinja","Kaabong","Kabale",
    "Kabarole","Kaberamaido","Kagadi","Kakumiro","Kalaki","Kalangala","Kaliro","Kalungu","Kampala",
    "Kamuli","Kamwenge","Kanungu","Kapchorwa","Kapelebyong","Karenga","Kasese","Kasanda","Katakwi",
    "Kayunga","Kazo","Kibale","Kiboga","Kibuku","Kikuube","Kiruhura","Kiryandongo","Kisoro",
    "Kitagwenda","Kitgum","Koboko","Kole","Kotido","Kumi","Kwania","Kyankwanzi","Kyegegwa",
    "Kyenjojo","Kyotera","Lamwo","Lira","Luuka","Luwero","Lwengo","Lyantonde","Madi-Okollo",
    "Manafwa","Maracha","Masaka","Masindi","Mayuge","Mbale","Mbarara","Mitooma","Mityana",
    "Moroto","Moyo","Mpigi","Mubende","Mukono","Nabilatuk","Nakapiripirit","Nakaseke","Nakasongola",
    "Namayingo","Namisindwa","Namutumba","Napak","Nebbi","Ngora","Ntoroko","Ntungamo","Nwoya",
    "Obongi","Omoro","Otuke","Oyam","Pader","Pakwach","Pallisa","Rakai","Rubanda","Rubirizi",
    "Rukiga","Rukungiri","Rwampara","Sembabule","Serere","Sheema","Sironko","Soroti","Tororo",
    "Wakiso","Yumbe","Zombo"
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title><?php echo $logged_in ? 'Super Admin Dashboard' : 'Super Admin Login'; ?> – dSchools</title>
  <link rel="icon" href="assets/images/logo/favicon.png"/>
  <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&family=Playfair+Display:wght@700&display=swap" rel="stylesheet"/>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>
  <style>
    :root {
      --navy:    #0f2044;
      --navy2:   #1a3260;
      --blue:    #1a56db;
      --bluelt:  #e8f0fe;
      --accent:  #f0a500;
      --green:   #16a34a;
      --greenlt: #dcfce7;
      --red:     #dc2626;
      --redlt:   #fee2e2;
      --orange:  #ea580c;
      --orglt:   #fff7ed;
      --white:   #ffffff;
      --g1:      #f4f6fb;
      --g2:      #e2e8f4;
      --g3:      #8a9ab8;
      --text:    #1e2a3a;
      --rad:     10px;
    }
    *, *::before, *::after { margin:0; padding:0; box-sizing:border-box; }
    body { font-family:'Manrope',sans-serif; color:var(--text); line-height:1.6; }
    a { text-decoration:none; color:inherit; }
    .container { max-width:1200px; margin:0 auto; padding:0 24px; }

    /* ════════════════ LOGIN ════════════════ */
    .login-page {
      min-height:100vh;
      background:linear-gradient(135deg,var(--navy) 0%,var(--navy2) 60%,#1e3a6e 100%);
      display:flex; align-items:center; justify-content:center;
      position:relative; overflow:hidden; padding:20px;
    }
    .login-page::after {
      content:''; position:absolute; inset:0;
      background-image:radial-gradient(rgba(255,255,255,.04) 1px,transparent 1px);
      background-size:30px 30px; pointer-events:none;
    }
    .login-box {
      position:relative; z-index:1; width:100%; max-width:420px;
      background:var(--white); border-radius:20px;
      box-shadow:0 24px 60px rgba(0,0,0,.35); overflow:hidden;
      animation:fadeUp .5s cubic-bezier(.16,1,.3,1) both;
    }
    @keyframes fadeUp { from{opacity:0;transform:translateY(28px)} to{opacity:1;transform:translateY(0)} }
    .login-top { background:var(--navy); padding:30px 32px 24px; text-align:center; }
    .login-top .logo-name { font-size:22px; font-weight:800; color:var(--white); }
    .login-top .logo-name em { color:var(--accent); font-style:normal; }
    .login-top .role-pill {
      display:inline-flex; align-items:center; gap:6px; font-size:11px; font-weight:700;
      letter-spacing:.08em; text-transform:uppercase;
      background:rgba(240,165,0,.18); color:var(--accent);
      border:1px solid rgba(240,165,0,.3); padding:4px 12px; border-radius:20px; margin-top:10px;
    }
    .login-body { padding:28px 32px 32px; }
    .login-body h2 { font-size:18px; font-weight:700; color:var(--navy); margin-bottom:4px; }
    .login-body p  { font-size:13px; color:var(--g3); margin-bottom:22px; }
    .login-error {
      display:flex; align-items:center; gap:8px;
      background:#fee2e2; color:#991b1b; border:1px solid #fca5a5;
      border-radius:8px; padding:10px 13px; font-size:13px; margin-bottom:16px;
    }
    .lf { margin-bottom:14px; }
    .lf label { display:block; font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:.04em; color:var(--navy); margin-bottom:5px; }
    .lf .fw { position:relative; }
    .lf .fw i.li { position:absolute; left:13px; top:50%; transform:translateY(-50%); color:var(--g3); font-size:14px; pointer-events:none; }
    .lf input {
      width:100%; padding:11px 13px 11px 40px;
      border:1.5px solid var(--g2); border-radius:var(--rad);
      font-family:'Manrope',sans-serif; font-size:14px; color:var(--text);
      background:var(--g1); outline:none; transition:border-color .2s,box-shadow .2s;
    }
    .lf input:focus { border-color:var(--blue); box-shadow:0 0 0 3px rgba(26,86,219,.1); background:var(--white); }
    .lf .toggle-pw { position:absolute; right:13px; top:50%; transform:translateY(-50%); background:none; border:none; color:var(--g3); cursor:pointer; font-size:14px; }
    .btn-login-sa {
      width:100%; padding:13px; background:var(--navy); color:var(--white);
      border:none; border-radius:var(--rad); font-family:'Manrope',sans-serif;
      font-size:15px; font-weight:700; cursor:pointer;
      transition:background .2s,transform .15s,box-shadow .2s;
      display:flex; align-items:center; justify-content:center; gap:9px; margin-top:6px;
    }
    .btn-login-sa:hover { background:var(--blue); transform:translateY(-1px); box-shadow:0 6px 20px rgba(26,86,219,.3); }
    .back-home { display:block; text-align:center; font-size:13px; color:var(--g3); margin-top:16px; }
    .back-home:hover { color:var(--navy); }

    /* ════════════════ DASHBOARD ════════════════ */
    body.dashboard { background:var(--g1); display:flex; flex-direction:column; min-height:100vh; }

    /* ── HEADER ── */
    header { background:var(--navy); position:sticky; top:0; z-index:1000; box-shadow:0 2px 14px rgba(0,0,0,.28); }
    .hdr { display:flex; align-items:center; justify-content:space-between; height:66px; }
    .hdr-left { display:flex; align-items:center; gap:12px; flex-shrink:0; }
    .brand-text { font-size:20px; font-weight:800; color:#fff; letter-spacing:-.02em; }
    .brand-text em { color:var(--accent); font-style:normal; }
    .role-badge {
      font-size:11px; font-weight:700; letter-spacing:.08em; text-transform:uppercase;
      background:rgba(240,165,0,.18); color:var(--accent);
      border:1px solid rgba(240,165,0,.3); padding:4px 12px; border-radius:20px;
    }
    .hdr-nav { display:flex; align-items:center; gap:6px; }
    .hdr-btn {
      display:inline-flex; align-items:center; gap:7px; font-size:13px; font-weight:600;
      color:rgba(255,255,255,.75); background:rgba(255,255,255,.08);
      padding:7px 14px; border-radius:8px; border:1px solid rgba(255,255,255,.1);
      transition:all .2s; cursor:pointer; font-family:'Manrope',sans-serif; white-space:nowrap;
    }
    .hdr-btn:hover { color:#fff; background:rgba(255,255,255,.15); border-color:rgba(255,255,255,.25); }
    .hdr-btn.cta  { background:var(--blue); color:#fff; border-color:transparent; }
    .hdr-btn.cta:hover { background:#1446c0; }
    .hdr-btn.logout { color:rgba(255,120,120,.9); }
    .hdr-btn.logout:hover { color:#fff; background:rgba(220,38,38,.25); border-color:rgba(220,38,38,.4); }
    .cnt-badge { background:rgba(255,255,255,.18); color:#fff; font-size:11px; font-weight:700; padding:1px 7px; border-radius:10px; }

    /* Hamburger */
    .hdr-burger { display:none; flex-direction:column; gap:5px; background:none; border:none; cursor:pointer; padding:6px; }
    .hdr-burger span { width:22px; height:2px; background:#fff; border-radius:2px; display:block; transition:all .3s; }

    /* Mobile drawer */
    .hdr-drawer { display:none; flex-direction:column; gap:4px; background:var(--navy2); padding:10px 14px 14px; border-top:1px solid rgba(255,255,255,.08); }
    .hdr-drawer.open { display:flex; }
    .hdr-drawer .hdr-btn { justify-content:flex-start; }

    /* ── MAIN ── */
    main { flex:1; padding:36px 0 60px; }

    /* ── PAGE HEAD ── */
    .page-head { margin-bottom:24px; }
    .page-head h1 { font-family:'Playfair Display',serif; font-size:1.8rem; color:var(--navy); margin-bottom:3px; }
    .page-head p  { font-size:14px; color:var(--g3); }

    /* ── STATS ── */
    .stats-row { display:grid; grid-template-columns:repeat(4,1fr); gap:14px; margin-bottom:26px; }
    .stat-card { background:var(--white); border:1px solid var(--g2); border-radius:14px; padding:18px 20px; }
    .stat-card .s-icon { font-size:20px; margin-bottom:5px; }
    .stat-card .s-num  { font-size:27px; font-weight:800; color:var(--navy); line-height:1; }
    .stat-card .s-lbl  { font-size:12px; color:var(--g3); margin-top:2px; }

    /* ── TOAST NOTIFICATION ── */
    .toast-wrap { position:fixed; top:80px; right:24px; z-index:9999; display:flex; flex-direction:column; gap:8px; }
    .toast { padding:12px 18px; border-radius:10px; font-size:13px; font-weight:600; display:flex; align-items:center; gap:10px; box-shadow:0 6px 24px rgba(0,0,0,.18); animation:toastIn .35s cubic-bezier(.16,1,.3,1); max-width:380px; }
    @keyframes toastIn { from{opacity:0;transform:translateX(60px)} to{opacity:1;transform:translateX(0)} }
    .toast.success { background:var(--greenlt); color:#15803d; border:1px solid #86efac; }
    .toast.error   { background:var(--redlt);   color:#991b1b; border:1px solid #fca5a5; }
    .toast.warning { background:#fef9c3;         color:#854d0e; border:1px solid #fde047; }

    /* ── TABS ── */
    .view-tabs { display:flex; gap:4px; border-bottom:2px solid var(--g2); margin-bottom:22px; }
    .vtab {
      padding:9px 20px; font-family:'Manrope',sans-serif; font-size:13px; font-weight:700;
      border:none; background:none; color:var(--g3); cursor:pointer;
      border-bottom:2px solid transparent; margin-bottom:-2px;
      transition:all .2s; display:inline-flex; align-items:center; gap:7px;
    }
    .vtab:hover { color:var(--navy); }
    .vtab.active { color:var(--blue); border-bottom-color:var(--blue); }
    .vtab .tbadge { font-size:11px; font-weight:700; padding:2px 8px; border-radius:20px; }
    .vtab.active .tbadge { background:var(--bluelt); color:var(--blue); }
    .vtab:not(.active) .tbadge { background:var(--g2); color:var(--g3); }

    .tab-pane { display:none; }
    .tab-pane.active { display:block; }

    /* ── LAYOUT ── */
    .layout { display:grid; grid-template-columns:400px 1fr; gap:22px; align-items:start; }

    /* ── CARD ── */
    .card { background:var(--white); border:1px solid var(--g2); border-radius:16px; overflow:hidden; }
    .card-head { padding:18px 22px 13px; border-bottom:1px solid var(--g2); }
    .card-head h2 { font-size:15px; font-weight:700; color:var(--navy); display:flex; align-items:center; gap:8px; }
    .card-head h2 i { color:var(--blue); }
    .card-head p { font-size:13px; color:var(--g3); margin-top:2px; }
    .card-body { padding:20px 22px; }

    /* ── FORM ── */
    .fsec { margin-bottom:16px; }
    .fsec-title { font-size:11px; font-weight:700; letter-spacing:.08em; text-transform:uppercase; color:var(--blue); margin-bottom:10px; padding-bottom:5px; border-bottom:1px solid var(--bluelt); }
    .fg { margin-bottom:11px; }
    .fg label { display:block; font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:.04em; color:var(--navy); margin-bottom:4px; }
    .fg label .req { color:var(--red); margin-left:2px; }
    .fg input, .fg textarea, .fg select {
      width:100%; padding:9px 11px; border:1.5px solid var(--g2); border-radius:var(--rad);
      font-family:'Manrope',sans-serif; font-size:14px; color:var(--text);
      background:var(--g1); outline:none; transition:border-color .2s,box-shadow .2s;
    }
    .fg input:focus, .fg textarea:focus, .fg select:focus { border-color:var(--blue); box-shadow:0 0 0 3px rgba(26,86,219,.09); background:var(--white); }
    .fg select { cursor:pointer; }
    .fg textarea { resize:vertical; min-height:68px; }
    .fg-row { display:grid; grid-template-columns:1fr 1fr; gap:10px; }

    /* Upload */
    .upload-area { border:2px dashed var(--g2); border-radius:var(--rad); padding:15px; text-align:center; cursor:pointer; transition:border-color .2s,background .2s; position:relative; }
    .upload-area:hover { border-color:var(--blue); background:var(--bluelt); }
    .upload-area input[type="file"] { position:absolute; inset:0; opacity:0; cursor:pointer; width:100%; height:100%; }
    .upload-area i { font-size:20px; color:var(--g3); display:block; margin-bottom:4px; }
    .upload-area p { font-size:11px; color:var(--g3); line-height:1.4; }
    .upload-area p strong { color:var(--blue); }
    .upload-preview { width:60px; height:60px; border-radius:10px; object-fit:cover; margin:7px auto 0; display:none; border:2px solid var(--g2); }
    .upload-preview.circle { border-radius:50%; }

    .pw-hint { font-size:11px; color:var(--g3); margin-top:3px; }

    .btn-submit {
      width:100%; padding:11px; background:var(--navy); color:var(--white);
      border:none; border-radius:var(--rad); font-family:'Manrope',sans-serif;
      font-size:14px; font-weight:700; cursor:pointer;
      transition:background .2s,transform .15s,box-shadow .2s;
      display:flex; align-items:center; justify-content:center; gap:8px;
    }
    .btn-submit:hover { background:var(--blue); transform:translateY(-1px); box-shadow:0 6px 20px rgba(26,86,219,.28); }
    .btn-clear {
      width:100%; padding:9px; background:transparent; color:var(--blue);
      border:1.5px solid var(--blue); border-radius:var(--rad); font-family:'Manrope',sans-serif;
      font-size:13px; font-weight:700; cursor:pointer; transition:background .2s; margin-top:7px;
      display:flex; align-items:center; justify-content:center; gap:7px;
    }
    .btn-clear:hover { background:var(--bluelt); }

    /* ── SCHOOLS LIST ── */
    .list-toolbar { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:10px; margin-bottom:14px; }
    .search-box { position:relative; }
    .search-box i { position:absolute; left:11px; top:50%; transform:translateY(-50%); color:var(--g3); font-size:13px; pointer-events:none; }
    .search-box input { padding:8px 12px 8px 34px; border:1.5px solid var(--g2); border-radius:var(--rad); font-family:'Manrope',sans-serif; font-size:13px; background:var(--white); outline:none; width:200px; transition:border-color .2s; }
    .search-box input:focus { border-color:var(--blue); }
    .total-badge { font-size:12px; font-weight:700; background:var(--bluelt); color:var(--blue); padding:4px 12px; border-radius:20px; }

    /* School row */
    .school-row { display:flex; align-items:center; gap:12px; padding:13px 0; border-bottom:1px solid var(--g2); transition:background .15s; }
    .school-row:last-child { border-bottom:none; }
    .school-row:hover { background:var(--g1); margin:0 -22px; padding:13px 22px; border-radius:8px; }
    .s-badge { width:44px; height:44px; border-radius:0; background:linear-gradient(135deg,var(--navy),var(--navy2)); display:flex; align-items:center; justify-content:center; flex-shrink:0; overflow:hidden; font-size:20px; }
    .s-badge img { width:100%; height:100%; object-fit:contain; border-radius:0; border:none; }
    .s-info { flex:1; min-width:0; }
    .s-info h4 { font-size:14px; font-weight:700; color:var(--navy); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .s-info span { font-size:12px; color:var(--g3); }

    /* Admin mini display */
    .s-admin-mini { display:flex; align-items:center; gap:8px; flex-shrink:0; }
    .s-admin-photo { width:30px; height:30px; border-radius:50%; background:var(--g2); display:flex; align-items:center; justify-content:center; overflow:hidden; flex-shrink:0; border:2px solid var(--g2); }
    .s-admin-photo img { width:100%; height:100%; object-fit:cover; }
    .s-admin-txt strong { display:block; font-size:12px; font-weight:700; color:var(--text); }
    .s-admin-txt span   { font-size:11px; color:var(--g3); }

    /* Status */
    .status-pill { font-size:11px; font-weight:700; padding:3px 10px; border-radius:20px; display:inline-flex; align-items:center; gap:4px; flex-shrink:0; white-space:nowrap; }
    .status-pill.active   { background:var(--greenlt); color:var(--green); }
    .status-pill.inactive { background:var(--orglt);   color:var(--orange); }
    .status-pill::before  { content:''; width:6px; height:6px; border-radius:50%; background:currentColor; }

    /* Action buttons */
    .s-actions { display:flex; align-items:center; gap:5px; flex-shrink:0; }
    .btn-toggle {
      font-size:11px; font-weight:700; padding:5px 10px; border-radius:7px; border:1.5px solid;
      cursor:pointer; font-family:'Manrope',sans-serif; transition:all .2s;
      display:inline-flex; align-items:center; gap:4px; white-space:nowrap;
    }
    .btn-toggle.activate   { border-color:var(--green);  color:var(--green);  background:var(--greenlt); }
    .btn-toggle.activate:hover   { background:var(--green);  color:#fff; }
    .btn-toggle.deactivate { border-color:var(--orange); color:var(--orange); background:var(--orglt); }
    .btn-toggle.deactivate:hover { background:var(--orange); color:#fff; }
    .btn-del { background:none; border:none; color:var(--g3); cursor:pointer; font-size:14px; padding:6px 7px; border-radius:6px; transition:all .2s; }
    .btn-del:hover { color:var(--red); background:var(--redlt); }

    /* Empty */
    .empty-state { text-align:center; padding:48px 20px; color:var(--g3); }
    .empty-state i { font-size:36px; color:var(--g2); display:block; margin-bottom:10px; }
    .empty-state p { font-size:14px; }

    /* ── INFO PANEL (right side of register tab) ── */
    .info-panel { display:flex; flex-direction:column; gap:16px; }
    .folder-tree { font-size:12px; color:var(--g3); line-height:2.1; }
    .folder-tree code { font-size:12px; color:var(--navy); background:var(--g1); padding:1px 5px; border-radius:4px; }
    .tag { display:inline-block; font-size:10px; font-weight:700; padding:1px 6px; border-radius:6px; margin-left:4px; vertical-align:middle; }
    .tag.green { background:var(--greenlt); color:var(--green); }
    .tag.blue  { background:var(--bluelt);  color:var(--blue); }

    /* ── FOOTER ── */
    footer { background:var(--navy); color:rgba(255,255,255,.4); text-align:center; padding:16px; font-size:12px; margin-top:auto; }

    /* ════════════ RESPONSIVE ════════════ */
    @media (max-width:1024px) {
      .layout { grid-template-columns:1fr; }
      .stats-row { grid-template-columns:repeat(2,1fr); }
    }
    @media (max-width:768px) {
      .hdr-nav    { display:none; }
      .hdr-burger { display:flex; }
      .s-admin-mini { display:none; }
      .search-box input { width:160px; }
    }
    @media (max-width:560px) {
      .stats-row { grid-template-columns:1fr 1fr; }
      .fg-row    { grid-template-columns:1fr; }
      .container { padding:0 14px; }
      .card-body { padding:16px; }
      .role-badge { display:none; }
      .btn-toggle { font-size:10px; padding:4px 8px; }
      .s-actions { flex-direction:column; gap:3px; }
    }
    @media (max-width:380px) {
      .stats-row { grid-template-columns:1fr; }
      .vtab { font-size:12px; padding:8px 12px; }
    }
  
    /* ── PHOTO MODE TABS ── */
    .photo-mode-tabs { display:flex; gap:6px; margin-bottom:0; }
    .pmode {
      flex:1; padding:8px 10px; border:1.5px solid var(--g2);
      background:var(--g1); border-radius:8px;
      font-family:'Manrope',sans-serif; font-size:12px; font-weight:600;
      color:var(--g3); cursor:pointer; transition:all .2s;
      display:flex; align-items:center; justify-content:center; gap:6px;
    }
    .pmode.active { background:var(--navy); color:var(--accent); border-color:var(--navy); }
    .pmode:hover:not(.active) { border-color:var(--blue); color:var(--blue); }

    /* ── CAMERA WRAP ── */
    .camera-wrap { border-radius:0; overflow:hidden; background:#0a0a0a; position:relative; aspect-ratio:1/1; }
    .camera-wrap video { width:100%; height:100%; object-fit:cover; border-radius:0; aspect-ratio:1/1; }
    .camera-btns { display:flex; gap:8px; margin-top:10px; }
    .btn-cam-action {
      flex:1; padding:9px 10px; border:none; border-radius:8px;
      font-family:'Manrope',sans-serif; font-size:13px; font-weight:700;
      cursor:pointer; display:flex; align-items:center; justify-content:center; gap:6px;
      background:var(--navy); color:var(--white); transition:background .2s;
    }
    .btn-cam-action:hover { background:var(--blue); }
    .btn-cam-action.snap  { background:var(--green); }
    .btn-cam-action.snap:hover { background:#15803d; }
    .btn-cam-action.retake { background:var(--g3); color:#fff; }
    .btn-cam-action.retake:hover { background:var(--navy); }

    /* ── SUPER ADMIN PROFILE IN HEADER ── */
    .sa-profile { display:flex; align-items:center; gap:10px; }
    .sa-avatar {
      width:38px; height:38px; border-radius:50%;
      border:2px solid rgba(240,165,0,.5);
      object-fit:cover; flex-shrink:0;
      background:var(--navy2);
      display:flex; align-items:center; justify-content:center;
      overflow:hidden;
    }
    .sa-avatar img { width:100%; height:100%; object-fit:cover; border-radius:50%; }
    .sa-avatar-placeholder { width:38px; height:38px; border-radius:50%; background:linear-gradient(135deg,var(--blue),var(--navy2)); border:2px solid rgba(240,165,0,.5); display:flex; align-items:center; justify-content:center; flex-shrink:0; }
    .sa-avatar-placeholder i { font-size:16px; color:rgba(255,255,255,.7); }
    .sa-name { display:flex; flex-direction:column; line-height:1.2; }
    .sa-name strong { font-size:13px; font-weight:700; color:#fff; }
    .sa-name span   { font-size:10px; color:var(--accent); font-weight:600; letter-spacing:.06em; text-transform:uppercase; }
</style>
</head>

<?php if (!$logged_in): ?>
<!-- ═══════════ LOGIN ═══════════ -->
<body>
<div class="login-page">
  <div class="login-box">
    <div class="login-top">
      <div class="logo-name">d<em>Schools</em></div>
      <div class="role-pill"><i class="fas fa-crown"></i> Super Admin Access</div>
    </div>
    <div class="login-body">
      <h2>Restricted Area</h2>
      <p>Enter your super admin credentials to continue.</p>
      <?php if ($login_error): ?>
        <div class="login-error"><i class="fas fa-exclamation-circle"></i> <?php echo $login_error; ?></div>
      <?php endif; ?>
      <form method="POST" autocomplete="off">
        <input type="hidden" name="sa_login" value="1"/>
        <div class="lf">
          <label>Username</label>
          <div class="fw">
            <i class="fas fa-user li"></i>
            <input type="text" name="sa_username" id="saUser" placeholder="Super admin username" autocomplete="off" required/>
          </div>
        </div>
        <div class="lf">
          <label>Password</label>
          <div class="fw">
            <i class="fas fa-lock li"></i>
            <input type="password" name="sa_password" id="saPass" placeholder="Password" autocomplete="new-password" required/>
            <button type="button" class="toggle-pw" onclick="toggleSaPw()"><i class="fas fa-eye" id="saEye"></i></button>
          </div>
        </div>
        <button type="submit" class="btn-login-sa"><i class="fas fa-sign-in-alt"></i> Sign In</button>
      </form>
      <a href="index.php" class="back-home"><i class="fas fa-arrow-left"></i> Back to dSchools Home</a>
    </div>
  </div>
</div>
<script>
  window.addEventListener('load',()=>{
    document.getElementById('saUser').value='';
    document.getElementById('saPass').value='';
  });
  function toggleSaPw(){
    const p=document.getElementById('saPass'),e=document.getElementById('saEye');
    p.type=p.type==='password'?'text':'password';
    e.className=p.type==='text'?'fas fa-eye-slash':'fas fa-eye';
  }
</script>
</body>
</html>

<?php else: ?>
<!-- ═══════════ DASHBOARD ═══════════ -->
<body class="dashboard">

<header>
  <div class="container hdr">
    <div class="hdr-left">
      <div class="brand-text">d<em>Schools</em></div>
      <span class="role-badge"><i class="fas fa-crown"></i> Super Admin</span>
    </div>

    <!-- Super Admin Profile -->
    <div class="sa-profile">
      <div class="sa-avatar">
        <!-- Save your photo as: assets/images/admin/wamono_charles.jpg -->
        <img src="assets/images/admin/wamono_charles.jpg"
             alt="WAMONO CHARLES"
             onerror="this.style.display='none';this.nextElementSibling.style.display='flex'"/>
        <span style="display:none;width:100%;height:100%;align-items:center;justify-content:center;">
          <i class="fas fa-user" style="font-size:16px;color:rgba(255,255,255,.7);"></i>
        </span>
      </div>
      <div class="sa-name">
        <strong>WAMONO CHARLES</strong>
        <span>Super Admin</span>
      </div>
    </div>

    <!-- Desktop nav — no Home link, Register + View Schools + Sign Out only -->
    <nav class="hdr-nav">
      <button class="hdr-btn cta" onclick="openTab('register')">
        <i class="fas fa-plus-circle"></i> Register School
      </button>
      <button class="hdr-btn" onclick="openTab('schools')">
        <i class="fas fa-school"></i> View Schools
        <span class="cnt-badge"><?php echo count($schools); ?></span>
      </button>
      <a href="?logout=1" class="hdr-btn logout" onclick="return confirm('Sign out of super admin?')">
        <i class="fas fa-sign-out-alt"></i> Sign Out
      </a>
    </nav>

    <!-- Mobile hamburger -->
    <button class="hdr-burger" id="burgerBtn"><span></span><span></span><span></span></button>
  </div>

  <!-- Mobile drawer -->
  <div class="hdr-drawer" id="hdrDrawer">
    <button class="hdr-btn cta" onclick="openTab('register');closeDrawer()">
      <i class="fas fa-plus-circle"></i> Register School
    </button>
    <button class="hdr-btn" onclick="openTab('schools');closeDrawer()">
      <i class="fas fa-school"></i> View Schools (<?php echo count($schools); ?>)
    </button>
    <a href="?logout=1" class="hdr-btn logout" onclick="return confirm('Sign out?')">
      <i class="fas fa-sign-out-alt"></i> Sign Out
    </a>
  </div>
</header>

<main>
  <div class="container">

    <div class="page-head">
      <h1>Super Admin Dashboard</h1>
      <p>Register schools, manage admins, and control platform access.</p>
    </div>

    <!-- Stats -->
    <div class="stats-row">
      <div class="stat-card">
        <div class="s-icon">🏫</div>
        <div class="s-num" style="color:var(--blue)"><?php echo count($schools); ?></div>
        <div class="s-lbl">Total Schools</div>
      </div>
      <div class="stat-card">
        <div class="s-icon">✅</div>
        <div class="s-num" style="color:var(--green)"><?php echo $active_count; ?></div>
        <div class="s-lbl">Active</div>
      </div>
      <div class="stat-card">
        <div class="s-icon">⏸️</div>
        <div class="s-num" style="color:var(--orange)"><?php echo $inactive_count; ?></div>
        <div class="s-lbl">Inactive</div>
      </div>
      <div class="stat-card">
        <div class="s-icon">👤</div>
        <div class="s-num" style="color:var(--navy)"><?php echo count(array_filter($schools,fn($s)=>!empty($s['username']))); ?></div>
        <div class="s-lbl">Admins Created</div>
      </div>
    </div>

    <!-- Toast container (rendered server-side, auto-dismissed by JS) -->
    <div class="toast-wrap" id="toastWrap">
      <?php if ($msg): ?>
        <div class="toast <?php echo $msgType; ?>" id="flashToast"><?php echo $msg; ?></div>
      <?php endif; ?>
    </div>

    <!-- Tabs -->
    <div class="view-tabs">
      <button class="vtab active" id="tab-register" onclick="openTab('register')">
        <i class="fas fa-plus-circle"></i> Register New School
      </button>
      <button class="vtab" id="tab-schools" onclick="openTab('schools')">
        <i class="fas fa-school"></i> Registered Schools
        <span class="tbadge"><?php echo count($schools); ?></span>
      </button>
    </div>

    <!-- ══ TAB: REGISTER ══ -->
    <div class="tab-pane active" id="pane-register">
      <div class="layout">

        <!-- Form card -->
        <div class="card">
          <div class="card-head">
            <h2><i class="fas fa-plus-circle"></i> New School Registration</h2>
            <p>Folder, login page, and sub-directories created automatically.</p>
          </div>
          <div class="card-body">
            <form method="POST" enctype="multipart/form-data" id="regForm" autocomplete="off">
              <input type="hidden" name="action" value="register_school"/>

              <div class="fsec">
                <div class="fsec-title">School Information</div>
                <div class="fg">
                  <label>School Name <span class="req">*</span></label>
                  <input type="text" name="school_name" placeholder="e.g. Bulucheke Secondary School" required autocomplete="off"/>
                </div>
                <div class="fg">
                  <label>District / Location</label>
                  <select name="location">
                    <option value="">— Select District —</option>
                    <?php foreach($uganda_districts as $d): ?>
                      <option value="<?php echo $d;?>"><?php echo $d;?></option>
                    <?php endforeach;?>
                  </select>
                </div>
                <div class="fg">
                  <label>School Type <span class="req">*</span></label>
                  <select name="school_type" required>
                    <option value="">— Select Type —</option>
                    <option value="Primary">Primary School</option>
                    <option value="Secondary">Secondary School</option>
                    <option value="College">College / University</option>
                    <option value="Nursery">Nursery &amp; Primary</option>
                    <option value="Vocational">Vocational / Technical</option>
                  </select>
                </div>
                <div class="fg-row">
                  <div class="fg">
                    <label>P.O. Box</label>
                    <input type="text" name="p_o_box" placeholder="P.O. Box 123" autocomplete="off"/>
                  </div>
                  <div class="fg">
                    <label>Motto</label>
                    <input type="text" name="motto" placeholder="Excellence First" autocomplete="off"/>
                  </div>
                </div>
                <div class="fg">
                  <label>School Badge / Logo</label>
                  <div class="upload-area">
                    <input type="file" name="badge" accept="image/*" onchange="previewImg(event,'badgePrev')"/>
                    <i class="fas fa-cloud-upload-alt"></i>
                    <p><strong>Click to upload</strong> badge or logo · PNG / JPG / WEBP</p>
                    <img id="badgePrev" class="upload-preview" src="" alt=""/>
                  </div>
                </div>
              </div>

              <div class="fsec">
                <div class="fsec-title">School Admin Account</div>
                <div class="fg-row">
                  <div class="fg">
                    <label>First Name <span class="req">*</span></label>
                    <input type="text" name="admin_first_name" placeholder="First name" required autocomplete="off"/>
                  </div>
                  <div class="fg">
                    <label>Last Name <span class="req">*</span></label>
                    <input type="text" name="admin_last_name" placeholder="Last name" required autocomplete="off"/>
                  </div>
                </div>
                <div class="fg">
                  <label>Username <span class="req">*</span></label>
                  <input type="text" name="admin_username" placeholder="e.g. admin_bulucheke" required autocomplete="off"/>
                </div>
                <div class="fg">
                  <label>Password <span class="req">*</span></label>
                  <input type="password" name="admin_password" id="adminPass" placeholder="Set a strong password"
                         required autocomplete="new-password" oninput="checkPw(this)"/>
                  <div class="pw-hint" id="pwHint">Minimum 8 characters recommended.</div>
                </div>
                <div class="fg">
                  <label>Admin Photo <span style="font-size:10px;color:var(--g3);font-weight:400;text-transform:none;letter-spacing:0;">(optional)</span></label>

                  <!-- Hidden field for camera capture data -->
                  <input type="hidden" name="camera_photo_data" id="cameraPhotoData"/>

                  <!-- Photo mode tabs -->
                  <div class="photo-mode-tabs">
                    <button type="button" class="pmode active" id="pmodeUpload" onclick="setPhotoMode('upload')">
                      <i class="fas fa-upload"></i> Upload File
                    </button>
                    <button type="button" class="pmode" id="pmodeCamera" onclick="setPhotoMode('camera')">
                      <i class="fas fa-camera"></i> Use Camera
                    </button>
                  </div>

                  <!-- Upload area -->
                  <div id="photoUploadArea" class="upload-area" style="margin-top:8px;">
                    <input type="file" name="admin_photo" id="adminPhotoFile" accept="image/*" onchange="previewImg(event,'adminPrev')"/>
                    <i class="fas fa-user-circle"></i>
                    <p><strong>Click to upload</strong> or drag & drop<br>PNG, JPG, WEBP</p>
                    <img id="adminPrev" class="upload-preview circle" src="" alt=""/>
                  </div>

                  <!-- Camera area -->
                  <div id="photoCameraArea" style="display:none;margin-top:8px;">
                    <div class="camera-wrap">
                      <video id="cameraStream" autoplay playsinline muted style="width:100%;background:#000;object-fit:cover;aspect-ratio:1/1;"></video>
                      <canvas id="cameraCanvas" style="display:none;"></canvas>
                      <img id="cameraCaptured" class="upload-preview circle" src="" alt="" style="display:none;width:90px;height:90px;margin:10px auto 0;"/>
                    </div>
                    <div class="camera-btns">
                      <button type="button" class="btn-cam-action" id="btnStartCam" onclick="startCamera()">
                        <i class="fas fa-video"></i> Start Camera
                      </button>
                      <button type="button" class="btn-cam-action snap" id="btnSnap" onclick="snapPhoto()" style="display:none;">
                        <i class="fas fa-camera"></i> Take Photo
                      </button>
                      <button type="button" class="btn-cam-action retake" id="btnRetake" onclick="retakePhoto()" style="display:none;">
                        <i class="fas fa-redo"></i> Retake
                      </button>
                    </div>
                  </div>
                </div>
              </div>

              <button type="submit" class="btn-submit">
                <i class="fas fa-school"></i> Register School &amp; Create Admin
              </button>
              <button type="button" class="btn-clear" onclick="clearForm()">
                <i class="fas fa-redo"></i> Clear Form
              </button>
            </form>
          </div>
        </div>

        <!-- Info panel (right side) -->
        <div class="info-panel">
          <div class="card">
            <div class="card-head">
              <h2><i class="fas fa-folder-open"></i> Auto-Created Structure</h2>
              <p>Generated instantly when you register a school.</p>
            </div>
            <div class="card-body folder-tree">
              <code>schools/{id}_{school_name}/</code><br>
              &nbsp;&nbsp;├── <code>login.php</code><span class="tag green">school_id set</span><br>
              &nbsp;&nbsp;├── <code>school.json</code><br>
              &nbsp;&nbsp;└── <code>uploads/</code><br>
              &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;├── <code>admins/</code><span class="tag blue">admin photo here</span><br>
              &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;├── <code>students/</code><br>
              &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;├── <code>teachers/</code><br>
              &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;├── <code>badges/</code><br>
              &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;└── <code>documents/</code>
            </div>
          </div>

          <!-- Mini school summary -->
          <?php if (!empty($schools)): ?>
          <div class="card">
            <div class="card-head">
              <h2><i class="fas fa-chart-bar"></i> Platform Overview</h2>
            </div>
            <div class="card-body" style="display:flex;flex-direction:column;gap:9px;">
              <?php foreach($schools as $s): $st=$s['status']??'active'; ?>
              <div style="display:flex;align-items:center;gap:10px;padding:8px 10px;border-radius:8px;background:var(--g1);border:1px solid var(--g2);">
                <div style="width:30px;height:30px;border-radius:7px;background:linear-gradient(135deg,var(--navy),var(--navy2));display:flex;align-items:center;justify-content:center;font-size:14px;overflow:hidden;flex-shrink:0;">
                  <?php if(!empty($s['badge'])): ?><img src="<?php echo htmlspecialchars($s['badge']);?>" style="width:100%;height:100%;object-fit:cover;"><?php else: ?>🏫<?php endif;?>
                </div>
                <div style="flex:1;min-width:0;font-size:12px;">
                  <div style="font-weight:700;color:var(--navy);overflow:hidden;text-overflow:ellipsis;white-space:nowrap;"><?php echo htmlspecialchars($s['school_name']);?></div>
                  <div style="color:var(--g3);font-size:11px;"><?php echo htmlspecialchars($s['location']??'—');?></div>
                </div>
                <span class="status-pill <?php echo $st;?>"><?php echo ucfirst($st);?></span>
              </div>
              <?php endforeach; ?>
            </div>
          </div>
          <?php endif; ?>
        </div>

      </div>
    </div><!-- /pane-register -->

    <!-- ══ TAB: SCHOOLS LIST ══ -->
    <div class="tab-pane" id="pane-schools">
      <div class="card">
        <div class="card-head">
          <h2><i class="fas fa-school"></i> Registered Schools</h2>
          <p>Toggle active/inactive status, view admins, or remove a school.</p>
        </div>
        <div class="card-body">
          <div class="list-toolbar">
            <div class="search-box">
              <i class="fas fa-search"></i>
              <input type="text" id="listSearch" placeholder="Search schools…" oninput="filterList()"/>
            </div>
            <div class="total-badge"><?php echo count($schools);?> school<?php echo count($schools)!==1?'s':'';?></div>
          </div>

          <div id="schoolsList">
            <?php if (count($schools) > 0): ?>
              <?php foreach ($schools as $s):
                $sid    = (int)$s['school_id'];
                $snm    = htmlspecialchars($s['school_name']);
                $sloc   = htmlspecialchars($s['location'] ?? '—');
                $sbdg   = !empty($s['badge'])  ? htmlspecialchars($s['badge'])  : '';
                $aphoto = !empty($s['photo'])  ? htmlspecialchars($s['photo'])  : '';
                $adm    = !empty($s['username'])
                          ? htmlspecialchars($s['first_name'].' '.$s['last_name']) : 'No admin';
                $admu   = !empty($s['username']) ? htmlspecialchars($s['username']) : '—';
                $date   = date('d M Y', strtotime($s['created_at']));
                $status = $s['status'] ?? 'active';
              ?>
              <div class="school-row"
                   data-name="<?php echo strtolower($snm);?>"
                   data-loc="<?php echo strtolower($sloc);?>">

                <!-- School badge -->
                <div class="s-badge">
                  <?php if($sbdg): ?><img src="<?php echo $sbdg;?>" alt=""><?php else: ?>🏫<?php endif;?>
                </div>

                <!-- School info -->
                <div class="s-info">
                  <h4><?php echo $snm;?></h4>
                  <span>
                    <i class="fas fa-map-marker-alt" style="font-size:10px;"></i>
                    <?php echo $sloc;?> &nbsp;·&nbsp; <?php echo $date;?>
                  </span>
                </div>

                <!-- Admin mini (hidden on mobile) -->
                <div class="s-admin-mini">
                  <div class="s-admin-photo">
                    <?php if($aphoto): ?>
                      <img src="<?php echo $aphoto;?>" alt="">
                    <?php else: ?>
                      <i class="fas fa-user" style="color:var(--g3);font-size:12px;"></i>
                    <?php endif;?>
                  </div>
                  <div class="s-admin-txt">
                    <strong><?php echo $adm;?></strong>
                    <span><?php echo $admu;?></span>
                  </div>
                </div>

                <!-- Status pill -->
                <span class="status-pill <?php echo $status;?>"><?php echo ucfirst($status);?></span>

                <!-- Actions -->
                <div class="s-actions">
                  <?php if ($status === 'active'): ?>
                    <form method="POST" style="display:contents;">
                      <input type="hidden" name="action" value="toggle_status"/>
                      <input type="hidden" name="school_id" value="<?php echo $sid;?>"/>
                      <input type="hidden" name="new_status" value="inactive"/>
                      <button type="submit" class="btn-toggle deactivate">
                        <i class="fas fa-pause"></i> Deactivate
                      </button>
                    </form>
                  <?php else: ?>
                    <form method="POST" style="display:contents;">
                      <input type="hidden" name="action" value="toggle_status"/>
                      <input type="hidden" name="school_id" value="<?php echo $sid;?>"/>
                      <input type="hidden" name="new_status" value="active"/>
                      <button type="submit" class="btn-toggle activate">
                        <i class="fas fa-play"></i> Activate
                      </button>
                    </form>
                  <?php endif;?>

                  <button type="button" class="btn-del" title="Edit Admin"
                    style="color:var(--blue);"
                    onclick="openEditAdmin(<?php echo $sid; ?>,<?php echo $sid; ?>,
                      '<?php echo addslashes($s['first_name']??''); ?>',
                      '<?php echo addslashes($s['last_name']??''); ?>',
                      '<?php echo addslashes($s['username']??''); ?>')">
                    <i class="fas fa-user-edit"></i>
                  </button>
                  <form method="POST" style="display:contents;"
                        onsubmit="return confirm('Delete <?php echo addslashes($snm);?> and ALL data? This cannot be undone.')">
                    <input type="hidden" name="action" value="delete_school"/>
                    <input type="hidden" name="school_id" value="<?php echo $sid;?>"/>
                    <button type="submit" class="btn-del" title="Delete School">
                      <i class="fas fa-trash-alt"></i>
                    </button>
                  </form>
                </div>

              </div>
              <?php endforeach;?>
            <?php else:?>
              <div class="empty-state">
                <i class="fas fa-school"></i>
                <p>No schools registered yet.<br>Use <strong>Register New School</strong> to add one.</p>
              </div>
            <?php endif;?>
          </div>
        </div>
      </div>
    </div><!-- /pane-schools -->

  </div>
</main>

<!-- Edit Admin Modal -->
<div id="editAdminModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:9000;align-items:center;justify-content:center;">
  <div style="background:#fff;border-radius:16px;padding:28px;width:100%;max-width:440px;box-shadow:0 20px 60px rgba(0,0,0,.3);max-height:90vh;overflow-y:auto;">
    <h3 style="font-size:16px;font-weight:700;color:var(--navy);margin-bottom:18px;display:flex;align-items:center;justify-content:space-between;">
      Edit Admin Info
      <button onclick="closeEditAdmin()" style="background:none;border:none;font-size:22px;cursor:pointer;color:var(--g3);">&times;</button>
    </h3>
    <form method="POST" autocomplete="off">
      <input type="hidden" name="action" value="edit_admin"/>
      <input type="hidden" name="admin_id" id="ea_admin_id"/>
      <input type="hidden" name="edit_school_id" id="ea_school_id"/>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
        <div class="fg"><label>First Name</label><input type="text" name="edit_first" id="ea_first" required/></div>
        <div class="fg"><label>Last Name</label><input type="text" name="edit_last" id="ea_last" required/></div>
        <div class="fg" style="grid-column:1/-1;"><label>Username</label><input type="text" name="edit_username" id="ea_username" required autocomplete="off"/></div>
        <div class="fg" style="grid-column:1/-1;"><label>New Password <span style="font-size:10px;color:var(--g3);font-weight:400;">(leave blank to keep current)</span></label><input type="password" name="edit_password" id="ea_password" autocomplete="new-password" placeholder="Enter new password or leave blank"/></div>
      </div>
      <button type="submit" class="btn-submit" style="margin-top:10px;"><i class="fas fa-save"></i> Save Changes</button>
    </form>
  </div>
</div>

<footer>
  <p>Developed by <strong>dSchools</strong> &nbsp;·&nbsp; © <?php echo date('Y'); ?> Super Admin Panel</p>
</footer>

<script>
  // Clear saved passwords on load
  window.addEventListener('load', () => {
    const pw = document.getElementById('adminPass');
    if (pw) pw.value = '';
    // Auto-scroll to flash notice
    document.getElementById('flashNotice')?.scrollIntoView({behavior:'smooth',block:'center'});
  });

  // ── Tab switching ──
  function openTab(name) {
    document.querySelectorAll('.tab-pane').forEach(p => p.classList.remove('active'));
    document.querySelectorAll('.vtab').forEach(t => t.classList.remove('active'));
    document.getElementById('pane-' + name).classList.add('active');
    document.getElementById('tab-'  + name).classList.add('active');
  }

  // ── Mobile hamburger ──
  document.getElementById('burgerBtn').addEventListener('click', () =>
    document.getElementById('hdrDrawer').classList.toggle('open')
  );
  function closeDrawer() {
    document.getElementById('hdrDrawer').classList.remove('open');
  }

  // ── Image preview ──
  function previewImg(e, id) {
    const f = e.target.files[0]; if (!f) return;
    const img = document.getElementById(id);
    img.src = URL.createObjectURL(f);
    img.style.display = 'block';
  }

  // ── Password strength ──
  function checkPw(el) {
    const h = document.getElementById('pwHint'), l = el.value.length;
    if (!l)       { h.textContent='Minimum 8 characters recommended.'; h.style.color='var(--g3)'; }
    else if (l<6) { h.textContent='⚠ Too short!'; h.style.color='var(--red)'; }
    else if (l<8) { h.textContent='⚡ Almost there…'; h.style.color='var(--accent)'; }
    else          { h.textContent='✅ Looks good!'; h.style.color='var(--green)'; }
  }

  // ── Clear form ──
  function clearForm() {
    document.getElementById('regForm').reset();
    ['badgePrev','adminPrev'].forEach(id => {
      const el = document.getElementById(id);
      el.style.display='none'; el.src='';
    });
    document.getElementById('pwHint').textContent='Minimum 8 characters recommended.';
    document.getElementById('pwHint').style.color='var(--g3)';
    window.scrollTo({top:document.getElementById('regForm').offsetTop - 80, behavior:'smooth'});
  }

  // ── Search ──
  function filterList() {
    const q = document.getElementById('listSearch').value.toLowerCase().trim();
    document.querySelectorAll('.school-row').forEach(r => {
      r.style.display = (r.dataset.name.includes(q) || r.dataset.loc.includes(q)) ? '' : 'none';
    });
  }

  // ── Toast auto-dismiss with beep ──
  window.addEventListener('load', () => {
    const toast = document.getElementById('flashToast');
    if (!toast) return;
    // Beep
    try {
      const ctx = new (window.AudioContext || window.webkitAudioContext)();
      const osc = ctx.createOscillator();
      const gain = ctx.createGain();
      osc.connect(gain); gain.connect(ctx.destination);
      osc.type = 'sine'; osc.frequency.value = 880;
      gain.gain.setValueAtTime(0.15, ctx.currentTime);
      gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.35);
      osc.start(); osc.stop(ctx.currentTime + 0.35);
    } catch(e) {}
    // Auto-dismiss after 4 seconds
    setTimeout(() => {
      toast.style.transition = 'opacity .5s,transform .5s';
      toast.style.opacity = '0';
      toast.style.transform = 'translateX(60px)';
      setTimeout(() => toast.remove(), 500);
    }, 4000);
  });

  // ── Edit Admin Modal ──
  function openEditAdmin(adminId, schoolId, first, last, username) {
    document.getElementById('ea_admin_id').value    = adminId;
    document.getElementById('ea_school_id').value   = schoolId;
    document.getElementById('ea_first').value        = first;
    document.getElementById('ea_last').value         = last;
    document.getElementById('ea_username').value     = username;
    document.getElementById('ea_password').value     = '';
    document.getElementById('editAdminModal').style.display = 'flex';
  }
  function closeEditAdmin() {
    document.getElementById('editAdminModal').style.display = 'none';
  }
</script>


<script>
// ── PHOTO MODE SWITCHER ──
function setPhotoMode(mode) {
  const uploadArea  = document.getElementById('photoUploadArea');
  const cameraArea  = document.getElementById('photoCameraArea');
  const pmUpload    = document.getElementById('pmodeUpload');
  const pmCamera    = document.getElementById('pmodeCamera');

  if (mode === 'upload') {
    uploadArea.style.display  = '';
    cameraArea.style.display  = 'none';
    pmUpload.classList.add('active');
    pmCamera.classList.remove('active');
    stopCamera();
  } else {
    uploadArea.style.display  = 'none';
    cameraArea.style.display  = '';
    pmUpload.classList.remove('active');
    pmCamera.classList.add('active');
    document.getElementById('cameraPhotoData').value = '';
    document.getElementById('cameraCaptured').style.display = 'none';
    document.getElementById('cameraStream').style.display = '';
    document.getElementById('btnSnap').style.display   = 'none';
    document.getElementById('btnRetake').style.display = 'none';
    document.getElementById('btnStartCam').style.display = '';
  }
}

let cameraStreamRef = null;

function startCamera() {
  const video = document.getElementById('cameraStream');
  if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
    alert('Camera not supported in this browser. Please use Chrome/Firefox on HTTPS or localhost.');
    return;
  }
  const constraints = [
    { video: { facingMode: { ideal: 'user' }, width: { ideal: 400 }, height: { ideal: 400 } }, audio: false },
    { video: { facingMode: 'user' }, audio: false },
    { video: true, audio: false }
  ];
  function tryNext(i) {
    if (i >= constraints.length) { alert('Could not start camera. Try the Upload tab instead.'); return; }
    navigator.mediaDevices.getUserMedia(constraints[i])
      .then(stream => {
        cameraStreamRef = stream;
        video.srcObject  = stream;
        video.style.display = '';
        video.setAttribute('playsinline','');
        video.play().catch(()=>{});
        document.getElementById('btnStartCam').style.display = 'none';
        document.getElementById('btnSnap').style.display     = '';
      })
      .catch(err => {
        if (err.name === 'NotAllowedError') { alert('Camera permission denied. Allow camera access in browser settings.'); }
        else if (err.name === 'NotFoundError') { alert('No camera found. Use the Upload tab instead.'); }
        else { tryNext(i+1); }
      });
  }
  tryNext(0);
}

function snapPhoto() {
  const video   = document.getElementById('cameraStream');
  const canvas  = document.getElementById('cameraCanvas');
  const preview = document.getElementById('cameraCaptured');
  // Square 1:1 crop from centre
  const vw = video.videoWidth || 400, vh = video.videoHeight || 400;
  const size = Math.min(vw, vh);
  const sx = (vw - size) / 2, sy = (vh - size) / 2;
  canvas.width = canvas.height = 400;
  canvas.getContext('2d').drawImage(video, sx, sy, size, size, 0, 0, 400, 400);

  const dataUrl = canvas.toDataURL('image/jpeg', 0.9);
  document.getElementById('cameraPhotoData').value = dataUrl;

  preview.src           = dataUrl;
  preview.style.display = 'block';
  video.style.display   = 'none';

  document.getElementById('btnSnap').style.display   = 'none';
  document.getElementById('btnRetake').style.display = '';
  stopCamera();
}

function retakePhoto() {
  document.getElementById('cameraPhotoData').value  = '';
  document.getElementById('cameraCaptured').style.display = 'none';
  document.getElementById('cameraStream').style.display   = '';
  document.getElementById('btnRetake').style.display      = 'none';
  document.getElementById('btnStartCam').style.display    = '';
  startCamera();
}

function stopCamera() {
  if (cameraStreamRef) {
    cameraStreamRef.getTracks().forEach(t => t.stop());
    cameraStreamRef = null;
  }
}

// Stop camera if user navigates away
window.addEventListener('beforeunload', stopCamera);
</script>

</body>
</html>
<?php endif; ?>
