<?php
session_start();

// ── DB CONNECTION ──
$conn = mysqli_connect("localhost", "root", "", "dschools");
if (!$conn) die("Connection failed: " . mysqli_connect_error());

// ── GET SCHOOL ID FROM URL ──
$school_id = (int)($_GET['school_id'] ?? 0);

if ($school_id <= 0) {
    mysqli_close($conn);
    header("Location: index.php");
    exit;
}

// ── FETCH SCHOOL ──
$school = null;
$res = mysqli_query($conn,
    "SELECT school_id, school_name, location, motto, badge, school_type, status
     FROM school WHERE school_id = $school_id LIMIT 1");
if ($res) $school = mysqli_fetch_assoc($res);

// School not found or inactive → back to index
if (!$school || ($school['status'] ?? 'active') === 'inactive') {
    mysqli_close($conn);
    header("Location: index.php?error=school_not_found");
    exit;
}

// ── COMPUTE CORRECT SCHOOL FOLDER PATH ──
// Matches exactly what super_admin.php creates: {school_id}_{slug}
$_slug        = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/', '_', $school['school_name']), '_'));
$_folder_name = $school_id . '_' . $_slug;
$_school_base = "schools/$_folder_name";

// ── HANDLE LOGIN ──
$error      = '';
$role       = $_POST['role'] ?? $_GET['role'] ?? 'student';
$valid_roles = ['student', 'teacher', 'admin'];
$role        = in_array($role, $valid_roles) ? $role : 'student';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['login_submit'])) {
    $role       = in_array($_POST['role'] ?? '', $valid_roles) ? $_POST['role'] : 'student';
    $id_number  = trim(mysqli_real_escape_string($conn, $_POST['id_number']  ?? ''));
    $password   = $_POST['password'] ?? '';

    if ($id_number && $password) {

        if ($role === 'student') {
            // Student: match student_number
            $q = mysqli_query($conn,
                "SELECT student_id, first_name, last_name, student_number, password
                 FROM student
                 WHERE school_id = $school_id AND student_number = '$id_number'
                 LIMIT 1");
            $u = $q ? mysqli_fetch_assoc($q) : null;
            if ($u && !empty($u['password']) && password_verify($password, $u['password'])) {
                $_SESSION['school_id']  = $school_id;
                $_SESSION['role']       = 'student';
                $_SESSION['user_id']    = $u['student_id'];
                $_SESSION['user_name']  = $u['first_name'] . ' ' . $u['last_name'];
                $_SESSION['username']   = $u['student_number'];
                mysqli_close($conn);
                header("Location: $_school_base/student/dashboard.php");
                exit;
            } else {
                $error = "Incorrect student number or password.";
            }

        } elseif ($role === 'teacher') {
            // Teacher: match teacher_number or email
            $q = mysqli_query($conn,
                "SELECT teacher_id, first_name, last_name, teacher_number, password
                 FROM teacher
                 WHERE school_id = $school_id
                   AND (teacher_number = '$id_number' OR email = '$id_number')
                 LIMIT 1");
            $u = $q ? mysqli_fetch_assoc($q) : null;
            if ($u && !empty($u['password']) && password_verify($password, $u['password'])) {
                $_SESSION['school_id']  = $school_id;
                $_SESSION['role']       = 'teacher';
                $_SESSION['user_id']    = $u['teacher_id'];
                $_SESSION['user_name']  = $u['first_name'] . ' ' . $u['last_name'];
                $_SESSION['username']   = $u['teacher_number'];
                mysqli_close($conn);
                header("Location: $_school_base/teacher/dashboard.php");
                exit;
            } else {
                $error = "Incorrect staff ID or password.";
            }

        } elseif ($role === 'admin') {
            // Admin: match username
            $q = mysqli_query($conn,
                "SELECT admin_id, first_name, last_name, username, password
                 FROM admin
                 WHERE school_id = $school_id AND username = '$id_number'
                 LIMIT 1");
            $u = $q ? mysqli_fetch_assoc($q) : null;
            if ($u && password_verify($password, $u['password'])) {
                $_SESSION['school_id']  = $school_id;
                $_SESSION['role']       = 'admin';
                $_SESSION['user_id']    = $u['admin_id'];
                $_SESSION['user_name']  = $u['first_name'] . ' ' . $u['last_name'];
                $_SESSION['username']   = $u['username'];
                mysqli_close($conn);
                header("Location: $_school_base/admin/dashboard.php");
                exit;
            } else {
                $error = "Incorrect username or password.";
            }
        }

    } else {
        $error = "Please fill in all fields.";
    }
}

mysqli_close($conn);

// ── VIEW DATA ──
$school_name  = htmlspecialchars($school['school_name']);
$school_loc   = htmlspecialchars($school['location']    ?? '');
$school_motto = htmlspecialchars($school['motto']       ?? '');
$school_badge = !empty($school['badge']) ? htmlspecialchars($school['badge']) : '';
$school_type  = htmlspecialchars($school['school_type'] ?? 'School');

// Role display config
$role_config = [
    'student' => [
        'label'       => 'Student',
        'icon'        => 'fa-user-graduate',
        'id_label'    => 'Student Number',
        'id_ph'       => 'Enter your student number',
        'color'       => '#1a56db',
    ],
    'teacher' => [
        'label'       => 'Teacher',
        'icon'        => 'fa-chalkboard-teacher',
        'id_label'    => 'Staff ID / Email',
        'id_ph'       => 'Enter your staff ID or email',
        'color'       => '#16a34a',
    ],
    'admin'   => [
        'label'       => 'Administrator',
        'icon'        => 'fa-user-shield',
        'id_label'    => 'Admin Username',
        'id_ph'       => 'Enter your admin username',
        'color'       => '#c2410c',
    ],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title><?php echo $school_name; ?> – Sign In</title>
  <link rel="icon" href="assets/images/logo/favicon.png"/>
  <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&family=Playfair+Display:ital,wght@0,700;1,700&display=swap" rel="stylesheet"/>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>
  <style>
    :root {
      --navy:   #0f2044;
      --navy2:  #1a3260;
      --blue:   #1a56db;
      --bluelt: #e8f0fe;
      --accent: #f0a500;
      --white:  #ffffff;
      --g1:     #f4f6fb;
      --g2:     #e2e8f4;
      --g3:     #8a9ab8;
      --text:   #1e2a3a;
      --red:    #dc2626;
      --rad:    12px;
    }

    *, *::before, *::after { margin:0; padding:0; box-sizing:border-box; }

    body {
      font-family: 'Manrope', sans-serif;
      min-height: 100vh;
      display: flex;
      flex-direction: column;
      background: linear-gradient(150deg, var(--navy) 0%, var(--navy2) 50%, #1b3a6b 100%);
      position: relative;
    }

    body::after {
      content: ''; position: fixed; inset: 0;
      background-image: radial-gradient(rgba(255,255,255,.035) 1px, transparent 1px);
      background-size: 28px 28px; pointer-events: none; z-index: 0;
    }

    a { text-decoration: none; color: inherit; }

    /* ── TOP BAR ── */
    .top-bar {
      position: relative; z-index: 10;
      display: flex; align-items: center;
      justify-content: space-between;
      padding: 14px 28px;
    }

    .dschools-brand {
      font-size: 15px; font-weight: 800;
      color: rgba(255,255,255,.5); letter-spacing: -.01em;
    }

    .dschools-brand em { color: var(--accent); font-style: normal; }

    .back-link {
      display: inline-flex; align-items: center; gap: 6px;
      font-size: 13px; font-weight: 600;
      color: rgba(255,255,255,.5);
      background: rgba(255,255,255,.07);
      border: 1px solid rgba(255,255,255,.1);
      padding: 6px 14px; border-radius: 8px;
      transition: all .2s;
    }

    .back-link:hover { color: #fff; background: rgba(255,255,255,.14); }

    /* ── MAIN ── */
    main {
      flex: 1; display: flex; align-items: center;
      justify-content: center;
      padding: 16px 16px 36px;
      position: relative; z-index: 1;
    }

    /* ── CARD ── */
    .login-card {
      width: 100%; max-width: 460px;
      background: var(--white);
      border-radius: 22px;
      overflow: hidden;
      box-shadow: 0 30px 80px rgba(0,0,0,.4), 0 0 0 1px rgba(255,255,255,.06);
      animation: riseUp .55s cubic-bezier(.16,1,.3,1) both;
    }

    @keyframes riseUp {
      from { opacity: 0; transform: translateY(32px); }
      to   { opacity: 1; transform: translateY(0); }
    }

    /* ── SCHOOL IDENTITY BANNER ── */
    .school-banner {
      background: linear-gradient(135deg, var(--navy) 0%, var(--navy2) 100%);
      padding: 32px 32px 28px;
      text-align: center;
      position: relative;
      overflow: hidden;
    }

    .school-banner::before {
      content: ''; position: absolute;
      bottom: -50px; right: -50px;
      width: 180px; height: 180px; border-radius: 50%;
      background: rgba(255,255,255,.04);
    }

    .school-banner::after {
      content: ''; position: absolute;
      top: -40px; left: -40px;
      width: 140px; height: 140px; border-radius: 50%;
      background: rgba(240,165,0,.05);
    }

    /* Badge */
    .badge-ring {
      position: relative; z-index: 1;
      width: 88px; height: 88px;
      margin: 0 auto 16px;
      border-radius: 0;
      border: none;
      padding: 0;
      background: transparent;
    }

    .badge-ring-inner {
      width: 100%; height: 100%;
      border-radius: 0;
      overflow: hidden;
      background: transparent;
      display: flex; align-items: center; justify-content: center;
      font-size: 36px;
    }

    .badge-ring-inner img {
      width: 100%; height: 100%; object-fit: contain; border-radius: 0; border: none;
    }

    .school-banner h1 {
      position: relative; z-index: 1;
      font-family: 'Playfair Display', serif;
      font-size: 19px; font-weight: 700;
      color: #fff; line-height: 1.25;
      margin-bottom: 5px;
    }

    .school-loc {
      position: relative; z-index: 1;
      font-size: 12px; color: rgba(255,255,255,.5);
      margin-bottom: 12px;
    }

    .school-loc i { font-size: 10px; margin-right: 3px; }

    .school-motto {
      position: relative; z-index: 1;
      font-family: 'Playfair Display', serif;
      font-style: italic;
      font-size: 13px;
      color: var(--accent);
      line-height: 1.6;
      padding: 8px 16px;
      background: rgba(240,165,0,.1);
      border: 1px solid rgba(240,165,0,.2);
      border-radius: 8px;
      display: inline-block;
      max-width: 320px;
    }

    /* ── FORM BODY ── */
    .form-body { padding: 28px 32px 32px; }

    /* Role selector */
    .role-selector {
      display: grid;
      grid-template-columns: repeat(3, 1fr);
      gap: 8px;
      margin-bottom: 24px;
    }

    .role-btn {
      display: flex; flex-direction: column;
      align-items: center; gap: 6px;
      padding: 12px 8px;
      border: 2px solid var(--g2);
      border-radius: var(--rad);
      background: var(--g1);
      cursor: pointer;
      transition: all .22s;
      font-family: 'Manrope', sans-serif;
    }

    .role-btn i {
      font-size: 20px;
      color: var(--g3);
      transition: color .22s;
    }

    .role-btn span {
      font-size: 11px; font-weight: 700;
      letter-spacing: .04em; text-transform: uppercase;
      color: var(--g3);
      transition: color .22s;
    }

    .role-btn:hover {
      border-color: var(--blue);
      background: var(--bluelt);
    }

    .role-btn:hover i,
    .role-btn:hover span { color: var(--blue); }

    .role-btn.active[data-role="student"] { border-color:#1a56db; background:#e8f0fe; }
    .role-btn.active[data-role="student"] i,
    .role-btn.active[data-role="student"] span { color:#1a56db; }

    .role-btn.active[data-role="teacher"] { border-color:#16a34a; background:#dcfce7; }
    .role-btn.active[data-role="teacher"] i,
    .role-btn.active[data-role="teacher"] span { color:#16a34a; }

    .role-btn.active[data-role="admin"]   { border-color:#c2410c; background:#fff7ed; }
    .role-btn.active[data-role="admin"]   i,
    .role-btn.active[data-role="admin"]   span { color:#c2410c; }

    /* Active indicator dot */
    .role-btn.active { position: relative; }
    .role-btn.active::after {
      content: ''; position: absolute;
      top: 7px; right: 7px;
      width: 7px; height: 7px;
      border-radius: 50%;
      background: currentColor;
    }

    /* Who you are label */
    .role-label-row {
      display: flex; align-items: center; gap: 8px;
      margin-bottom: 18px;
    }

    .role-label-row .rl-icon {
      width: 32px; height: 32px; border-radius: 8px;
      background: var(--bluelt);
      display: flex; align-items: center; justify-content: center;
      font-size: 15px; color: var(--blue);
      transition: background .2s, color .2s;
    }

    .role-label-row .rl-text {
      font-size: 13px; font-weight: 700;
      color: var(--navy);
    }

    .role-label-row .rl-sub {
      font-size: 11px; color: var(--g3);
    }

    /* Error box */
    .err-box {
      display: none; align-items: center; gap: 8px;
      background: #fee2e2; color: #991b1b;
      border: 1px solid #fca5a5;
      border-radius: 9px; padding: 10px 13px;
      font-size: 13px; margin-bottom: 16px;
    }

    .err-box.show { display: flex; }

    /* Input fields */
    .fg { margin-bottom: 14px; }

    .fg label {
      display: block; font-size: 11px; font-weight: 700;
      text-transform: uppercase; letter-spacing: .05em;
      color: var(--navy); margin-bottom: 6px;
    }

    .fw { position: relative; }

    .fw i.fi {
      position: absolute; left: 13px; top: 50%;
      transform: translateY(-50%);
      color: var(--g3); font-size: 14px;
      pointer-events: none; transition: color .2s;
    }

    .fw:focus-within i.fi { color: var(--blue); }

    .fg input {
      width: 100%;
      padding: 12px 14px 12px 40px;
      border: 1.5px solid var(--g2);
      border-radius: var(--rad);
      font-family: 'Manrope', sans-serif;
      font-size: 14px; color: var(--text);
      background: var(--g1);
      outline: none;
      transition: border-color .2s, box-shadow .2s, background .2s;
    }

    .fg input:focus {
      border-color: var(--blue);
      box-shadow: 0 0 0 3px rgba(26,86,219,.1);
      background: var(--white);
    }

    .fg input::placeholder { color: #b8c6d8; }

    .toggle-pw {
      position: absolute; right: 13px; top: 50%;
      transform: translateY(-50%);
      background: none; border: none;
      color: var(--g3); cursor: pointer;
      font-size: 14px; transition: color .2s; padding: 0;
    }

    .toggle-pw:hover { color: var(--navy); }

    /* Submit button */
    .btn-signin {
      width: 100%; padding: 13px;
      background: var(--navy);
      color: var(--white);
      border: none; border-radius: var(--rad);
      font-family: 'Manrope', sans-serif;
      font-size: 15px; font-weight: 700;
      cursor: pointer;
      transition: background .2s, transform .15s, box-shadow .2s;
      display: flex; align-items: center; justify-content: center; gap: 9px;
      position: relative; overflow: hidden;
      margin-top: 6px;
    }

    .btn-signin:hover {
      background: var(--blue);
      transform: translateY(-1px);
      box-shadow: 0 8px 24px rgba(26,86,219,.3);
    }

    .btn-signin:active { transform: translateY(0); }

    .btn-signin.loading { pointer-events: none; color: transparent; }
    .btn-signin.loading::after {
      content: ''; position: absolute;
      width: 18px; height: 18px;
      top: 50%; left: 50%;
      transform: translate(-50%,-50%);
      border: 2px solid rgba(255,255,255,.3);
      border-top-color: #fff;
      border-radius: 50%;
      animation: spin .6s linear infinite;
    }

    @keyframes spin { to { transform: translate(-50%,-50%) rotate(360deg); } }

    /* ── REGISTRATION NOTE ── */
    .reg-note {
      margin-top: 20px;
      padding: 14px 16px;
      background: var(--g1);
      border: 1px solid var(--g2);
      border-radius: 10px;
      display: flex; align-items: flex-start; gap: 10px;
    }

    .reg-note i {
      font-size: 16px; color: var(--accent);
      margin-top: 1px; flex-shrink: 0;
    }

    .reg-note p {
      font-size: 12px; color: var(--g3); line-height: 1.6;
    }

    .reg-note p strong { color: var(--text); }

    /* ── FOOTER ── */
    footer {
      position: relative; z-index: 1;
      text-align: center; padding: 14px;
      font-size: 12px; color: rgba(255,255,255,.25);
    }

    footer a { color: rgba(255,255,255,.4); transition: color .2s; }
    footer a:hover { color: #fff; }

    /* ── RESPONSIVE ── */
    @media (max-width: 500px) {
      .form-body { padding: 22px 20px 26px; }
      .school-banner { padding: 26px 20px 22px; }
    }
  </style>
</head>
<body>

<?php if(isset($_GET['timeout'])): ?>
<div style="background:#fee2e2;color:#991b1b;border:1px solid #fca5a5;padding:10px 20px;font-size:13px;text-align:center;position:relative;z-index:10;">
  <i class="fas fa-clock"></i> Your session expired due to inactivity. Please sign in again.
</div>
<?php endif; ?>
<!-- TOP BAR -->
<div class="top-bar">
  <div class="dschools-brand">d<em>Schools</em></div>
  <a href="index.php#select-school" class="back-link">
    <i class="fas fa-arrow-left"></i> All Schools
  </a>
</div>

<!-- MAIN -->
<main>
  <div class="login-card">

    <!-- SCHOOL IDENTITY BANNER -->
    <div class="school-banner">
      <div class="badge-ring">
        <div class="badge-ring-inner">
          <?php if ($school_badge): ?>
            <img src="<?php echo $school_badge; ?>" alt="<?php echo $school_name; ?> badge"/>
          <?php else: ?>
            🏫
          <?php endif; ?>
        </div>
      </div>

      <h1><?php echo $school_name; ?></h1>

      <?php /* Location and school type intentionally hidden per admin settings */ ?>

      <?php if ($school_motto): ?>
        <div class="school-motto">"<?php echo $school_motto; ?>"</div>
      <?php endif; ?>
    </div>

    <!-- FORM BODY -->
    <div class="form-body">

      <!-- Role Selector -->
      <div class="role-selector" id="roleSelector">
        <button type="button" class="role-btn <?php echo $role==='student'?'active':''; ?>"
                data-role="student" onclick="switchRole('student')">
          <i class="fas fa-user-graduate"></i>
          <span>Student</span>
        </button>
        <button type="button" class="role-btn <?php echo $role==='teacher'?'active':''; ?>"
                data-role="teacher" onclick="switchRole('teacher')">
          <i class="fas fa-chalkboard-teacher"></i>
          <span>Teacher</span>
        </button>
        <button type="button" class="role-btn <?php echo $role==='admin'?'active':''; ?>"
                data-role="admin" onclick="switchRole('admin')">
          <i class="fas fa-user-shield"></i>
          <span>Admin</span>
        </button>
      </div>

      <!-- Active role label -->
      <div class="role-label-row" id="roleLabelRow">
        <div class="rl-icon" id="rlIcon"><i class="fas fa-user-graduate" id="rlIconI"></i></div>
        <div>
          <div class="rl-text" id="rlText">Signing in as Student</div>
          <div class="rl-sub" id="rlSub">Enter your student number and password</div>
        </div>
      </div>

      <!-- Error -->
      <div class="err-box <?php echo $error?'show':''; ?>" id="errBox">
        <i class="fas fa-exclamation-circle"></i>
        <span id="errText"><?php echo htmlspecialchars($error); ?></span>
      </div>

      <!-- Form -->
      <form method="POST" autocomplete="off" id="loginForm">
        <input type="hidden" name="login_submit" value="1"/>
        <input type="hidden" name="role" id="roleInput" value="<?php echo $role; ?>"/>

        <!-- ID Number -->
        <div class="fg">
          <label id="idLabel">
            <?php echo $role_config[$role]['id_label']; ?>
          </label>
          <div class="fw">
            <i class="fas fa-id-card fi" id="idIcon"></i>
            <input type="text" name="id_number" id="idInput"
                   placeholder="<?php echo $role_config[$role]['id_ph']; ?>"
                   autocomplete="off" required/>
          </div>
        </div>

        <!-- Password -->
        <div class="fg">
          <label>Password</label>
          <div class="fw">
            <i class="fas fa-lock fi"></i>
            <input type="password" name="password" id="pwInput"
                   placeholder="Enter your password"
                   autocomplete="new-password" required/>
            <button type="button" class="toggle-pw" onclick="togglePw()">
              <i class="fas fa-eye" id="pwEye"></i>
            </button>
          </div>
        </div>

        <button type="submit" class="btn-signin" id="signinBtn"
                onclick="this.classList.add('loading')">
          <i class="fas fa-sign-in-alt"></i> Sign In
        </button>
      </form>

      <!-- Registration Note -->
      <div class="reg-note">
        <i class="fas fa-info-circle"></i>
        <p>
          <strong>Don't have an account?</strong><br>
          Account registration is managed by the school administration.
          Please visit the <strong>school office</strong> or contact the
          <strong>Director of Studies</strong> to get your login credentials.
        </p>
      </div>

    </div>
  </div>
</main>

<!-- FOOTER -->
<footer>
  <p>
    Developed by <strong>dSchools</strong> &nbsp;·&nbsp; © <?php echo date('Y'); ?> <?php echo $school_name; ?>
  </p>
</footer>

<script>
  // Role config
  const cfg = {
    student: {
      label:  'Signing in as Student',
      sub:    'Enter your student number and password',
      idLabel:'Student Number',
      idPh:   'Enter your student number',
      icon:   'fa-user-graduate',
      iconBg: '#e8f0fe', iconColor: '#1a56db',
    },
    teacher: {
      label:  'Signing in as Teacher',
      sub:    'Enter your staff ID or email and password',
      idLabel:'Staff ID / Email',
      idPh:   'Enter your staff ID or email',
      icon:   'fa-chalkboard-teacher',
      iconBg: '#dcfce7', iconColor: '#16a34a',
    },
    admin: {
      label:  'Signing in as Administrator',
      sub:    'Enter your admin username and password',
      idLabel:'Admin Username',
      idPh:   'Enter your admin username',
      icon:   'fa-user-shield',
      iconBg: '#fff7ed', iconColor: '#c2410c',
    },
  };

  function switchRole(role) {
    const r = cfg[role];

    // Update hidden input
    document.getElementById('roleInput').value = role;

    // Update role buttons
    document.querySelectorAll('.role-btn').forEach(b => b.classList.remove('active'));
    document.querySelector(`.role-btn[data-role="${role}"]`).classList.add('active');

    // Update label row
    document.getElementById('rlText').textContent  = r.label;
    document.getElementById('rlSub').textContent   = r.sub;
    const iconEl  = document.getElementById('rlIconI');
    const iconBox = document.getElementById('rlIcon');
    iconEl.className      = 'fas ' + r.icon;
    iconBox.style.background  = r.iconBg;
    iconBox.style.color       = r.iconColor;

    // Update input label & placeholder
    document.getElementById('idLabel').textContent       = r.idLabel;
    document.getElementById('idInput').placeholder       = r.idPh;
    document.getElementById('idInput').value             = '';
    document.getElementById('pwInput').value             = '';
    document.getElementById('errBox').classList.remove('show');

    // Animate
    const form = document.getElementById('loginForm');
    form.style.animation = 'none';
    form.offsetHeight;
    form.style.animation = 'riseUp .25s ease';
  }

  function togglePw() {
    const pw  = document.getElementById('pwInput');
    const eye = document.getElementById('pwEye');
    if (pw.type === 'password') { pw.type = 'text';     eye.className = 'fas fa-eye-slash'; }
    else                        { pw.type = 'password'; eye.className = 'fas fa-eye'; }
  }

  // Initialise label on load
  switchRole('<?php echo $role; ?>');
</script>

</body>
</html>
