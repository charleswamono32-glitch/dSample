<?php
session_start();

// ── AUTH CHECK + SESSION TIMEOUT (30 min) ──
if (!empty($_SESSION['last_active']) && (time() - $_SESSION['last_active'] > 1800)) {
    session_destroy();
    header("Location: ../../../login.php?timeout=1");
    exit;
}
$_SESSION['last_active'] = time();
if (empty($_SESSION['role']) || $_SESSION['role'] !== 'admin' || empty($_SESSION['school_id'])) {
    // dashboard is at schools/{id_slug}/admin/dashboard.php
    // login.php is at root — go up 3 levels
    $sid = $_SESSION['school_id'] ?? '';
    header("Location: ../../../login.php" . ($sid ? "?school_id=$sid" : ''));
    exit;
}

$school_id = (int)$_SESSION['school_id'];
$admin_id  = (int)$_SESSION['user_id'];

// ── DB ──
$conn = mysqli_connect("localhost","root","","dschools");
if (!$conn) die("DB error: " . mysqli_connect_error());

// ── AUTO-ADD MISSING COLUMNS ──
$alter_checks = [
    "SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA='dschools' AND TABLE_NAME='student' AND COLUMN_NAME='password'"
        => "ALTER TABLE student ADD COLUMN password VARCHAR(255) NULL",
    "SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA='dschools' AND TABLE_NAME='student' AND COLUMN_NAME='date_of_birth'"
        => "ALTER TABLE student ADD COLUMN date_of_birth DATE NULL",
    "SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA='dschools' AND TABLE_NAME='student' AND COLUMN_NAME='photo'"
        => "ALTER TABLE student ADD COLUMN photo VARCHAR(255) NULL",
    "SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA='dschools' AND TABLE_NAME='teacher' AND COLUMN_NAME='password'"
        => "ALTER TABLE teacher ADD COLUMN password VARCHAR(255) NULL",
    "SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA='dschools' AND TABLE_NAME='teacher' AND COLUMN_NAME='photo'"
        => "ALTER TABLE teacher ADD COLUMN photo VARCHAR(255) NULL",
    "SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA='dschools' AND TABLE_NAME='student' AND COLUMN_NAME='gender'"
        => "ALTER TABLE student ADD COLUMN gender VARCHAR(10) NULL",
    "SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA='dschools' AND TABLE_NAME='student' AND COLUMN_NAME='parent_name'"
        => "ALTER TABLE student ADD COLUMN parent_name VARCHAR(100) NULL",
    "SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA='dschools' AND TABLE_NAME='student' AND COLUMN_NAME='parent_phone'"
        => "ALTER TABLE student ADD COLUMN parent_phone VARCHAR(30) NULL",
    "SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA='dschools' AND TABLE_NAME='student' AND COLUMN_NAME='date_joined'"
        => "ALTER TABLE student ADD COLUMN date_joined DATE NULL",
];
foreach ($alter_checks as $check => $alter) {
    $r = mysqli_query($conn, $check);
    if ($r && mysqli_num_rows($r) === 0) mysqli_query($conn, $alter);
}

// Create result table if not exists
// Fix old result table if it has broken FK to class_subject
mysqli_query($conn, "ALTER TABLE result DROP FOREIGN KEY IF EXISTS result_ibfk_2");
mysqli_query($conn, "ALTER TABLE result DROP INDEX IF EXISTS student_id");

mysqli_query($conn, "CREATE TABLE IF NOT EXISTS result (
    result_id       INT AUTO_INCREMENT PRIMARY KEY,
    school_id       INT NOT NULL,
    student_id      INT NOT NULL,
    subject_id      INT NOT NULL,
    session_id      INT DEFAULT NULL,
    term_id         INT DEFAULT NULL,
    class_id        INT DEFAULT NULL,
    stream_id       INT DEFAULT NULL,
    paper           VARCHAR(5) DEFAULT NULL,
    marks           DECIMAL(5,2) DEFAULT NULL,
    max_marks       DECIMAL(5,2) DEFAULT 100.00,
    grade           VARCHAR(5) DEFAULT NULL,
    entered_by      INT DEFAULT NULL,
    entered_by_type VARCHAR(10) DEFAULT 'admin',
    created_at      TIMESTAMP DEFAULT NOW(),
    updated_at      TIMESTAMP NULL ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_result (school_id,student_id,subject_id,session_id,paper)
)");
// Add columns if upgrading from old schema
foreach([
    "ALTER TABLE result ADD COLUMN IF NOT EXISTS session_id INT DEFAULT NULL",
    "ALTER TABLE result ADD COLUMN IF NOT EXISTS paper VARCHAR(5) DEFAULT NULL",
    "ALTER TABLE result ADD COLUMN IF NOT EXISTS max_marks DECIMAL(5,2) DEFAULT 100.00",
    "ALTER TABLE result ADD COLUMN IF NOT EXISTS entered_by INT DEFAULT NULL",
    "ALTER TABLE result ADD COLUMN IF NOT EXISTS entered_by_type VARCHAR(10) DEFAULT 'admin'",
    "ALTER TABLE result ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP NULL ON UPDATE CURRENT_TIMESTAMP",
] as $aq) mysqli_query($conn, $aq);

// exam_session table
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS exam_session (
    session_id      INT AUTO_INCREMENT PRIMARY KEY,
    school_id       INT NOT NULL,
    term_id         INT NOT NULL,
    exam_type       ENUM('BOT','MOT','EOT','OTHER') NOT NULL DEFAULT 'EOT',
    custom_name     VARCHAR(100) DEFAULT NULL,
    display_name    VARCHAR(150) DEFAULT NULL,
    start_date      DATE DEFAULT NULL,
    end_date        DATE DEFAULT NULL,
    extended_end    DATE DEFAULT NULL,
    is_launched     TINYINT(1) DEFAULT 0,
    report_visible_students TINYINT(1) DEFAULT 0,
    report_visible_teachers TINYINT(1) DEFAULT 1,
    scope           VARCHAR(50) DEFAULT 'all',
    created_at      TIMESTAMP DEFAULT NOW()
)");

// Create activity/schedule table if not exists
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS activity (
    activity_id  INT AUTO_INCREMENT PRIMARY KEY,
    school_id    INT NOT NULL,
    title        VARCHAR(200) NOT NULL,
    description  TEXT,
    activity_date DATE,
    created_at   TIMESTAMP DEFAULT NOW()
)");

// ── AUTO-CREATE: academic_term ──
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS academic_term (
    term_id      INT AUTO_INCREMENT PRIMARY KEY,
    school_id    INT NOT NULL,
    term_name    VARCHAR(20) NOT NULL,
    academic_year YEAR NOT NULL,
    start_date   DATE,
    end_date     DATE,
    is_current   TINYINT(1) NOT NULL DEFAULT 0,
    created_at   TIMESTAMP DEFAULT NOW()
)");
// ensure unique current term per school
mysqli_query($conn, "CREATE UNIQUE INDEX IF NOT EXISTS uq_current_term ON academic_term(school_id, is_current) COMMENT 'partial'");

// ── AUTO-CREATE: notice ──
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS notice (
    notice_id    INT AUTO_INCREMENT PRIMARY KEY,
    school_id    INT NOT NULL,
    title        VARCHAR(200) NOT NULL,
    body         TEXT,
    audience     ENUM('all','teachers','students') NOT NULL DEFAULT 'all',
    posted_by    INT NOT NULL,
    created_at   TIMESTAMP DEFAULT NOW()
)");

// ── ENSURE extra columns ──
foreach ([
    "ALTER TABLE student ADD COLUMN IF NOT EXISTS gender VARCHAR(10) NULL",
    "ALTER TABLE student ADD COLUMN IF NOT EXISTS parent_name VARCHAR(100) NULL",
    "ALTER TABLE student ADD COLUMN IF NOT EXISTS parent_phone VARCHAR(30) NULL",
    "ALTER TABLE student ADD COLUMN IF NOT EXISTS date_joined DATE NULL DEFAULT (CURDATE())",
    "ALTER TABLE school  ADD COLUMN IF NOT EXISTS student_prefix VARCHAR(10) NULL COMMENT 'Admin-defined prefix for student numbers'",
    "ALTER TABLE admin   ADD COLUMN IF NOT EXISTS last_pw_change DATE NULL",
] as $q) mysqli_query($conn, $q);

// ── ACTIVITY LOG TABLE ──
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS activity_log (
    log_id      INT AUTO_INCREMENT PRIMARY KEY,
    school_id   INT NOT NULL,
    actor_type  VARCHAR(20) NOT NULL DEFAULT 'admin',
    actor_name  VARCHAR(100) NOT NULL,
    action      VARCHAR(100) NOT NULL,
    detail      VARCHAR(255) DEFAULT NULL,
    created_at  TIMESTAMP DEFAULT NOW(),
    INDEX idx_school_log (school_id, created_at)
)");

// ── PER-SCHOOL SUBJECTS ──
// subject table gets a school_id column so subjects are scoped per school
mysqli_query($conn, "ALTER TABLE subject ADD COLUMN IF NOT EXISTS school_id INT NULL COMMENT 'NULL = global, set = school-specific'");

// ── LOG HELPER ──
function logActivity($conn, $school_id, $actor_type, $actor_name, $action, $detail='') {
    $an = mysqli_real_escape_string($conn, $actor_name);
    $ac = mysqli_real_escape_string($conn, $action);
    $dt = mysqli_real_escape_string($conn, $detail);
    mysqli_query($conn, "INSERT INTO activity_log (school_id,actor_type,actor_name,action,detail) VALUES ($school_id,'$actor_type','$an','$ac','$dt')");
}

// ── FETCH ADMIN ──
$a_res  = mysqli_query($conn, "SELECT * FROM admin WHERE admin_id=$admin_id AND school_id=$school_id LIMIT 1");
$admin  = mysqli_fetch_assoc($a_res);
if (!$admin) { session_destroy(); header("Location: ../../../login.php?school_id=$school_id"); exit; }

// ── FETCH SCHOOL ──
$s_res  = mysqli_query($conn, "SELECT * FROM school WHERE school_id=$school_id LIMIT 1");
$school = mysqli_fetch_assoc($s_res);
$school_type = strtolower($school['school_type'] ?? 'secondary');
$is_primary  = strpos($school_type, 'primary') !== false;

// ── UGANDA CURRICULUM BY LEVEL ──
$curriculum = [
    'primary_lower' => [ // P1-P3
        ['name'=>'English Language',   'papers'=>1],
        ['name'=>'Mathematics',        'papers'=>1],
        ['name'=>'Religious Education','papers'=>1],
        ['name'=>'Local Language',     'papers'=>1],
        ['name'=>'Creative Arts',      'papers'=>1],
        ['name'=>'Physical Education', 'papers'=>1],
    ],
    'primary_upper' => [ // P4-P7
        ['name'=>'English Language',          'papers'=>1],
        ['name'=>'Mathematics',               'papers'=>1],
        ['name'=>'Science',                   'papers'=>1],
        ['name'=>'Social Studies',            'papers'=>1],
        ['name'=>'Religious Education (CRE)', 'papers'=>1],
        ['name'=>'Agriculture',               'papers'=>1],
        ['name'=>'Creative Arts',             'papers'=>1],
        ['name'=>'Physical Education',        'papers'=>1],
        ['name'=>'Local Language',            'papers'=>1],
    ],
    'o_level' => [ // S1-S4
        ['name'=>'English Language',                    'papers'=>2],
        ['name'=>'Mathematics',                         'papers'=>2],
        ['name'=>'Physics',                             'papers'=>2],
        ['name'=>'Chemistry',                           'papers'=>2],
        ['name'=>'Biology',                             'papers'=>2],
        ['name'=>'History',                             'papers'=>2],
        ['name'=>'Geography',                           'papers'=>2],
        ['name'=>'Christian Religious Education (CRE)', 'papers'=>1],
        ['name'=>'Islamic Religious Education (IRE)',   'papers'=>1],
        ['name'=>'Commerce',                            'papers'=>1],
        ['name'=>'Economics',                           'papers'=>2],
        ['name'=>'Technical Drawing',                   'papers'=>2],
        ['name'=>'Fine Art',                            'papers'=>2],
        ['name'=>'Computer Studies',                    'papers'=>2],
        ['name'=>'Physical Education',                  'papers'=>1],
        ['name'=>'French',                              'papers'=>2],
        ['name'=>'Luganda',                             'papers'=>2],
        ['name'=>'Literature in English',               'papers'=>2],
        ['name'=>'Entrepreneurship',                    'papers'=>1],
        ['name'=>'Agriculture',                         'papers'=>2],
        ['name'=>'Home Economics',                      'papers'=>2],
    ],
    'a_level' => [ // S5-S6
        ['name'=>'General Paper',                        'papers'=>1],
        ['name'=>'Mathematics',                          'papers'=>1],
        ['name'=>'Physics',                              'papers'=>2],
        ['name'=>'Chemistry',                            'papers'=>2],
        ['name'=>'Biology',                              'papers'=>2],
        ['name'=>'History',                              'papers'=>2],
        ['name'=>'Geography',                            'papers'=>2],
        ['name'=>'Economics',                            'papers'=>2],
        ['name'=>'Christian Religious Studies (CRS)',    'papers'=>2],
        ['name'=>'Islamic Religious Studies (IRS)',      'papers'=>2],
        ['name'=>'Literature in English',                'papers'=>2],
        ['name'=>'Fine Art',                             'papers'=>3],
        ['name'=>'Computer Studies',                     'papers'=>1],
        ['name'=>'Entrepreneurship',                     'papers'=>1],
        ['name'=>'Agriculture',                          'papers'=>2],
        ['name'=>'French',                               'papers'=>2],
        ['name'=>'Subsidiary Mathematics',               'papers'=>1],
        ['name'=>'Technical Drawing',                    'papers'=>2],
    ],
];

function getCurriculumGroup($class_name, $is_primary) {
    $cn = strtolower($class_name);
    if ($is_primary) {
        return preg_match('/p[1-3]\b|primary\s*(one|two|three|1|2|3)/i', $cn) ? 'primary_lower' : 'primary_upper';
    }
    return preg_match('/s[5-6]\b|senior\s*(five|six|5|6)|a.level/i', $cn) ? 'a_level' : 'o_level';
}
$subjects_list = $is_primary ? array_column($curriculum['primary_upper'], 'name')
                             : array_column($curriculum['o_level'], 'name');

// ── GRADE FUNCTION (fixes fatal error on line 410) ──
function gradeFromMarks($mark) {
    $mark = floatval($mark);
    if ($mark >= 80) return 'D1';
    if ($mark >= 75) return 'D2';
    if ($mark >= 70) return 'C3';
    if ($mark >= 65) return 'C4';
    if ($mark >= 60) return 'C5';
    if ($mark >= 55) return 'C6';
    if ($mark >= 50) return 'P7';
    if ($mark >= 45) return 'P8';
    return 'F9';
}

// ── SCHOOL FOLDER PATH ──
$base        = rtrim(str_replace('\\','/',dirname(dirname(dirname(__FILE__)))), '/');
$slug        = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/','_', $school['school_name']),'_'));
$folder_name = $school_id . '_' . $slug;
$school_root = $base . '/schools/' . $folder_name;
$uploads_rel = "schools/$folder_name/uploads";

$flash = '';
$flash_type = '';

// ════════════════════════════════════
//  POST HANDLERS
// ════════════════════════════════════
$action = $_POST['action'] ?? '';

// ── AJAX: GET NEXT TEACHER NUMBER ──
if (isset($_GET['action']) && $_GET['action'] === 'get_next_teacher_number') {
    $conn2 = mysqli_connect("localhost","root","","dschools");
    $yr    = date('Y');
    $school_row2 = mysqli_fetch_assoc(mysqli_query($conn2, "SELECT school_name FROM school WHERE school_id=$school_id LIMIT 1"));
    $words  = preg_split('/\s+/', strtoupper($school_row2['school_name'] ?? 'SCH'));
    $prefix = implode('', array_map(fn($w) => substr($w,0,1), array_slice($words,0,3)));
    $cnt = mysqli_fetch_row(mysqli_query($conn2, "SELECT COUNT(*) FROM teacher WHERE school_id=$school_id"));
    $seq = str_pad(($cnt[0] ?? 0) + 1, 3, '0', STR_PAD_LEFT);
    $num = "TCH-$prefix/$yr/$seq";
    mysqli_close($conn2);
    header('Content-Type: application/json');
    echo json_encode(['teacher_number' => $num]);
    exit;
}

// ── AJAX: GET STUDENT SUBJECTS + RESULTS ──
if (isset($_GET['action']) && $_GET['action'] === 'get_student_detail') {
    $conn2 = mysqli_connect("localhost","root","","dschools");
    $stu_id = (int)($_GET['student_id'] ?? 0);
    // subjects
    $sq = mysqli_query($conn2, "SELECT sub.subject_name, sub.level FROM student_subject ss JOIN subject sub ON sub.subject_id=ss.subject_id WHERE ss.student_id=$stu_id AND ss.school_id=$school_id ORDER BY sub.subject_name");
    $subjects = [];
    while($r=mysqli_fetch_assoc($sq)) $subjects[]=$r;
    // results
    $rq = mysqli_query($conn2, "SELECT sub.subject_name, r.marks, r.grade, r.term_id, r.class_id FROM result r JOIN subject sub ON sub.subject_id=r.subject_id WHERE r.student_id=$stu_id AND r.school_id=$school_id ORDER BY r.term_id, sub.subject_name");
    $results = [];
    while($r=mysqli_fetch_assoc($rq)) $results[]=$r;
    mysqli_close($conn2);
    header('Content-Type: application/json');
    echo json_encode(['subjects'=>$subjects,'results'=>$results]);
    exit;
}

// ── AJAX: GET TEACHER CLASSES+SUBJECTS ──
if (isset($_GET['action']) && $_GET['action'] === 'get_teacher_detail') {
    $conn2 = mysqli_connect("localhost","root","","dschools");
    $tch_id = (int)($_GET['teacher_id'] ?? 0);
    $tq = mysqli_query($conn2, "SELECT c.class_name, st.stream_name, sub.subject_name FROM class_subject cs JOIN class c ON c.class_id=cs.class_id LEFT JOIN stream st ON st.stream_id=cs.stream_id JOIN subject sub ON sub.subject_id=cs.subject_id WHERE cs.teacher_id=$tch_id AND cs.school_id=$school_id ORDER BY c.class_name, sub.subject_name");
    $assignments = [];
    while($r=mysqli_fetch_assoc($tq)) $assignments[]=$r;
    mysqli_close($conn2);
    header('Content-Type: application/json');
    echo json_encode(['assignments'=>$assignments]);
    exit;
}

// ── AJAX: GET RESULTS FOR CLASS+TERM ──
if (isset($_GET['action']) && $_GET['action'] === 'get_results') {
    $conn2   = mysqli_connect("localhost","root","","dschools");
    $cl_id   = (int)($_GET['class_id']  ?? 0);
    $term_id = (int)($_GET['term_id']   ?? 0);
    $st_id   = (int)($_GET['stream_id'] ?? 0);
    $where_stream = $st_id ? "AND r.stream_id=$st_id" : "";
    $rq = mysqli_query($conn2,
        "SELECT s.first_name,s.last_name,s.student_number,sub.subject_name,r.marks,r.grade,r.term_id
         FROM result r
         JOIN student s ON s.student_id=r.student_id
         JOIN subject sub ON sub.subject_id=r.subject_id
         WHERE r.school_id=$school_id AND r.class_id=$cl_id AND r.term_id=$term_id $where_stream
         ORDER BY s.last_name,sub.subject_name");
    $rows = [];
    while($r=mysqli_fetch_assoc($rq)) $rows[]=$r;
    mysqli_close($conn2);
    header('Content-Type: application/json');
    echo json_encode(['rows'=>$rows]);
    exit;
}

// ── AJAX: GET STUDENTS FOR MARKS (used by teacher dashboard too) ──
if (isset($_GET['action']) && $_GET['action'] === 'get_students_for_marks') {
    $conn2   = mysqli_connect("localhost","root","","dschools");
    $cl_id   = (int)($_GET['class_id']  ?? 0);
    $st_id   = (int)($_GET['stream_id'] ?? 0);
    $sw      = $st_id > 0 ? "AND stream_id=$st_id" : "";
    $sq      = mysqli_query($conn2, "SELECT student_id,first_name,last_name,student_number FROM student WHERE school_id=$school_id AND class_id=$cl_id $sw ORDER BY last_name");
    $stus = [];
    while($r=mysqli_fetch_assoc($sq)) $stus[]=$r;
    mysqli_close($conn2);
    header('Content-Type: application/json');
    echo json_encode(['students'=>$stus]);
    exit;
}

// ── AJAX: GET NEXT STUDENT NUMBER ──
if (isset($_GET['action']) && $_GET['action'] === 'get_next_student_number') {
    $conn2 = mysqli_connect("localhost","root","","dschools");
    $cl_id  = (int)($_GET['class_id']  ?? 0);
    $st_id  = (int)($_GET['stream_id'] ?? 0);
    $yr     = date('Y');
    $school_row2 = mysqli_fetch_assoc(mysqli_query($conn2, "SELECT school_name,school_type,student_prefix FROM school WHERE school_id=$school_id LIMIT 1"));
    // Use admin-defined prefix if set, else initials
    if (!empty($school_row2['student_prefix'])) {
        $prefix = strtoupper(trim($school_row2['student_prefix']));
    } else {
        $words  = preg_split('/\s+/', strtoupper($school_row2['school_name'] ?? 'SCH'));
        $prefix = implode('', array_map(fn($w) => substr($w,0,1), array_slice($words,0,3)));
    }
    // Get class name and stream name
    $cl_row  = mysqli_fetch_assoc(mysqli_query($conn2, "SELECT class_name FROM class WHERE class_id=$cl_id LIMIT 1"));
    $cl_short= preg_replace('/[^A-Za-z0-9]/','', $cl_row['class_name'] ?? 'CL');
    $st_short= '';
    if ($st_id > 0) {
        $st_row  = mysqli_fetch_assoc(mysqli_query($conn2, "SELECT stream_name FROM stream WHERE stream_id=$st_id LIMIT 1"));
        $st_short= preg_replace('/[^A-Za-z0-9]/','', $st_row['stream_name'] ?? '');
    }
    $stream_part = $st_short ? $st_short.'/' : '';
    // Count students already in class+stream this year
    $where_stream = $st_id > 0 ? "AND stream_id=$st_id" : "";
    $cnt_res = mysqli_fetch_row(mysqli_query($conn2, "SELECT COUNT(*) FROM student WHERE school_id=$school_id AND class_id=$cl_id $where_stream AND YEAR(created_at)=$yr"));
    $seq = str_pad(($cnt_res[0] ?? 0) + 1, 3, '0', STR_PAD_LEFT);
    // Format: PREFIX/STREAM/CLASS/YEAR/SEQ
    $student_number = "$prefix/{$stream_part}{$cl_short}/$yr/$seq";
    mysqli_close($conn2);
    header('Content-Type: application/json');
    echo json_encode(['student_number' => $student_number]);
    exit;
}

// ── AJAX: GET STREAMS FOR CLASS ──
if (isset($_GET['action']) && $_GET['action'] === 'get_streams') {
    $conn2 = mysqli_connect("localhost","root","","dschools");
    $cl_id = (int)($_GET['class_id'] ?? 0);
    $res2  = mysqli_query($conn2, "SELECT stream_id, stream_name FROM stream WHERE class_id=$cl_id ORDER BY stream_name");
    $rows  = [];
    while($r = mysqli_fetch_assoc($res2)) $rows[] = $r;
    mysqli_close($conn2);
    header('Content-Type: application/json');
    echo json_encode($rows);
    exit;
}

// ── AJAX: GET SUBJECTS FOR CLASS (used by Award Marks dropdown) ──
if (isset($_GET['action']) && $_GET['action'] === 'get_subjects_for_class') {
    $conn2 = mysqli_connect("localhost","root","","dschools");
    $cl_id = (int)($_GET['class_id'] ?? 0);
    $st_id = (int)($_GET['stream_id'] ?? 0);
    $sw    = $st_id > 0 ? "AND (cs.stream_id=$st_id OR cs.stream_id IS NULL)" : "";
    $res2  = mysqli_query($conn2, "SELECT DISTINCT cs.subject_id, sub.subject_name, cs.is_compulsory
                                   FROM class_subject cs
                                   JOIN subject sub ON sub.subject_id=cs.subject_id
                                   WHERE cs.class_id=$cl_id AND cs.school_id=$school_id $sw
                                   ORDER BY sub.subject_name");
    $rows = [];
    while($r = mysqli_fetch_assoc($res2)) $rows[] = $r;
    mysqli_close($conn2);
    header('Content-Type: application/json');
    echo json_encode(['subjects' => $rows]);
    exit;
}

// ── CHANGE PASSWORD ──
if ($action === 'change_password') {
    $target_type = $_POST['target_type'] ?? '';
    $target_id   = (int)($_POST['target_id'] ?? 0);
    $new_pass    = $_POST['new_password'] ?? '';
    if ($target_id && strlen($new_pass) >= 6) {
        $hash = password_hash($new_pass, PASSWORD_BCRYPT);
        if ($target_type === 'student')
            mysqli_query($conn, "UPDATE student SET password='$hash' WHERE student_id=$target_id AND school_id=$school_id");
        elseif ($target_type === 'teacher')
            mysqli_query($conn, "UPDATE teacher SET password='$hash' WHERE teacher_id=$target_id AND school_id=$school_id");
        elseif ($target_type === 'admin')
            mysqli_query($conn, "UPDATE admin SET password='$hash' WHERE admin_id=$target_id AND school_id=$school_id");
        $flash = "Password updated."; $flash_type = 'success';
    } else { $flash = "⚠️ Password must be at least 6 characters."; $flash_type = 'warning'; }
    $_SESSION['flash'] = [$flash, $flash_type];
    header("Location: dashboard.php?tab=students"); exit;
}

// ── HELPER: save uploaded or camera photo ──
function savePhoto($file_key, $camera_key, $dir, $prefix) {
    global $school_root, $uploads_rel;
    $full_dir = $school_root . '/uploads/' . $dir . '/';
    // Ensure directory exists with correct permissions
    if (!is_dir($full_dir)) {
        mkdir($full_dir, 0755, true);
    }
    // Try camera data first (base64 from JS)
    $camera = $_POST[$camera_key] ?? '';
    if (!empty($camera) && strpos($camera, 'data:image') === 0) {
        $parts = explode(',', $camera, 2);
        $bytes = base64_decode($parts[1] ?? '');
        if ($bytes !== false && strlen($bytes) > 100) {
            $fname = $prefix . '_' . time() . '_' . rand(100,999) . '.jpg';
            $dest  = $full_dir . $fname;
            if (file_put_contents($dest, $bytes) !== false && file_exists($dest)) {
                return "$uploads_rel/$dir/$fname";
            }
        }
    }
    // Try file upload
    if (!empty($_FILES[$file_key]['name']) && $_FILES[$file_key]['error'] === UPLOAD_ERR_OK) {
        $ext = strtolower(pathinfo($_FILES[$file_key]['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg','jpeg','png','webp','gif'])) {
            $fname = $prefix . '_' . time() . '_' . rand(100,999) . '.' . $ext;
            $dest  = $full_dir . $fname;
            if (move_uploaded_file($_FILES[$file_key]['tmp_name'], $dest) && file_exists($dest)) {
                return "$uploads_rel/$dir/$fname";
            }
        }
    }
    return '';
}

// ── CREATE CLASS ──
if ($action === 'create_class') {
    $cname = strtoupper(trim(mysqli_real_escape_string($conn, $_POST['class_name'] ?? '')));
    $level = mysqli_real_escape_string($conn, $_POST['level'] ?? 'O_LEVEL');
    if ($cname) {
        mysqli_query($conn, "INSERT IGNORE INTO class (school_id,class_name,level) VALUES ($school_id,'$cname','$level')");
        $flash = "Class <strong>$cname</strong> created."; $flash_type = 'success';
    }
    header("Location: dashboard.php?tab=classes"); exit;
}

// ── CREATE STREAM ──
if ($action === 'create_stream') {
    $class_id   = (int)($_POST['class_id'] ?? 0);
    $sname      = strtoupper(trim(mysqli_real_escape_string($conn, $_POST['stream_name'] ?? '')));
    if ($class_id && $sname) {
        mysqli_query($conn, "INSERT IGNORE INTO stream (class_id,stream_name) VALUES ($class_id,'$sname')");
        $flash = "Stream <strong>$sname</strong> created."; $flash_type = 'success';
    }
    header("Location: dashboard.php?tab=classes"); exit;
}

// ── REGISTER STUDENT ──
if ($action === 'register_student') {
    $fname    = strtoupper(trim(mysqli_real_escape_string($conn, $_POST['first_name']     ?? '')));
    $lname    = strtoupper(trim(mysqli_real_escape_string($conn, $_POST['last_name']      ?? '')));
    $stnum    = trim(mysqli_real_escape_string($conn, $_POST['student_number'] ?? ''));
    $dob      = mysqli_real_escape_string($conn, $_POST['date_of_birth'] ?? '');
    $class_id = (int)($_POST['class_id']  ?? 0);
    $stream_id= (int)($_POST['stream_id'] ?? 0);
    $password = $_POST['password'] ?? '';
    // Use student_number as username (same thing — it IS the username for login)
    // subjects[] array from form checkboxes
    $enrolled_subjects = $_POST['enrolled_subjects'] ?? [];

    if ($fname && $lname && $stnum && $class_id && $password) {
        $photo = savePhoto('student_photo','student_camera_data','students','student');
        $hash  = password_hash($password, PASSWORD_BCRYPT);
        $photo_esc = mysqli_real_escape_string($conn, $photo);
        $sid_val   = $stream_id > 0 ? $stream_id : 'NULL';
        $q = "INSERT INTO student (school_id,class_id,stream_id,student_number,first_name,last_name,date_of_birth,photo,password)
              VALUES ($school_id,$class_id,$sid_val,'$stnum','$fname','$lname','$dob','$photo_esc','$hash')";
        if (mysqli_query($conn, $q)) {
            $new_stu_id = mysqli_insert_id($conn);
            // Enrol subjects
            if (!empty($enrolled_subjects)) {
                foreach ($enrolled_subjects as $subj_id) {
                    $subj_id = (int)$subj_id;
                    if ($subj_id > 0) {
                        mysqli_query($conn, "INSERT IGNORE INTO student_subject (school_id,student_id,subject_id) VALUES ($school_id,$new_stu_id,$subj_id)");
                    }
                }
            }
            $admin_nm = $admin['first_name'].' '.$admin['last_name'];
            logActivity($conn,$school_id,'admin',$admin_nm,'Registered student',"$fname $lname ($stnum)");
            $flash = "Student <strong>$fname $lname</strong> registered. Number: <strong>$stnum</strong>";
            $flash_type = 'success';
        }
        else { $flash = "❌ " . mysqli_error($conn); $flash_type = 'error'; }
    } else { $flash = "⚠️ Fill all required fields."; $flash_type = 'warning'; }
    $_SESSION['flash'] = [$flash, $flash_type];
    header("Location: dashboard.php?tab=reg_student"); exit;
}

// ── REGISTER TEACHER ──
if ($action === 'register_teacher') {
    $fname   = strtoupper(trim(mysqli_real_escape_string($conn, $_POST['first_name']    ?? '')));
    $lname   = strtoupper(trim(mysqli_real_escape_string($conn, $_POST['last_name']     ?? '')));
    $tnum    = trim(mysqli_real_escape_string($conn, $_POST['teacher_number'] ?? ''));
    $email   = trim(mysqli_real_escape_string($conn, $_POST['email']         ?? ''));
    $phone   = trim(mysqli_real_escape_string($conn, $_POST['phone']         ?? ''));
    $password= $_POST['password'] ?? '';

    if ($fname && $lname && $tnum && $password) {
        $photo = savePhoto('teacher_photo','teacher_camera_data','teachers','teacher');
        $hash  = password_hash($password, PASSWORD_BCRYPT);
        $photo_esc = mysqli_real_escape_string($conn, $photo);
        $q = "INSERT INTO teacher (school_id,first_name,last_name,teacher_number,email,phone,photo,password)
              VALUES ($school_id,'$fname','$lname','$tnum','$email','$phone','$photo_esc','$hash')";
        if (mysqli_query($conn, $q)) {
            $admin_nm = $admin['first_name'].' '.$admin['last_name'];
            logActivity($conn,$school_id,'admin',$admin_nm,'Registered teacher',"$fname $lname ($tnum)");
            $flash = "Teacher <strong>$fname $lname</strong> registered."; $flash_type = 'success';
        }
        else { $flash = "❌ " . mysqli_error($conn); $flash_type = 'error'; }
    } else { $flash = "⚠️ Fill all required fields."; $flash_type = 'warning'; }
    $_SESSION['flash'] = [$flash, $flash_type];
    header("Location: dashboard.php?tab=reg_teacher"); exit;
}

// ── ASSIGN TEACHER TO CLASS/SUBJECT ──
if ($action === 'assign_teacher') {
    $teacher_id = (int)($_POST['teacher_id'] ?? 0);
    $class_id   = (int)($_POST['class_id']   ?? 0);
    $stream_id  = (int)($_POST['stream_id']  ?? 0);
    $subject_id = (int)($_POST['subject_id'] ?? 0);
    if ($teacher_id && $class_id && $subject_id) {
        $sid_val = $stream_id > 0 ? $stream_id : 'NULL';
        mysqli_query($conn, "INSERT IGNORE INTO class_subject (school_id,class_id,stream_id,subject_id,teacher_id)
                             VALUES ($school_id,$class_id,$sid_val,$subject_id,$teacher_id)");
        $flash = "Teacher assigned successfully."; $flash_type = 'success';
    }
    $_SESSION['flash'] = [$flash, $flash_type];
    header("Location: dashboard.php?tab=teachers"); exit;
}

// ── DELETE STUDENT ──
if ($action === 'delete_student') {
    $del_id = (int)($_POST['student_id'] ?? 0);
    if ($del_id) {
        mysqli_query($conn, "DELETE FROM result  WHERE student_id=$del_id");
        mysqli_query($conn, "DELETE FROM student WHERE student_id=$del_id AND school_id=$school_id");
        $admin_nm = $admin['first_name'].' '.$admin['last_name'];
        logActivity($conn,$school_id,'admin',$admin_nm,'Deleted student',"ID $del_id");
        $flash = "Student removed."; $flash_type = 'success';
    }
    $_SESSION['flash'] = [$flash, $flash_type];
    header("Location: dashboard.php?tab=students"); exit;
}

// ── DELETE TEACHER ──
if ($action === 'delete_teacher') {
    $del_id = (int)($_POST['teacher_id'] ?? 0);
    if ($del_id) {
        mysqli_query($conn, "DELETE FROM class_subject WHERE teacher_id=$del_id AND school_id=$school_id");
        mysqli_query($conn, "DELETE FROM teacher WHERE teacher_id=$del_id AND school_id=$school_id");
        $admin_nm = $admin['first_name'].' '.$admin['last_name'];
        logActivity($conn,$school_id,'admin',$admin_nm,'Deleted teacher',"ID $del_id");
        $flash = "Teacher removed."; $flash_type = 'success';
    }
    $_SESSION['flash'] = [$flash, $flash_type];
    header("Location: dashboard.php?tab=teachers"); exit;
}

// ── SAVE MARKS ──
if ($action === 'save_marks') {
    $class_id   = (int)($_POST['class_id']   ?? 0);
    $stream_id  = (int)($_POST['stream_id']  ?? 0);
    $subject_id = (int)($_POST['subject_id'] ?? 0);
    $term_id    = (int)($_POST['term_id']    ?? 0);
    $session_id = (int)($_POST['session_id'] ?? 0);
    $marks_arr  = $_POST['marks'] ?? [];
    $saved = 0;
    foreach ($marks_arr as $stu_id => $mark) {
        $stu_id = (int)$stu_id;
        if ($mark === '' || $mark === null) continue;
        $mark   = floatval($mark);
        if ($mark < 0 || $mark > 100) continue;
        $grade  = gradeFromMarks($mark);
        $sid_v  = $stream_id > 0 ? $stream_id : 'NULL';
        $sess_v = $session_id > 0 ? $session_id : 'NULL';
        $res_ok = mysqli_query($conn, "INSERT INTO result (school_id,student_id,subject_id,session_id,term_id,class_id,stream_id,marks,max_marks,grade,entered_by,entered_by_type)
                             VALUES ($school_id,$stu_id,$subject_id,$sess_v,$term_id,$class_id,$sid_v,$mark,100,'$grade',$admin_id,'admin')
                             ON DUPLICATE KEY UPDATE marks=$mark, grade='$grade', updated_at=NOW()");
        if ($res_ok) $saved++;
    }
    $flash = "Marks saved for $saved student(s)."; $flash_type = 'success';
    $admin_nm = $admin['first_name'].' '.$admin['last_name'];
    logActivity($conn,$school_id,'admin',$admin_nm,'Awarded marks',"$saved student(s) in class $class_id");
    $_SESSION['flash'] = [$flash, $flash_type];
    header("Location: dashboard.php?tab=marks"); exit;
}

// ── EDIT STUDENT ──
if ($action === 'edit_student') {
    $stu_id = (int)($_POST['student_id'] ?? 0);
    $fname  = strtoupper(trim(mysqli_real_escape_string($conn, $_POST['first_name']    ?? '')));
    $lname  = strtoupper(trim(mysqli_real_escape_string($conn, $_POST['last_name']     ?? '')));
    $dob    = mysqli_real_escape_string($conn, $_POST['date_of_birth'] ?? '');
    $class_id  = (int)($_POST['class_id']  ?? 0);
    $stream_id = (int)($_POST['stream_id'] ?? 0);
    if ($stu_id && $fname && $lname) {
        $sid_v = $stream_id > 0 ? $stream_id : 'NULL';
        $photo_set = '';
        $new_photo = savePhoto('edit_stu_photo', 'edit_stu_camera_data', 'students', 'student');
        if ($new_photo) {
            $np_esc = mysqli_real_escape_string($conn, $new_photo);
            $photo_set = ",photo='$np_esc'";
        }
        mysqli_query($conn, "UPDATE student SET first_name='$fname',last_name='$lname',date_of_birth='$dob',class_id=$class_id,stream_id=$sid_v$photo_set WHERE student_id=$stu_id AND school_id=$school_id");
        $flash = "Student record updated."; $flash_type = 'success';
    }
    $_SESSION['flash'] = [$flash, $flash_type];
    header("Location: dashboard.php?tab=students"); exit;
}

// ── EDIT TEACHER ──
if ($action === 'edit_teacher') {
    $t_id  = (int)($_POST['teacher_id'] ?? 0);
    $fname = strtoupper(trim(mysqli_real_escape_string($conn, $_POST['first_name'] ?? '')));
    $lname = strtoupper(trim(mysqli_real_escape_string($conn, $_POST['last_name']  ?? '')));
    $email = trim(mysqli_real_escape_string($conn, $_POST['email'] ?? ''));
    $phone = trim(mysqli_real_escape_string($conn, $_POST['phone'] ?? ''));
    if ($t_id && $fname && $lname) {
        $photo_set = '';
        $new_photo = savePhoto('edit_tch_photo', 'edit_tch_camera_data', 'teachers', 'teacher');
        if ($new_photo) {
            $np_esc = mysqli_real_escape_string($conn, $new_photo);
            $photo_set = ",photo='$np_esc'";
        }
        mysqli_query($conn, "UPDATE teacher SET first_name='$fname',last_name='$lname',email='$email',phone='$phone'$photo_set WHERE teacher_id=$t_id AND school_id=$school_id");
        $flash = "Teacher record updated."; $flash_type = 'success';
    }
    $_SESSION['flash'] = [$flash, $flash_type];
    header("Location: dashboard.php?tab=teachers"); exit;
}

// ── ADD CUSTOM SUBJECT ──
if ($action === 'add_custom_subject') {
    $subj_name   = trim(mysqli_real_escape_string($conn, $_POST['subject_name']  ?? ''));
    $subj_level  = mysqli_real_escape_string($conn, $_POST['subject_level']  ?? ($is_primary ? 'PRIMARY' : 'O_LEVEL'));
    $for_class   = (int)($_POST['for_class_id']  ?? 0);
    $for_stream  = (int)($_POST['for_stream_id'] ?? 0);
    $is_optional = (int)($_POST['is_optional']   ?? 0);   // 1 = optional, 0 = compulsory
    $redirect_tab = $for_class ? 'classes' : 'subjects';

    if ($subj_name) {
        // Insert subject scoped to this school (or find existing)
        mysqli_query($conn, "INSERT IGNORE INTO subject (subject_name,level,school_id) VALUES ('$subj_name','$subj_level',$school_id)");
        // Resolve subject_id (may already have existed)
        $subj_row = mysqli_fetch_assoc(mysqli_query($conn, "SELECT subject_id FROM subject WHERE subject_name='$subj_name' AND (school_id=$school_id OR school_id IS NULL) LIMIT 1"));
        $new_subj_id = $subj_row['subject_id'] ?? 0;

        if ($new_subj_id && $for_class) {
            // Link to class (and optionally a specific stream)
            $sv = $for_stream > 0 ? $for_stream : 'NULL';
            $compulsory = $is_optional ? 0 : 1;
            mysqli_query($conn, "INSERT IGNORE INTO class_subject (school_id,class_id,stream_id,subject_id,is_compulsory) VALUES ($school_id,$for_class,$sv,$new_subj_id,$compulsory)");
            $flash = "Subject '$subj_name' assigned to class."; $flash_type = 'success';
        } elseif ($new_subj_id) {
            $flash = "Subject '$subj_name' added to subject list."; $flash_type = 'success';
        } else {
            $flash = "Could not save subject."; $flash_type = 'error';
        }
        $admin_nm = $admin['first_name'].' '.$admin['last_name'];
        logActivity($conn,$school_id,'admin',$admin_nm,'Added subject',$subj_name.($for_class?" to class $for_class":''));
    } else { $flash = "Subject name is required."; $flash_type = 'warning'; }
    $_SESSION['flash'] = [$flash, $flash_type];
    header("Location: dashboard.php?tab=$redirect_tab"); exit;
}

// ── ADD ACTIVITY ──
if ($action === 'add_activity') {
    $title = mysqli_real_escape_string($conn, $_POST['title'] ?? '');
    $desc  = mysqli_real_escape_string($conn, $_POST['description'] ?? '');
    $date  = mysqli_real_escape_string($conn, $_POST['activity_date'] ?? '');
    $edate = mysqli_real_escape_string($conn, $_POST['end_date'] ?? '');
    $edate_val = $edate ? "'$edate'" : 'NULL';
    if ($title && $date) {
        mysqli_query($conn, "INSERT INTO activity (school_id,title,description,activity_date,end_date) VALUES ($school_id,'$title','$desc','$date',$edate_val)");
        $flash = "Activity added."; $flash_type = 'success';
    }
    $_SESSION['flash'] = [$flash, $flash_type];
    header("Location: dashboard.php?tab=activities"); exit;
}

// ── DELETE ACTIVITY ──
if ($action === 'delete_activity') {
    $a_id = (int)($_POST['activity_id'] ?? 0);
    if ($a_id) mysqli_query($conn, "DELETE FROM activity WHERE activity_id=$a_id AND school_id=$school_id");
    $_SESSION['flash'] = ["Activity removed.", 'success'];
    header("Location: dashboard.php?tab=activities"); exit;
}

// ── TERM MANAGEMENT ──
if ($action === 'save_term') {
    $tname = mysqli_real_escape_string($conn, $_POST['term_name'] ?? '');
    $tyear = (int)($_POST['academic_year'] ?? date('Y'));
    $tstart= mysqli_real_escape_string($conn, $_POST['start_date'] ?? '');
    $tend  = mysqli_real_escape_string($conn, $_POST['end_date']   ?? '');
    $tid   = (int)($_POST['term_id'] ?? 0);
    if ($tname && $tyear) {
        if ($tid > 0) {
            mysqli_query($conn, "UPDATE academic_term SET term_name='$tname',academic_year=$tyear,start_date='$tstart',end_date='$tend' WHERE term_id=$tid AND school_id=$school_id");
            $flash = "Term updated."; $flash_type = 'success';
        } else {
            mysqli_query($conn, "INSERT IGNORE INTO academic_term (school_id,term_name,academic_year,start_date,end_date) VALUES ($school_id,'$tname',$tyear,'$tstart','$tend')");
            if (mysqli_affected_rows($conn) > 0) {
                $flash = "Term '$tname $tyear' added."; $flash_type = 'success';
            } else {
                $flash = "&#9888; '$tname $tyear' already exists."; $flash_type = 'warning';
            }
        }
    }
    $_SESSION['flash'] = [$flash, $flash_type];
    header("Location: dashboard.php?tab=settings"); exit;
}
if ($action === 'set_current_term') {
    $tid = (int)($_POST['term_id'] ?? 0);
    if ($tid > 0) {
        mysqli_query($conn, "UPDATE academic_term SET is_current=0 WHERE school_id=$school_id");
        mysqli_query($conn, "UPDATE academic_term SET is_current=1 WHERE term_id=$tid AND school_id=$school_id");
        $flash = "Current term updated."; $flash_type = 'success';
    }
    $_SESSION['flash'] = [$flash, $flash_type];
    header("Location: dashboard.php?tab=settings"); exit;
}
if ($action === 'delete_term') {
    $tid = (int)($_POST['term_id'] ?? 0);
    if ($tid) mysqli_query($conn, "DELETE FROM academic_term WHERE term_id=$tid AND school_id=$school_id");
    $_SESSION['flash'] = ["Term removed.", 'success'];
    header("Location: dashboard.php?tab=settings"); exit;
}

// ── NOTICE BOARD ──
if ($action === 'post_notice') {
    $ntitle    = mysqli_real_escape_string($conn, $_POST['notice_title']    ?? '');
    $nbody     = mysqli_real_escape_string($conn, $_POST['notice_body']     ?? '');
    $naudience = in_array($_POST['notice_audience']??'all',['all','teachers','students']) ? $_POST['notice_audience'] : 'all';
    if ($ntitle) {
        mysqli_query($conn, "INSERT INTO notice (school_id,title,body,audience,posted_by) VALUES ($school_id,'$ntitle','$nbody','$naudience',$admin_id)");
        $flash = "Notice posted."; $flash_type = 'success';
    }
    $_SESSION['flash'] = [$flash, $flash_type];
    header("Location: dashboard.php?tab=notices"); exit;
}
if ($action === 'delete_notice') {
    $nid = (int)($_POST['notice_id'] ?? 0);
    if ($nid) mysqli_query($conn, "DELETE FROM notice WHERE notice_id=$nid AND school_id=$school_id");
    $_SESSION['flash'] = ["Notice removed.", 'success'];
    header("Location: dashboard.php?tab=notices"); exit;
}

// ── SCHOOL SETTINGS ──
if ($action === 'save_settings') {
    $sname  = strtoupper(trim(mysqli_real_escape_string($conn, $_POST['school_name'] ?? '')));
    $smotto = mysqli_real_escape_string($conn, $_POST['motto']     ?? '');
    $spobox = mysqli_real_escape_string($conn, $_POST['p_o_box']   ?? '');
    $sloc   = mysqli_real_escape_string($conn, $_POST['location']  ?? '');
    $sprefix = strtoupper(trim(mysqli_real_escape_string($conn, $_POST['student_prefix'] ?? '')));
    if ($sname) {
        mysqli_query($conn, "UPDATE school SET school_name='$sname',motto='$smotto',p_o_box='$spobox',location='$sloc',student_prefix='$sprefix' WHERE school_id=$school_id");
        $admin_nm = $admin['first_name'].' '.$admin['last_name'];
        logActivity($conn,$school_id,'admin',$admin_nm,'Updated school settings','');
    }
    // Badge upload
    if (!empty($_FILES['school_badge']['name']) && $_FILES['school_badge']['error']===UPLOAD_ERR_OK) {
        $bext = strtolower(pathinfo($_FILES['school_badge']['name'], PATHINFO_EXTENSION));
        if (in_array($bext,['jpg','jpeg','png','webp','gif'])) {
            $bdir = $school_root.'/uploads/badges/';
            if (!is_dir($bdir)) mkdir($bdir,0755,true);
            $bname = 'badge_'.time().'.'.$bext;
            if (move_uploaded_file($_FILES['school_badge']['tmp_name'], $bdir.$bname)) {
                $bpath = mysqli_real_escape_string($conn, "schools/$folder_name/uploads/badges/$bname");
                mysqli_query($conn, "UPDATE school SET badge='$bpath' WHERE school_id=$school_id");
            }
        }
    }
    $flash = "Settings saved."; $flash_type = 'success';
    $_SESSION['flash'] = [$flash, $flash_type];
    header("Location: dashboard.php?tab=settings"); exit;
}

// ── CHANGE OWN PASSWORD ──
if ($action === 'change_own_password') {
    $old_pw  = $_POST['old_password']  ?? '';
    $new_pw  = $_POST['new_password']  ?? '';
    $conf_pw = $_POST['conf_password'] ?? '';
    $adm_row = mysqli_fetch_assoc(mysqli_query($conn, "SELECT password FROM admin WHERE admin_id=$admin_id LIMIT 1"));
    if (!password_verify($old_pw, $adm_row['password'] ?? '')) {
        $flash = "Current password is incorrect."; $flash_type = 'error';
    } elseif (strlen($new_pw) < 6) {
        $flash = "New password must be at least 6 characters."; $flash_type = 'warning';
    } elseif ($new_pw !== $conf_pw) {
        $flash = "Passwords do not match."; $flash_type = 'error';
    } else {
        $hash = password_hash($new_pw, PASSWORD_BCRYPT);
        mysqli_query($conn, "UPDATE admin SET password='$hash',last_pw_change=CURDATE() WHERE admin_id=$admin_id");
        $flash = "Password changed successfully."; $flash_type = 'success';
    }
    $_SESSION['flash'] = [$flash, $flash_type];
    header("Location: dashboard.php?tab=settings"); exit;
}

// ── UPDATE STUDENT SUBJECTS ──
if ($action === 'update_student_subjects') {
    $stu_id = (int)($_POST['student_id'] ?? 0);
    $subjs  = $_POST['subj_ids'] ?? [];
    if ($stu_id) {
        mysqli_query($conn, "DELETE FROM student_subject WHERE student_id=$stu_id AND school_id=$school_id");
        foreach ($subjs as $sid_) {
            $sid_ = (int)$sid_;
            if ($sid_ > 0) mysqli_query($conn, "INSERT IGNORE INTO student_subject (school_id,student_id,subject_id) VALUES ($school_id,$stu_id,$sid_)");
        }
        $flash = "Subjects updated."; $flash_type = 'success';
    }
    $_SESSION['flash'] = [$flash, $flash_type];
    header("Location: dashboard.php?tab=students"); exit;
}

// ── EXAM SESSION HANDLERS ──
if ($action === 'create_exam_session') {
    $term_id    = (int)($_POST['term_id'] ?? 0);
    $exam_type  = in_array($_POST['exam_type']??'',['BOT','MOT','EOT','OTHER']) ? $_POST['exam_type'] : 'EOT';
    $cname      = mysqli_real_escape_string($conn, $_POST['custom_name'] ?? '');
    $dname      = mysqli_real_escape_string($conn, $_POST['display_name'] ?? '');
    $sdate      = mysqli_real_escape_string($conn, $_POST['start_date'] ?? '');
    $edate      = mysqli_real_escape_string($conn, $_POST['end_date'] ?? '');
    if ($term_id) {
        mysqli_query($conn, "INSERT INTO exam_session (school_id,term_id,exam_type,custom_name,display_name,start_date,end_date,is_launched,report_visible_teachers) VALUES ($school_id,$term_id,'$exam_type','$cname','$dname','$sdate','$edate',0,1)");
        $admin_nm = $admin['first_name'].' '.$admin['last_name'];
        logActivity($conn,$school_id,'admin',$admin_nm,'Created exam session',"$exam_type ".($dname?:$cname));
        $flash = "Exam session created."; $flash_type='success';
    }
    $_SESSION['flash']=[$flash,$flash_type];
    header("Location: dashboard.php?tab=examinations"); exit;
}
if ($action === 'launch_exam_session') {
    $sess_id = (int)($_POST['session_id']??0);
    if ($sess_id) {
        mysqli_query($conn,"UPDATE exam_session SET is_launched=1 WHERE session_id=$sess_id AND school_id=$school_id");
        $admin_nm=$admin['first_name'].' '.$admin['last_name'];
        logActivity($conn,$school_id,'admin',$admin_nm,'Launched exam session',"ID $sess_id");
        $flash="Exam session launched."; $flash_type='success';
    }
    $_SESSION['flash']=[$flash,$flash_type];
    header("Location: dashboard.php?tab=examinations"); exit;
}
if ($action === 'close_exam_session') {
    $sess_id=(int)($_POST['session_id']??0);
    if ($sess_id) {
        mysqli_query($conn,"UPDATE exam_session SET is_launched=0 WHERE session_id=$sess_id AND school_id=$school_id");
        $admin_nm=$admin['first_name'].' '.$admin['last_name'];
        logActivity($conn,$school_id,'admin',$admin_nm,'Closed exam session',"ID $sess_id");
        $_SESSION['flash']=["Exam session closed. Report cards are now ready — select a class and student below.",'success'];
        header("Location: dashboard.php?tab=report_cards"); exit;
    }
    $_SESSION['flash']=["Session not found.",'warning'];
    header("Location: dashboard.php?tab=examinations"); exit;
}
if ($action === 'extend_exam_session') {
    $sess_id=(int)($_POST['session_id']??0);
    $ext=mysqli_real_escape_string($conn,$_POST['extended_end']??'');
    if ($sess_id && $ext) { mysqli_query($conn,"UPDATE exam_session SET extended_end='$ext',end_date='$ext' WHERE session_id=$sess_id AND school_id=$school_id"); }
    $_SESSION['flash']=["Deadline extended.",'success'];
    header("Location: dashboard.php?tab=examinations"); exit;
}
if ($action === 'toggle_student_visibility') {
    $sess_id=(int)($_POST['session_id']??0);
    $val=(int)($_POST['visible']??0);
    if ($sess_id) { mysqli_query($conn,"UPDATE exam_session SET report_visible_students=$val WHERE session_id=$sess_id AND school_id=$school_id"); }
    $_SESSION['flash']=[$val?"Students can now see results.":"Student results hidden.",'success'];
    header("Location: dashboard.php?tab=examinations"); exit;
}
if ($action === 'delete_exam_session') {
    $sess_id=(int)($_POST['session_id']??0);
    if ($sess_id) { mysqli_query($conn,"DELETE FROM exam_session WHERE session_id=$sess_id AND school_id=$school_id"); }
    $_SESSION['flash']=["Exam session deleted.",'success'];
    header("Location: dashboard.php?tab=examinations"); exit;
}
// Admin update photo
if ($action === 'update_admin_photo') {
    $new_photo = savePhoto('admin_photo','admin_camera_data','admins','admin');
    if ($new_photo) {
        $np_esc = mysqli_real_escape_string($conn,$new_photo);
        mysqli_query($conn,"UPDATE admin SET photo='$np_esc' WHERE admin_id=$admin_id");
        $flash="Profile photo updated."; $flash_type='success';
    } else { $flash="No photo uploaded."; $flash_type='warning'; }
    $_SESSION['flash']=[$flash,$flash_type];
    header("Location: dashboard.php?tab=settings"); exit;
}

// ── PICK UP FLASH ──
if (!empty($_SESSION['flash'])) {
    [$flash, $flash_type] = $_SESSION['flash'];
    unset($_SESSION['flash']);
}

// ════════════════════════════════════
//  FETCH DATA FOR VIEW
// ════════════════════════════════════
$active_tab = $_GET['tab'] ?? 'overview';

// Classes for this school
$classes_res = mysqli_query($conn, "SELECT * FROM class WHERE school_id=$school_id ORDER BY class_name");
$classes = [];
if ($classes_res) while ($r = mysqli_fetch_assoc($classes_res)) $classes[] = $r;

// Streams
$streams_res = mysqli_query($conn, "SELECT st.*, c.class_name FROM stream st JOIN class c ON c.class_id=st.class_id WHERE c.school_id=$school_id ORDER BY c.class_name,st.stream_name");
$streams = [];
if ($streams_res) while ($r = mysqli_fetch_assoc($streams_res)) $streams[] = $r;

// Students
$students_res = mysqli_query($conn, "SELECT s.*, c.class_name, st.stream_name FROM student s LEFT JOIN class c ON c.class_id=s.class_id LEFT JOIN stream st ON st.stream_id=s.stream_id WHERE s.school_id=$school_id ORDER BY c.class_name,s.last_name");
$students = [];
if ($students_res) while ($r = mysqli_fetch_assoc($students_res)) $students[] = $r;

// Teachers
$teachers_res = mysqli_query($conn, "SELECT * FROM teacher WHERE school_id=$school_id ORDER BY last_name");
$teachers = [];
if ($teachers_res) while ($r = mysqli_fetch_assoc($teachers_res)) $teachers[] = $r;

// Subjects: global (school_id IS NULL) OR this school's own
$subj_res = mysqli_query($conn, "SELECT * FROM subject WHERE (school_id IS NULL OR school_id=$school_id) ORDER BY subject_name");
$db_subjects = [];
if ($subj_res) while ($r = mysqli_fetch_assoc($subj_res)) $db_subjects[] = $r;

// Auto-insert default subjects for this school if none exist at all
$school_subj_count = count(array_filter($db_subjects, fn($s)=>$s['school_id']==$school_id||$s['school_id']===null));
if ($school_subj_count === 0) {
    $level = $is_primary ? 'PRIMARY' : 'O_LEVEL';
    foreach ($subjects_list as $subj) {
        $s = mysqli_real_escape_string($conn, $subj);
        // Insert as school-specific so they don't bleed to other schools
        mysqli_query($conn, "INSERT IGNORE INTO subject (subject_name,level,school_id) VALUES ('$s','$level',$school_id)");
    }
    $subj_res2 = mysqli_query($conn, "SELECT * FROM subject WHERE school_id=$school_id ORDER BY subject_name");
    if ($subj_res2) while ($r = mysqli_fetch_assoc($subj_res2)) $db_subjects[] = $r;
}

// Activities
$act_res = mysqli_query($conn, "SELECT * FROM activity WHERE school_id=$school_id ORDER BY is_archived ASC, activity_date DESC");
$activities = [];
if ($act_res) while ($r = mysqli_fetch_assoc($act_res)) $activities[] = $r;

// Student subjects map (student_id -> subjects[])
$stu_subj_res = mysqli_query($conn, "SELECT ss.student_id, sub.subject_name FROM student_subject ss JOIN subject sub ON sub.subject_id=ss.subject_id WHERE ss.school_id=$school_id ORDER BY sub.subject_name");
$stu_subjects_map = [];
if ($stu_subj_res) while ($r=mysqli_fetch_assoc($stu_subj_res)) $stu_subjects_map[$r['student_id']][] = $r['subject_name'];

// Results summary (student_id -> [{subject,marks,grade,term}])
$results_res = mysqli_query($conn, "SELECT r.student_id, sub.subject_name, r.marks, r.grade, r.term_id FROM result r JOIN subject sub ON sub.subject_id=r.subject_id WHERE r.school_id=$school_id ORDER BY r.student_id, r.term_id, sub.subject_name");
$results_map = [];
if ($results_res) while ($r=mysqli_fetch_assoc($results_res)) $results_map[$r['student_id']][] = $r;

// Teacher assignments map
$tch_assign_res = mysqli_query($conn, "SELECT cs.teacher_id, c.class_name, COALESCE(st.stream_name,'') as stream_name, sub.subject_name FROM class_subject cs JOIN class c ON c.class_id=cs.class_id LEFT JOIN stream st ON st.stream_id=cs.stream_id JOIN subject sub ON sub.subject_id=cs.subject_id WHERE cs.school_id=$school_id ORDER BY cs.teacher_id,c.class_name");
$tch_assign_map = [];
if ($tch_assign_res) while ($r=mysqli_fetch_assoc($tch_assign_res)) $tch_assign_map[$r['teacher_id']][] = $r;

// Academic terms
$terms_res = mysqli_query($conn, "SELECT * FROM academic_term WHERE school_id=$school_id ORDER BY academic_year DESC, term_name");
$terms = [];
if ($terms_res) while ($r=mysqli_fetch_assoc($terms_res)) $terms[]=$r;
$current_term = null;
foreach ($terms as $t) { if ($t['is_current']) { $current_term=$t; break; } }
if (!$current_term && !empty($terms)) $current_term = $terms[0];
// If no terms exist yet, auto-create current one
if (empty($terms)) {
    mysqli_query($conn, "INSERT INTO academic_term (school_id,term_name,academic_year,is_current) VALUES ($school_id,'Term 1',".date('Y').",1)");
    $current_term = ['term_id'=>mysqli_insert_id($conn),'term_name'=>'Term 1','academic_year'=>date('Y'),'is_current'=>1,'start_date'=>null,'end_date'=>null];
    $terms = [$current_term];
}

// Notices
$notices_res = mysqli_query($conn, "SELECT n.*, a.first_name, a.last_name FROM notice n LEFT JOIN admin a ON a.admin_id=n.posted_by WHERE n.school_id=$school_id ORDER BY n.created_at DESC");
$notices = [];
if ($notices_res) while ($r=mysqli_fetch_assoc($notices_res)) $notices[]=$r;

// Exam sessions
$sessions_res = mysqli_query($conn, "SELECT es.*, at.term_name, at.academic_year FROM exam_session es LEFT JOIN academic_term at ON at.term_id=es.term_id WHERE es.school_id=$school_id ORDER BY es.created_at DESC");
$exam_sessions = [];
if ($sessions_res) while($r=mysqli_fetch_assoc($sessions_res)) $exam_sessions[]=$r;
$active_sessions = array_filter($exam_sessions, fn($s)=>$s['is_launched']);

// Activity log (last 20 entries)
$alog_res = mysqli_query($conn, "SELECT * FROM activity_log WHERE school_id=$school_id ORDER BY created_at DESC LIMIT 20");
$activity_log = [];
if ($alog_res) while ($r=mysqli_fetch_assoc($alog_res)) $activity_log[]=$r;

// Stats
$total_students = count($students);
$total_teachers = count($teachers);
$total_classes  = count($classes);

mysqli_close($conn);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title><?php echo htmlspecialchars($school['school_name']); ?> – Portal</title>
  <link rel="icon" href="../../assets/images/logo/favicon.png"/>
  <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&family=Playfair+Display:wght@700&display=swap" rel="stylesheet"/>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>
  <style>
    :root {
      --navy:    #1e3a5f;
      --navy2:   #2a5298;
      --blue:    #3b82f6;
      --bluelt:  #eff6ff;
      --accent:  #f59e0b;
      --green:   #10b981;
      --greenlt: #ecfdf5;
      --red:     #ef4444;
      --redlt:   #fef2f2;
      --orange:  #f97316;
      --orglt:   #fff7ed;
      --purple:  #8b5cf6;
      --white:   #ffffff;
      --g1:      #f8fafc;
      --g2:      #e2e8f0;
      --g3:      #94a3b8;
      --text:    #1e293b;
      --rad:     10px;
      --sidebar-w: 240px;
      /* Light palette extras */
      --surface: #ffffff;
      --surface2:#f1f5f9;
    }
    *,*::before,*::after{margin:0;padding:0;box-sizing:border-box;}
    body{font-family:'Manrope',sans-serif;background:#f0f4f8;color:var(--text);min-height:100vh;display:flex;flex-direction:column;}
    a{text-decoration:none;color:inherit;}
    input,textarea,select,button{font-family:'Manrope',sans-serif;}

    /* ── HEADER ── */
    .hdr{
      background:var(--navy);color:#fff;
      height:62px;display:flex;align-items:center;
      justify-content:space-between;padding:0 20px;
      position:sticky;top:0;z-index:200;
      box-shadow:0 2px 16px rgba(0,0,0,.25);
    }
    .hdr-left{display:flex;align-items:center;gap:12px;}
    .burger{display:none;flex-direction:column;gap:5px;background:none;border:none;cursor:pointer;padding:4px;}
    .burger span{width:22px;height:2px;background:#fff;border-radius:2px;transition:all .3s;}
    .school-title{font-size:13px;font-weight:800;color:#fff;letter-spacing:-.01em;max-width:260px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;line-height:1.2;}
    .school-title small{display:block;font-size:10px;font-weight:500;color:var(--accent);letter-spacing:.04em;text-transform:uppercase;}
    .hdr-badge{width:38px;height:38px;flex-shrink:0;object-fit:contain;border:none;border-radius:0;display:block;}
    .school-title em{color:var(--accent);font-style:normal;}
    .hdr-right{display:flex;align-items:center;gap:10px;}
    .admin-chip{display:flex;align-items:center;gap:10px;}
    .admin-avatar{width:36px;height:36px;border-radius:50%;border:2px solid rgba(240,165,0,.5);object-fit:cover;background:var(--navy2);overflow:hidden;flex-shrink:0;}
    .admin-avatar img{width:100%;height:100%;object-fit:cover;border-radius:50%;}
    .admin-avatar i{font-size:15px;color:rgba(255,255,255,.6);display:flex;align-items:center;justify-content:center;width:100%;height:100%;}
    .admin-info{line-height:1.2;}
    .admin-info strong{font-size:13px;font-weight:700;color:#fff;display:block;}
    .admin-info span{font-size:10px;color:var(--accent);font-weight:600;letter-spacing:.05em;}
    .btn-logout{display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:600;color:rgba(255,100,100,.8);background:rgba(220,38,38,.15);border:1px solid rgba(220,38,38,.3);padding:6px 12px;border-radius:8px;transition:all .2s;cursor:pointer;}
    .btn-logout:hover{color:#fff;background:rgba(220,38,38,.35);}

    /* ── LAYOUT ── */
    .page{display:flex;flex:1;}

    /* ── SIDEBAR ── */
    .sidebar{
      width:var(--sidebar-w);min-height:calc(100vh - 62px);
      background:var(--navy);position:sticky;top:62px;
      display:flex;flex-direction:column;
      transition:transform .3s;z-index:150;flex-shrink:0;
      box-shadow:2px 0 12px rgba(0,0,0,.08);
    }
    .sidebar-inner{padding:16px 0;flex:1;overflow-y:auto;}
    .nav-section{padding:0 12px;margin-bottom:6px;}
    .nav-section-title{font-size:10px;font-weight:700;letter-spacing:.1em;text-transform:uppercase;color:rgba(255,255,255,.3);padding:8px 12px 4px;}
    .nav-item{
      display:flex;align-items:center;gap:10px;
      padding:10px 14px;border-radius:8px;
      font-size:13px;font-weight:600;color:rgba(255,255,255,.6);
      cursor:pointer;transition:all .2s;border:none;background:none;
      width:100%;text-align:left;margin-bottom:2px;
    }
    .nav-item i{width:18px;text-align:center;font-size:14px;flex-shrink:0;}
    .nav-item:hover{background:rgba(255,255,255,.08);color:#fff;}
    .nav-item.active{background:rgba(26,86,219,.35);color:#fff;border-left:3px solid var(--blue);}
    .nav-item .nav-badge{margin-left:auto;background:var(--blue);color:#fff;font-size:10px;font-weight:700;padding:2px 7px;border-radius:10px;}

    /* ── MAIN CONTENT ── */
    .main{flex:1;padding:24px;min-width:0;}

    /* ── TOAST FLASH ── */
    .flash-toast-wrap{position:fixed;top:80px;right:18px;z-index:9999;display:flex;flex-direction:column;gap:8px;}
    .flash{padding:12px 18px;border-radius:10px;font-size:13px;font-weight:600;display:flex;align-items:center;gap:10px;box-shadow:0 6px 24px rgba(0,0,0,.15);animation:toastIn .35s cubic-bezier(.16,1,.3,1);max-width:360px;}
    @keyframes toastIn{from{opacity:0;transform:translateX(60px)}to{opacity:1;transform:translateX(0)}}
    .flash.success{background:#dcfce7;color:#15803d;border:1px solid #86efac;}
    .flash.error{background:#fee2e2;color:#991b1b;border:1px solid #fca5a5;}
    .flash.warning{background:#fef9c3;color:#854d0e;border:1px solid #fde047;}

    /* ── CARDS ── */
    .card{background:var(--surface);border:1px solid var(--g2);border-radius:14px;overflow:hidden;margin-bottom:20px;box-shadow:0 1px 3px rgba(0,0,0,.06),0 1px 2px rgba(0,0,0,.04);}
    .card-head{padding:18px 22px 14px;border-bottom:1px solid var(--g2);}
    .card-head h2{font-size:15px;font-weight:700;color:var(--navy);display:flex;align-items:center;gap:8px;}
    .card-head h2 i{color:var(--blue);font-size:14px;}
    .card-head p{font-size:12px;color:var(--g3);margin-top:3px;}
    .card-body{padding:20px 22px;}

    /* ── STATS ROW ── */
    .stats-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-bottom:20px;}
    .stat-card{background:var(--surface);border:1px solid var(--g2);border-radius:12px;padding:18px 20px;display:flex;align-items:center;gap:14px;box-shadow:0 1px 3px rgba(0,0,0,.05);transition:transform .15s,box-shadow .15s;}
    .stat-card:hover{transform:translateY(-2px);box-shadow:0 4px 12px rgba(0,0,0,.1);}
    .stat-icon{width:46px;height:46px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:20px;flex-shrink:0;}
    .stat-icon.blue{background:var(--bluelt);color:var(--blue);}
    .stat-icon.green{background:#dcfce7;color:var(--green);}
    .stat-icon.orange{background:#fff7ed;color:var(--orange);}
    .stat-icon.purple{background:#f3f0ff;color:var(--purple);}
    .stat-num{font-size:26px;font-weight:800;color:var(--navy);line-height:1;}
    .stat-lbl{font-size:12px;color:var(--g3);margin-top:2px;}

    /* ── FORMS ── */
    .form-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;}
    .form-grid-3{display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;}
    .fg{margin-bottom:12px;}
    .fg.full{grid-column:1/-1;}
    .fg label{display:block;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--navy);margin-bottom:5px;}
    .fg label .req{color:var(--red);margin-left:2px;}
    .fg input,.fg select,.fg textarea{width:100%;padding:9px 12px;border:1.5px solid var(--g2);border-radius:var(--rad);font-size:13px;color:var(--text);background:var(--g1);outline:none;transition:border-color .2s,box-shadow .2s;}
    .fg input:focus,.fg select:focus,.fg textarea:focus{border-color:var(--blue);box-shadow:0 0 0 3px rgba(26,86,219,.09);background:#fff;}
    .fg select{cursor:pointer;}
    .fg textarea{resize:vertical;min-height:80px;}
    .pw-hint{font-size:10px;color:var(--g3);margin-top:3px;}

    /* ── BUTTONS ── */
    .btn{display:inline-flex;align-items:center;gap:7px;padding:9px 18px;border:none;border-radius:var(--rad);font-size:13px;font-weight:700;cursor:pointer;transition:all .2s;}
    .btn-primary{background:var(--navy);color:#fff;}
    .btn-primary:hover{background:var(--blue);transform:translateY(-1px);box-shadow:0 4px 16px rgba(26,86,219,.3);}
    .btn-success{background:var(--green);color:#fff;}
    .btn-success:hover{background:#15803d;}
    .btn-danger{background:var(--red);color:#fff;}
    .btn-danger:hover{background:#b91c1c;}
    .btn-sm{padding:6px 12px;font-size:12px;}
    .btn-outline{background:transparent;color:var(--blue);border:1.5px solid var(--blue);}
    .btn-outline:hover{background:var(--bluelt);}

    /* ── TABLE ── */
    .table-wrap{overflow-x:auto;}
    table{width:100%;border-collapse:collapse;font-size:13px;}
    thead th{background:var(--g1);color:var(--navy);font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.05em;padding:10px 12px;text-align:left;border-bottom:1px solid var(--g2);}
    tbody td{padding:10px 12px;border-bottom:1px solid var(--g2);vertical-align:middle;}
    tbody tr:last-child td{border-bottom:none;}
    tbody tr:hover{background:var(--g1);}
    .avatar-sm{width:34px;height:34px;border-radius:50%;object-fit:cover;background:var(--g2);display:inline-flex;align-items:center;justify-content:center;overflow:hidden;flex-shrink:0;}
    .avatar-sm img{width:100%;height:100%;object-fit:cover;}
    .avatar-sm i{font-size:14px;color:var(--g3);}
    .pill{display:inline-block;padding:2px 10px;border-radius:12px;font-size:11px;font-weight:600;}
    .pill-blue{background:var(--bluelt);color:var(--blue);}
    .pill-green{background:#dcfce7;color:var(--green);}
    .pill-orange{background:#fff7ed;color:var(--orange);}

    /* ── SEARCH ── */
    .search-wrap{position:relative;margin-bottom:16px;}
    .search-wrap i{position:absolute;left:11px;top:50%;transform:translateY(-50%);color:var(--g3);font-size:13px;pointer-events:none;}
    .search-wrap input{width:100%;padding:9px 12px 9px 34px;border:1.5px solid var(--g2);border-radius:var(--rad);font-size:13px;background:#fff;outline:none;transition:border-color .2s;}
    .search-wrap input:focus{border-color:var(--blue);}

    /* ── PHOTO UPLOAD WITH CAMERA ── */
    .photo-tabs{display:flex;gap:6px;margin-bottom:8px;}
    .ptab{flex:1;padding:7px 8px;border:1.5px solid var(--g2);border-radius:8px;background:var(--g1);font-size:11px;font-weight:700;color:var(--g3);cursor:pointer;display:flex;align-items:center;justify-content:center;gap:5px;transition:all .2s;}
    .ptab.active{background:var(--navy);color:var(--accent);border-color:var(--navy);}
    .upload-box{border:2px dashed var(--g2);border-radius:var(--rad);padding:16px;text-align:center;cursor:pointer;position:relative;transition:all .2s;}
    .upload-box:hover{border-color:var(--blue);background:var(--bluelt);}
    .upload-box input[type="file"]{position:absolute;inset:0;opacity:0;cursor:pointer;width:100%;height:100%;}
    .upload-box i{font-size:22px;color:var(--g3);display:block;margin-bottom:5px;}
    .upload-box p{font-size:11px;color:var(--g3);}
    .preview-circle{width:64px;height:64px;border-radius:50%;object-fit:cover;margin:8px auto 0;display:none;border:2px solid var(--blue);}
    .cam-wrap{position:relative;width:100%;max-width:320px;margin:0 auto;}
    .cam-wrap video{width:100%;aspect-ratio:1/1;border-radius:0;background:#111;object-fit:cover;display:block;}
    .cam-wrap video:not([srcObject]){background:#1a1a2e;}
    .cam-btns{display:flex;gap:6px;margin-top:8px;}
    .cam-btn{flex:1;padding:8px;border:none;border-radius:8px;font-size:12px;font-weight:700;cursor:pointer;display:flex;align-items:center;justify-content:center;gap:5px;background:var(--navy);color:#fff;transition:background .2s;}
    .cam-btn.snap{background:var(--green);}
    .cam-btn.retake{background:var(--g3);}

    /* ── MARKS TABLE ── */
    .marks-input{width:80px;padding:6px 8px;border:1.5px solid var(--g2);border-radius:6px;font-size:13px;text-align:center;}
    .marks-input:focus{border-color:var(--blue);outline:none;}

    /* ── MODAL ── */
    .modal-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:500;align-items:center;justify-content:center;}
    .modal-overlay.show{display:flex;}
    .modal{background:#fff;border-radius:16px;padding:28px;width:100%;max-width:500px;max-height:90vh;overflow-y:auto;box-shadow:0 20px 60px rgba(0,0,0,.3);}
    .modal h3{font-size:16px;font-weight:700;color:var(--navy);margin-bottom:16px;display:flex;align-items:center;justify-content:space-between;}
    .modal-close{background:none;border:none;font-size:20px;cursor:pointer;color:var(--g3);}
    .modal-close:hover{color:var(--red);}

    /* ── STUDENT CARD POPUP ── */
    .stu-card{background:var(--g1);border-radius:12px;padding:16px;margin-top:10px;display:flex;gap:16px;align-items:flex-start;}
    .stu-card-photo{width:70px;height:70px;border-radius:10px;object-fit:cover;background:var(--g2);flex-shrink:0;border:2px solid var(--blue);}
    .stu-card-info p{font-size:12px;color:var(--g3);margin-bottom:3px;}
    .stu-card-info strong{color:var(--navy);}

    /* ── ACTIVITY LIST ── */
    .activity-item{display:flex;align-items:flex-start;gap:12px;padding:12px 0;border-bottom:1px solid var(--g2);}
    .activity-item:last-child{border-bottom:none;}
    .act-date{min-width:48px;text-align:center;background:var(--navy);color:#fff;border-radius:8px;padding:6px 4px;font-size:11px;font-weight:700;line-height:1.3;}
    .act-date span{font-size:16px;font-weight:800;display:block;}

    /* ── LINK CARDS ── */
    .stat-card[onclick]{cursor:pointer;}
    /* ── PRINT ── */
    @media print{
      .sidebar,.hdr,.btn,.no-print,footer{display:none!important;}
      .main{padding:0!important;}
      body{background:#fff!important;}
      table{font-size:11px;}
      @page{margin:12mm;}
      #reportCard{border:none!important;border-radius:0!important;max-width:100%!important;}
    }

    /* ── RESPONSIVE ── */
    @media(max-width:900px){
      .stats-grid{grid-template-columns:repeat(2,1fr);}
      .form-grid,.form-grid-3{grid-template-columns:1fr;}
    }
    @media(max-width:768px){
      .sidebar{position:fixed;top:62px;left:0;transform:translateX(-100%);height:calc(100vh - 62px);}
      .sidebar.open{transform:translateX(0);}
      .burger{display:flex;}
      .admin-info{display:none;}
      .stats-grid{grid-template-columns:1fr 1fr;}
      .main{padding:14px;}
    }
    @media(max-width:480px){
      .stats-grid{grid-template-columns:1fr 1fr;}
      .hdr{padding:0 12px;}
    }
  </style>
</head>
<body>

<?php
$admin_name  = htmlspecialchars(($admin['first_name'] ?? '') . ' ' . ($admin['last_name'] ?? ''));
$admin_user  = htmlspecialchars($_SESSION['username'] ?? $admin['username'] ?? '');
$admin_photo = !empty($admin['photo']) ? '../../../' . htmlspecialchars($admin['photo']) : '';
$school_nm   = htmlspecialchars($school['school_name']);
?>

<!-- ── HEADER ── -->
<header class="hdr">
  <div class="hdr-left">
    <button class="burger" id="burgerBtn"><span></span><span></span><span></span></button>
    <?php if(!empty($school['badge'])): ?>
      <img src="../../../<?php echo htmlspecialchars($school['badge']); ?>" class="hdr-badge" alt="Badge"/>
    <?php endif; ?>
    <div class="school-title">
      <?php echo $school_nm; ?>
      <small><?php echo $admin_name; ?></small>
    </div>
  </div>
  <div class="hdr-right">
    <div class="admin-chip">
      <div class="admin-avatar">
        <?php if($admin_photo): ?>
          <img src="<?php echo $admin_photo; ?>" alt="<?php echo $admin_name; ?>"
               onerror="this.style.display='none';this.nextElementSibling.style.display='flex'"/>
          <span style="display:none;width:100%;height:100%;align-items:center;justify-content:center;">
            <i class="fas fa-user"></i></span>
        <?php else: ?>
          <i class="fas fa-user"></i>
        <?php endif; ?>
      </div>
      <div class="admin-info">
        <strong><?php echo $admin_name; ?></strong>
        <span><?php echo $admin_user; ?></span>
      </div>
    </div>
    <a href="../../../login.php?school_id=<?php echo $school_id; ?>"
       class="btn-logout"
       onclick="return confirm('Sign out?')">
      <i class="fas fa-sign-out-alt"></i> Out
    </a>
  </div>
</header>

<!-- ── PAGE WRAPPER ── -->
<div class="page">

  <!-- ── SIDEBAR ── -->
  <aside class="sidebar" id="sidebar">
    <div class="sidebar-inner">
      <div class="nav-section-title">Overview</div>
      <button class="nav-item <?php echo $active_tab==='overview'?'active':''; ?>" onclick="goTab('overview')">
        <i class="fas fa-th-large"></i> Dashboard
      </button>

      <div class="nav-section-title">Academic</div>
      <button class="nav-item <?php echo $active_tab==='classes'?'active':''; ?>" onclick="goTab('classes')">
        <i class="fas fa-door-open"></i> Classes &amp; Streams
      </button>
      <button class="nav-item <?php echo $active_tab==='examinations'?'active':''; ?>" onclick="goTab('examinations')">
        <i class="fas fa-clipboard-list"></i> Examinations
        <?php if(count($active_sessions)>0): ?><span class="nav-badge" style="background:var(--green);"><?php echo count($active_sessions); ?></span><?php endif; ?>
      </button>
      <button class="nav-item <?php echo $active_tab==='marks'?'active':''; ?>" onclick="goTab('marks')">
        <i class="fas fa-star"></i> Award Marks
      </button>
      <button class="nav-item <?php echo $active_tab==='results'?'active':''; ?>" onclick="goTab('results')">
        <i class="fas fa-file-alt"></i> Results / Report Cards
      </button>

      <div class="nav-section-title">People</div>
      <button class="nav-item <?php echo $active_tab==='reg_student'?'active':''; ?>" onclick="goTab('reg_student')">
        <i class="fas fa-user-plus"></i> Register Learner
      </button>
      <button class="nav-item <?php echo $active_tab==='students'?'active':''; ?>" onclick="goTab('students')">
        <i class="fas fa-users"></i> Students
        <span class="nav-badge"><?php echo $total_students; ?></span>
      </button>
      <button class="nav-item <?php echo $active_tab==='reg_teacher'?'active':''; ?>" onclick="goTab('reg_teacher')">
        <i class="fas fa-chalkboard-teacher"></i> Register Staff
      </button>
      <button class="nav-item <?php echo $active_tab==='teachers'?'active':''; ?>" onclick="goTab('teachers')">
        <i class="fas fa-id-badge"></i> Teachers
        <span class="nav-badge"><?php echo $total_teachers; ?></span>
      </button>

      <div class="nav-section-title">School</div>
      <button class="nav-item <?php echo $active_tab==='subjects'?'active':''; ?>" onclick="goTab('subjects')">
        <i class="fas fa-book"></i> Subjects
        <span class="nav-badge"><?php echo count($db_subjects); ?></span>
      </button>
      <button class="nav-item <?php echo $active_tab==='notices'?'active':''; ?>" onclick="goTab('notices')">
        <i class="fas fa-bullhorn"></i> Notice Board
        <?php if(!empty($notices)): ?><span class="nav-badge"><?php echo count($notices); ?></span><?php endif; ?>
      </button>
      <button class="nav-item <?php echo $active_tab==='activities'?'active':''; ?>" onclick="goTab('activities')">
        <i class="fas fa-calendar-alt"></i> Activities
      </button>
      <button class="nav-item <?php echo $active_tab==='downloads'?'active':''; ?>" onclick="goTab('downloads')">
        <i class="fas fa-download"></i> Downloads / Print
      </button>
      <button class="nav-item <?php echo $active_tab==='report_cards'?'active':''; ?>" onclick="goTab('report_cards')">
        <i class="fas fa-file-invoice"></i> Report Cards
      </button>
      <button class="nav-item <?php echo $active_tab==='settings'?'active':''; ?>" onclick="goTab('settings')">
        <i class="fas fa-cog"></i> Settings
      </button>
    </div>
  </aside>

  <!-- ── MAIN ── -->
  <main class="main">

    <div class="flash-toast-wrap">
    <?php if($flash): ?>
      <div class="flash <?php echo $flash_type; ?>" id="flashMsg"><?php echo $flash; ?></div>
    <?php endif; ?>
    </div>

    <?php

    // ════════════════ OVERVIEW ════════════════
    if ($active_tab === 'overview'): ?>
    <div class="stats-grid" style="grid-template-columns:repeat(auto-fill,minmax(150px,1fr));">
      <div class="stat-card"><div class="stat-icon blue"><i class="fas fa-user-graduate"></i></div><div><div class="stat-num"><?php echo $total_students; ?></div><div class="stat-lbl">Students</div></div></div>
      <div class="stat-card"><div class="stat-icon green"><i class="fas fa-chalkboard-teacher"></i></div><div><div class="stat-num"><?php echo $total_teachers; ?></div><div class="stat-lbl">Teachers</div></div></div>
      <div class="stat-card"><div class="stat-icon orange"><i class="fas fa-door-open"></i></div><div><div class="stat-num"><?php echo $total_classes; ?></div><div class="stat-lbl">Classes</div></div></div>
      <div class="stat-card" onclick="goTab('notices')" style="cursor:pointer;"><div class="stat-icon purple"><i class="fas fa-bullhorn"></i></div><div><div class="stat-num"><?php echo count($notices); ?></div><div class="stat-lbl">Notices</div></div></div>
      <div class="stat-card" onclick="goTab('examinations')" style="cursor:pointer;"><div class="stat-icon orange"><i class="fas fa-clipboard-list"></i></div><div><div class="stat-num"><?php echo count($active_sessions); ?></div><div class="stat-lbl">Active Exams</div></div></div>
    </div>
    <!-- Current Term Banner -->
    <?php if($current_term): ?>
    <div style="background:linear-gradient(135deg,var(--navy),var(--navy2));color:#fff;border-radius:12px;padding:14px 20px;margin-bottom:16px;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;">
      <div>
        <div style="font-size:11px;color:rgba(255,255,255,.5);text-transform:uppercase;letter-spacing:.06em;">Current Academic Period</div>
        <div style="font-size:18px;font-weight:800;margin-top:2px;"><?php echo htmlspecialchars($current_term['term_name'].' — '.$current_term['academic_year']); ?></div>
        <?php if($current_term['start_date']): ?><div style="font-size:11px;color:rgba(255,255,255,.6);margin-top:2px;"><?php echo date('d M Y',strtotime($current_term['start_date'])); ?> → <?php echo $current_term['end_date']?date('d M Y',strtotime($current_term['end_date'])):'Ongoing'; ?></div><?php endif; ?>
      </div>
      <button class="btn btn-outline" style="color:#fff;border-color:rgba(255,255,255,.3);" onclick="goTab('settings')"><i class="fas fa-cog"></i> Manage Terms</button>
    </div>
    <?php endif; ?>

    <div style="display:grid;grid-template-columns:1.4fr 1fr;gap:16px;">

      <!-- Live Activity Feed -->
      <div class="card">
        <div class="card-head" style="display:flex;align-items:center;justify-content:space-between;">
          <div><h2><i class="fas fa-bolt" style="color:var(--accent);"></i> Live Activity Feed</h2></div>
          <span style="font-size:11px;color:var(--blue);cursor:pointer;" onclick="goTab('activities')">All logs →</span>
        </div>
        <div class="card-body" style="padding:0;">
          <?php if(empty($activity_log)): ?>
            <p style="text-align:center;color:var(--g3);padding:24px;font-size:13px;">No activity yet. Actions will appear here.</p>
          <?php else: ?>
            <?php foreach(array_slice($activity_log,0,8) as $log):
              $icons = ['Registered student'=>['fa-user-plus','#1a56db','#e8f0fe'],'Registered teacher'=>['fa-chalkboard-teacher','#16a34a','#dcfce7'],'Added subject'=>['fa-book-medical','#7c3aed','#f3f0ff'],'Updated school settings'=>['fa-cog','#ea580c','#fff7ed'],'Awarded marks'=>['fa-star','#f0a500','#fefce8'],'Deleted student'=>['fa-trash','#dc2626','#fee2e2'],'Posted notice'=>['fa-bullhorn','#16a34a','#dcfce7']];
              $icon_data = $icons[$log['action']] ?? ['fa-circle','#8a9ab8','#f4f6fb'];
              $ago_secs  = time() - strtotime($log['created_at']);
              $ago = $ago_secs < 60 ? 'Just now' : ($ago_secs < 3600 ? round($ago_secs/60).'m ago' : ($ago_secs < 86400 ? round($ago_secs/3600).'h ago' : date('d M', strtotime($log['created_at']))));
            ?>
            <div style="display:flex;align-items:flex-start;gap:12px;padding:11px 18px;border-bottom:1px solid var(--g2);">
              <div style="width:36px;height:36px;border-radius:10px;background:<?php echo $icon_data[2]; ?>;display:flex;align-items:center;justify-content:center;flex-shrink:0;">
                <i class="fas <?php echo $icon_data[0]; ?>" style="font-size:14px;color:<?php echo $icon_data[1]; ?>;"></i>
              </div>
              <div style="flex:1;min-width:0;">
                <div style="font-size:13px;color:var(--text);">
                  <strong><?php echo htmlspecialchars($log['actor_name']); ?></strong>
                  <?php echo strtolower(htmlspecialchars($log['action'])); ?>
                  <?php if($log['detail']): ?><strong> <?php echo htmlspecialchars($log['detail']); ?></strong><?php endif; ?>
                </div>
                <div style="font-size:11px;color:var(--g3);margin-top:2px;"><i class="far fa-clock"></i> <?php echo $ago; ?></div>
              </div>
            </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>

      <div style="display:flex;flex-direction:column;gap:14px;">
        <!-- Recent Students -->
        <div class="card">
          <div class="card-head"><h2><i class="fas fa-users"></i> Recent Students</h2></div>
          <div class="card-body" style="padding:0;">
            <table>
              <thead><tr><th>Name</th><th>Class</th></tr></thead>
              <tbody>
                <?php foreach(array_slice($students,0,5) as $s): ?>
                <tr>
                  <td style="font-size:12px;font-weight:600;"><?php echo htmlspecialchars($s['first_name'].' '.$s['last_name']); ?></td>
                  <td><span class="pill pill-blue" style="font-size:10px;"><?php echo htmlspecialchars($s['class_name']??'—'); ?></span></td>
                </tr>
                <?php endforeach; ?>
                <?php if(empty($students)): ?><tr><td colspan="2" style="text-align:center;color:var(--g3);padding:14px;font-size:12px;">No students yet</td></tr><?php endif; ?>
              </tbody>
            </table>
          </div>
        </div>
        <!-- Upcoming Activities -->
        <div class="card">
          <div class="card-head"><h2><i class="fas fa-calendar-alt"></i> Activities</h2></div>
          <div class="card-body" style="padding:8px 16px;">
            <?php foreach(array_slice($activities,0,3) as $act): ?>
              <div class="activity-item">
                <div class="act-date"><span><?php echo date('d',strtotime($act['activity_date'])); ?></span><?php echo date('M',strtotime($act['activity_date'])); ?></div>
                <div><strong style="font-size:12px;"><?php echo htmlspecialchars($act['title']); ?></strong></div>
              </div>
            <?php endforeach; ?>
            <?php if(empty($activities)): ?><p style="color:var(--g3);font-size:12px;text-align:center;padding:10px 0;">None scheduled</p><?php endif; ?>
          </div>
        </div>
      </div>
    </div>

    <?php // ════════════════ CLASSES & STREAMS ════════════════
    elseif ($active_tab === 'classes'): ?>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
      <!-- Create Class -->
      <div class="card">
        <div class="card-head"><h2><i class="fas fa-plus-circle"></i> Create Class</h2><p>Add a new class to <?php echo $school_nm; ?></p></div>
        <div class="card-body">
          <form method="POST" autocomplete="off">
            <input type="hidden" name="action" value="create_class"/>
            <div class="fg"><label>Class Name <span class="req">*</span></label>
              <?php if($is_primary): ?>
              <select name="class_name" required>
                <option value="">— Select Class —</option>
                <option value="P.1">P.1 (Primary One)</option>
                <option value="P.2">P.2 (Primary Two)</option>
                <option value="P.3">P.3 (Primary Three)</option>
                <option value="P.4">P.4 (Primary Four)</option>
                <option value="P.5">P.5 (Primary Five)</option>
                <option value="P.6">P.6 (Primary Six)</option>
                <option value="P.7">P.7 (Primary Seven)</option>
              </select>
              <?php else: ?>
              <input type="text" name="class_name" placeholder="e.g. Senior One, S.1" required/>
              <?php endif; ?>
            </div>
            <div class="fg"><label>Level</label>
              <select name="level">
                <?php if($is_primary): ?>
                  <option value="PRIMARY">Primary</option>
                <?php else: ?>
                  <option value="O_LEVEL">O-Level</option>
                  <option value="A_LEVEL">A-Level</option>
                <?php endif; ?>
              </select>
            </div>
            <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;"><i class="fas fa-plus"></i> Create Class</button>
          </form>
        </div>
      </div>

      <!-- Create Stream -->
      <div class="card">
        <div class="card-head"><h2><i class="fas fa-stream"></i> Create Stream</h2><p>Add a stream under an existing class</p></div>
        <div class="card-body">
          <form method="POST" autocomplete="off">
            <input type="hidden" name="action" value="create_stream"/>
            <div class="fg"><label>Select Class <span class="req">*</span></label>
              <select name="class_id" required>
                <option value="">— Select Class —</option>
                <?php foreach($classes as $cl): ?>
                  <option value="<?php echo $cl['class_id']; ?>"><?php echo htmlspecialchars($cl['class_name']); ?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="fg"><label>Stream Name <span class="req">*</span></label>
              <input type="text" name="stream_name" placeholder="e.g. A, B, West, East" required/>
            </div>
            <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;"><i class="fas fa-plus"></i> Create Stream</button>
          </form>
        </div>
      </div>
    </div>

    <!-- Classes List -->
    <div class="card">
      <div class="card-head"><h2><i class="fas fa-list"></i> All Classes &amp; Streams</h2></div>
      <div class="card-body" style="padding:0;">
        <table>
          <thead><tr><th>Class</th><th>Level</th><th>Streams</th><th>Students</th><th>Actions</th></tr></thead>
          <tbody>
            <?php foreach($classes as $cl):
              $cl_streams  = array_filter($streams, fn($s)=>$s['class_id']==$cl['class_id']);
              $cl_students = count(array_filter($students, fn($s)=>$s['class_id']==$cl['class_id']));
              // Get subjects assigned to this class
              $cl_subjs_res = mysqli_connect("localhost","root","","dschools");
              $cl_subjs_q   = mysqli_query($cl_subjs_res, "SELECT DISTINCT sub.subject_id, sub.subject_name FROM class_subject cs JOIN subject sub ON sub.subject_id=cs.subject_id WHERE cs.class_id={$cl['class_id']} AND cs.school_id=$school_id ORDER BY sub.subject_name");
              $cl_subjs = [];
              while($csrow=mysqli_fetch_assoc($cl_subjs_q)) $cl_subjs[]=$csrow;
              mysqli_close($cl_subjs_res);
            ?>
            <tr>
              <td><strong><?php echo htmlspecialchars($cl['class_name']); ?></strong></td>
              <td><span class="pill pill-blue"><?php echo $cl['level']; ?></span></td>
              <td><?php foreach($cl_streams as $st): ?><span class="pill pill-green" style="margin-right:4px;"><?php echo htmlspecialchars($st['stream_name']); ?></span><?php endforeach; if(empty($cl_streams)) echo '<span style="color:var(--g3);font-size:12px;">No streams</span>'; ?></td>
              <td><?php echo $cl_students; ?></td>
              <td>
                <button class="btn btn-outline btn-sm" onclick="toggleClassSubjects(<?php echo $cl['class_id']; ?>)">
                  <i class="fas fa-book-open"></i> Subjects (<?php echo count($cl_subjs); ?>)
                </button>
              </td>
            </tr>
            <!-- Subjects panel for this class (hidden by default) -->
            <tr id="subj_panel_<?php echo $cl['class_id']; ?>" style="display:none;">
              <td colspan="5" style="background:var(--g1);padding:12px 16px;">
                <div style="font-size:11px;font-weight:700;color:var(--navy);text-transform:uppercase;margin-bottom:8px;">
                  Subjects for <?php echo htmlspecialchars($cl['class_name']); ?>
                </div>
                <div style="display:flex;flex-wrap:wrap;gap:6px;margin-bottom:10px;">
                  <?php if(empty($cl_subjs)): ?>
                    <span style="color:var(--g3);font-size:12px;">No subjects assigned yet. Use Assign Teacher to link subjects.</span>
                  <?php else: ?>
                    <?php foreach($cl_subjs as $csj): ?>
                      <span class="pill pill-blue"><?php echo htmlspecialchars($csj['subject_name']); ?></span>
                    <?php endforeach; ?>
                  <?php endif; ?>
                </div>
                <!-- Assign subject to this class/stream -->
                <div style="border-top:1px solid var(--g2);padding-top:10px;margin-top:4px;">
                  <div style="font-size:10px;font-weight:700;color:var(--navy);text-transform:uppercase;margin-bottom:8px;">Assign Subject to <?php echo htmlspecialchars($cl['class_name']); ?></div>
                  <form method="POST" autocomplete="off" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(140px,1fr));gap:8px;align-items:flex-end;">
                    <input type="hidden" name="action" value="add_custom_subject"/>
                    <input type="hidden" name="for_class_id" value="<?php echo $cl['class_id']; ?>"/>
                    <div class="fg" style="margin:0;"><label style="font-size:10px;">Subject Name <span class="req">*</span></label>
                      <input type="text" name="subject_name" placeholder="e.g. Mathematics" required/>
                    </div>
                    <div class="fg" style="margin:0;"><label style="font-size:10px;">Stream (optional)</label>
                      <select name="for_stream_id">
                        <option value="0">— Whole Class —</option>
                        <?php foreach($streams as $st): if($st['class_id']==$cl['class_id']): ?>
                          <option value="<?php echo $st['stream_id']; ?>"><?php echo htmlspecialchars($st['stream_name']); ?></option>
                        <?php endif; endforeach; ?>
                      </select>
                    </div>
                    <div class="fg" style="margin:0;"><label style="font-size:10px;">Level</label>
                      <select name="subject_level">
                        <?php if($is_primary): ?><option value="PRIMARY">Primary</option>
                        <?php else: ?><option value="O_LEVEL">O-Level</option><option value="A_LEVEL">A-Level</option>
                        <?php endif; ?>
                      </select>
                    </div>
                    <div class="fg" style="margin:0;"><label style="font-size:10px;">Type</label>
                      <select name="is_optional">
                        <option value="0">Compulsory</option>
                        <option value="1">Optional</option>
                      </select>
                    </div>
                    <button type="submit" class="btn btn-success btn-sm" style="height:36px;"><i class="fas fa-plus"></i> Assign</button>
                  </form>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
            <?php if(empty($classes)): ?><tr><td colspan="5" style="text-align:center;color:var(--g3);padding:20px;">No classes created yet</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Assign Teacher -->
    <div class="card">
      <div class="card-head"><h2><i class="fas fa-link"></i> Assign Teacher to Class/Subject</h2><p>A teacher can be assigned to multiple classes and subjects</p></div>
      <div class="card-body">
        <form method="POST" autocomplete="off">
          <input type="hidden" name="action" value="assign_teacher"/>
          <div class="form-grid">
            <div class="fg"><label>Teacher <span class="req">*</span></label>
              <select name="teacher_id" required>
                <option value="">— Select Teacher —</option>
                <?php foreach($teachers as $t): ?><option value="<?php echo $t['teacher_id']; ?>"><?php echo htmlspecialchars($t['first_name'].' '.$t['last_name']); ?> (<?php echo $t['teacher_number']; ?>)</option><?php endforeach; ?>
              </select>
            </div>
            <div class="fg"><label>Class <span class="req">*</span></label>
              <select name="class_id" required>
                <option value="">— Select Class —</option>
                <?php foreach($classes as $cl): ?><option value="<?php echo $cl['class_id']; ?>"><?php echo htmlspecialchars($cl['class_name']); ?></option><?php endforeach; ?>
              </select>
            </div>
            <div class="fg"><label>Stream (optional)</label>
              <select name="stream_id">
                <option value="">— All Streams —</option>
                <?php foreach($streams as $st): ?><option value="<?php echo $st['stream_id']; ?>"><?php echo htmlspecialchars($st['class_name'].' - '.$st['stream_name']); ?></option><?php endforeach; ?>
              </select>
            </div>
            <div class="fg"><label>Subject <span class="req">*</span></label>
              <select name="subject_id" required>
                <option value="">— Select Subject —</option>
                <?php foreach($db_subjects as $subj): ?><option value="<?php echo $subj['subject_id']; ?>"><?php echo htmlspecialchars($subj['subject_name']); ?></option><?php endforeach; ?>
              </select>
            </div>
          </div>
          <button type="submit" class="btn btn-success"><i class="fas fa-link"></i> Assign Teacher</button>
        </form>
      </div>
    </div>

    <!-- Add Custom Subject -->
    <div class="card">
      <div class="card-head"><h2><i class="fas fa-book-medical"></i> Add Custom Subject</h2><p>Add a subject not in the default list</p></div>
      <div class="card-body">
        <form method="POST" autocomplete="off" style="display:flex;gap:10px;align-items:flex-end;flex-wrap:wrap;">
          <input type="hidden" name="action" value="add_custom_subject"/>
          <div class="fg" style="flex:1;min-width:200px;margin:0;"><label>Subject Name <span class="req">*</span></label>
            <input type="text" name="subject_name" placeholder="e.g. Kiswahili, Technical Drawing…" required/>
          </div>
          <div class="fg" style="margin:0;"><label>Level</label>
            <select name="subject_level">
              <?php if($is_primary): ?>
                <option value="PRIMARY">Primary</option>
              <?php else: ?>
                <option value="O_LEVEL">O-Level</option>
                <option value="A_LEVEL">A-Level</option>
              <?php endif; ?>
            </select>
          </div>
          <button type="submit" class="btn btn-primary" style="height:38px;"><i class="fas fa-plus"></i> Add Subject</button>
        </form>
      </div>
    </div>

    <?php // ════════════════ REGISTER STUDENT ════════════════
    elseif ($active_tab === 'reg_student'): ?>

    <div class="card">
      <div class="card-head"><h2><i class="fas fa-user-plus"></i> Register New Learner</h2><p>Student number becomes their login username</p></div>
      <div class="card-body">
        <form method="POST" enctype="multipart/form-data" autocomplete="off">
          <input type="hidden" name="action" value="register_student"/>
          <input type="hidden" name="student_camera_data" id="stu_cam_data"/>
          <div class="form-grid">
            <div class="fg"><label>First Name <span class="req">*</span></label><input type="text" name="first_name" placeholder="First name" required autocomplete="off"/></div>
            <div class="fg"><label>Last Name <span class="req">*</span></label><input type="text" name="last_name" placeholder="Last name" required autocomplete="off"/></div>
            <div class="fg"><label>Student Number <span class="req">*</span></label>
              <input type="text" name="student_number" id="auto_student_number" placeholder="Auto-fills when class selected…" required autocomplete="off" id="auto_student_number" style="background:var(--g1);"/>
              <div class="pw-hint" id="stnum_hint" style="color:var(--blue);">Format: <?php echo htmlspecialchars(!empty($school['student_prefix']) ? $school['student_prefix'] : 'PREFIX'); ?>/STREAM/CLASS/YEAR/001</div>
            </div>
            <div class="fg"><label>Date of Birth</label><input type="date" name="date_of_birth"/></div>
            <div class="fg"><label>Class <span class="req">*</span></label>
              <select name="class_id" id="stu_class" onchange="stuClassChanged()" required>
                <option value="">— Select Class —</option>
                <?php foreach($classes as $cl): ?><option value="<?php echo $cl['class_id']; ?>"><?php echo htmlspecialchars($cl['class_name']); ?></option><?php endforeach; ?>
              </select>
            </div>
            <div class="fg"><label>Stream</label>
              <select name="stream_id" id="stu_stream" onchange="autoStudentNumber()"><option value="">— Select Class First —</option></select>
            </div>
            <div class="fg"><label>Password <span class="req">*</span></label>
              <input type="password" name="password" placeholder="Set login password" required autocomplete="new-password" oninput="checkPwHint(this,'stu_pw_hint')"/>
              <div class="pw-hint" id="stu_pw_hint">Min 6 characters</div>
            </div>
            <!-- Subjects for this student's class -->
            <div class="fg full" id="stu_subjects_wrap" style="display:none;">
              <label>Enrol Subjects <span class="req">*</span> <small style="font-size:10px;color:var(--g3);font-weight:400;text-transform:none;">(these will appear on report cards)</small></label>
              <div id="stu_subjects_list" style="display:grid;grid-template-columns:1fr 1fr;gap:6px;padding:10px;background:var(--g1);border-radius:8px;border:1.5px solid var(--g2);max-height:220px;overflow-y:auto;"></div>
              <div style="margin-top:6px;display:flex;gap:8px;">
                <button type="button" class="btn btn-outline btn-sm" onclick="selectAllSubjects(true)"><i class="fas fa-check-square"></i> Select All</button>
                <button type="button" class="btn btn-outline btn-sm" onclick="selectAllSubjects(false)"><i class="far fa-square"></i> Clear All</button>
              </div>
            </div>

            <!-- Photo -->
            <div class="fg full">
              <label>Student Photo (optional)</label>
              <div class="photo-tabs" id="stu_photo_tabs">
                <button type="button" class="ptab active" onclick="setPhotoMode('stu','upload',event)"><i class="fas fa-upload"></i> Upload</button>
                <button type="button" class="ptab" id="stu_cam_tab" onclick="setPhotoMode('stu','camera',event)"><i class="fas fa-camera"></i> Camera</button>
              </div>

              <!-- Upload panel -->
              <div id="stu_upload_area" class="upload-box">
                <input type="file" name="student_photo" id="stu_file_input" accept="image/*" onchange="previewPhoto(event,'stu_preview')"/>
                <i class="fas fa-user-circle"></i>
                <p><strong>Tap to upload</strong> or choose a photo</p>
                <img class="preview-circle" id="stu_preview" src="" alt=""/>
              </div>

              <!-- Camera panel — JS stream (HTTPS) or native capture (HTTP) -->
              <div id="stu_camera_area" style="display:none;">
                <!-- Native capture fallback (shown on HTTP mobile automatically) -->
                <div id="stu_native_capture" style="display:none;">
                  <div class="upload-box" style="border-color:var(--green);">
                    <input type="file" name="student_photo" accept="image/*" capture="user" onchange="previewPhoto(event,'stu_preview');showNativePreview('stu')"/>
                    <i class="fas fa-camera" style="color:var(--green);"></i>
                    <p style="color:var(--green);"><strong>Tap to open camera</strong><br><small style="color:var(--g3);">Uses your phone's native camera</small></p>
                    <img class="preview-circle" id="stu_native_preview" src="" alt=""/>
                  </div>
                </div>
                <!-- JS stream (HTTPS only) -->
                <div id="stu_stream_area">
                  <div class="cam-wrap"><video id="stu_video" autoplay playsinline muted></video></div>
                  <img class="preview-circle" id="stu_cam_preview" src="" alt="" style="display:none;margin:8px auto;"/>
                  <div class="cam-btns">
                    <button type="button" class="cam-btn snap" id="stu_snap_btn" onclick="snapCam('stu','stu_cam_data')" style="display:none;"><i class="fas fa-camera"></i> Take Photo</button>
                    <button type="button" class="cam-btn retake" id="stu_retake_btn" onclick="retakeCam('stu')" style="display:none;"><i class="fas fa-redo"></i> Retake</button>
                  </div>
                </div>
              </div>
            </div>
          </div>
          <button type="submit" class="btn btn-primary" style="margin-top:6px;"><i class="fas fa-user-plus"></i> Register Student</button>
        </form>
      </div>
    </div>

    <?php // ════════════════ REGISTER TEACHER ════════════════
    elseif ($active_tab === 'reg_teacher'): ?>

    <div class="card">
      <div class="card-head"><h2><i class="fas fa-chalkboard-teacher"></i> Register New Staff / Teacher</h2><p>Staff number becomes their login username</p></div>
      <div class="card-body">
        <form method="POST" enctype="multipart/form-data" autocomplete="off">
          <input type="hidden" name="action" value="register_teacher"/>
          <input type="hidden" name="teacher_camera_data" id="tch_cam_data"/>
          <div class="form-grid">
            <div class="fg"><label>First Name <span class="req">*</span></label><input type="text" name="first_name" placeholder="First name" required autocomplete="off"/></div>
            <div class="fg"><label>Last Name <span class="req">*</span></label><input type="text" name="last_name" placeholder="Last name" required autocomplete="off"/></div>
            <div class="fg"><label>Staff / Teacher Number <span class="req">*</span></label><input type="text" name="teacher_number" id="auto_teacher_number" placeholder="Auto-generates on load…" required autocomplete="off" style="background:var(--g1);"/><div class="pw-hint" id="tnum_hint" style="color:var(--blue);">Auto-generated</div></div>
            <div class="fg"><label>Email</label><input type="email" name="email" placeholder="teacher@email.com" autocomplete="off"/></div>
            <div class="fg"><label>Phone</label><input type="text" name="phone" placeholder="+256 700 000000" autocomplete="off"/></div>
            <div class="fg"><label>Password <span class="req">*</span></label>
              <input type="password" name="password" placeholder="Set login password" required autocomplete="new-password" oninput="checkPwHint(this,'tch_pw_hint')"/>
              <div class="pw-hint" id="tch_pw_hint">Min 6 characters</div>
            </div>
            <div class="fg full">
              <label>Teacher Photo (optional)</label>
              <div class="photo-tabs">
                <button type="button" class="ptab active" onclick="setPhotoMode('tch','upload',event)"><i class="fas fa-upload"></i> Upload</button>
                <button type="button" class="ptab" id="tch_cam_tab" onclick="setPhotoMode('tch','camera',event)"><i class="fas fa-camera"></i> Camera</button>
              </div>
              <div id="tch_upload_area" class="upload-box">
                <input type="file" name="teacher_photo" id="tch_file_input" accept="image/*" onchange="previewPhoto(event,'tch_preview')"/>
                <i class="fas fa-user-tie"></i><p><strong>Tap to upload</strong> or choose a photo</p>
                <img class="preview-circle" id="tch_preview" src="" alt=""/>
              </div>
              <div id="tch_camera_area" style="display:none;">
                <!-- Native capture (HTTP fallback) -->
                <div id="tch_native_capture" style="display:none;">
                  <div class="upload-box" style="border-color:var(--green);">
                    <input type="file" name="teacher_photo" accept="image/*" capture="user" onchange="previewPhoto(event,'tch_preview');showNativePreview('tch')"/>
                    <i class="fas fa-camera" style="color:var(--green);"></i>
                    <p style="color:var(--green);"><strong>Tap to open camera</strong><br><small style="color:var(--g3);">Uses your phone's native camera</small></p>
                    <img class="preview-circle" id="tch_native_preview" src="" alt=""/>
                  </div>
                </div>
                <!-- JS stream (HTTPS) -->
                <div id="tch_stream_area">
                  <div class="cam-wrap"><video id="tch_video" autoplay playsinline muted></video></div>
                  <img class="preview-circle" id="tch_cam_preview" src="" alt="" style="display:none;margin:8px auto;"/>
                  <div class="cam-btns">
                    <button type="button" class="cam-btn snap" id="tch_snap_btn" onclick="snapCam('tch','tch_cam_data')" style="display:none;"><i class="fas fa-camera"></i> Take Photo</button>
                    <button type="button" class="cam-btn retake" id="tch_retake_btn" onclick="retakeCam('tch')" style="display:none;"><i class="fas fa-redo"></i> Retake</button>
                  </div>
                </div>
              </div>
            </div>
          </div>
          <button type="submit" class="btn btn-primary" style="margin-top:6px;"><i class="fas fa-user-plus"></i> Register Teacher</button>
        </form>
      </div>
    </div>

    <?php // ════════════════ STUDENTS LIST ════════════════
    elseif ($active_tab === 'students'): ?>

    <div class="card">
      <div class="card-head"><h2><i class="fas fa-users"></i> All Students (<?php echo $total_students; ?>)</h2><p>Filter by class and stream to view students</p></div>
      <div class="card-body">
        <div class="form-grid" style="margin-bottom:14px;">
          <div class="fg"><label>Filter by Class</label>
            <select id="filter_class" onchange="filterStudentsByClass()">
              <option value="">— All Classes —</option>
              <?php foreach($classes as $cl): ?><option value="<?php echo $cl['class_id']; ?>"><?php echo htmlspecialchars($cl['class_name']); ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="fg"><label>Filter by Stream</label>
            <select id="filter_stream" onchange="filterStudentsTable()">
              <option value="">— All Streams —</option>
            </select>
          </div>
        </div>
        <div class="search-wrap" style="max-width:280px;">
          <i class="fas fa-search"></i>
          <input type="text" id="stuSearch" placeholder="Search students…" oninput="filterStudentsTable()"/>
        </div>
        <div class="table-wrap">
          <table id="stuTable">
            <thead><tr><th>#</th><th>Name</th><th>Reg No.</th><th>Class</th><th>Stream</th><th>DOB</th><th class="no-print">Actions</th></tr></thead>
            <tbody>
              <?php $loop_stu_i=-1; foreach($students as $s): $loop_stu_i++;
                $s_photo = !empty($s['photo']) ? '../../../'.$s['photo'] : '';
                $s_search = strtolower($s['first_name'].' '.$s['last_name'].' '.$s['student_number'].' '.($s['class_name']??'').' '.($s['stream_name']??''));
              ?>
              <tr data-search="<?php echo htmlspecialchars($s_search); ?>">
                <td style="color:var(--g3);font-weight:700;font-size:12px;"><?php echo $loop_stu_i+1; ?></td>
                <td><strong><?php echo htmlspecialchars($s['first_name'].' '.$s['last_name']); ?></strong></td>
                <td><?php echo htmlspecialchars($s['student_number']); ?></td>
                <td><span class="pill pill-blue"><?php echo htmlspecialchars($s['class_name']??'—'); ?></span></td>
                <td><?php echo htmlspecialchars($s['stream_name']??'—'); ?></td>
                <td><?php echo $s['date_of_birth'] ? date('d/m/Y',strtotime($s['date_of_birth'])) : '—'; ?></td>
                <td class="no-print">
                  <button class="btn btn-outline btn-sm" title="View Profile" onclick="openViewStudent(<?php echo htmlspecialchars(json_encode($s)); ?>)"><i class="fas fa-eye"></i> View</button>
                  <button class="btn btn-outline btn-sm" title="Edit Student" onclick="openEditStudent(<?php echo htmlspecialchars(json_encode($s)); ?>)"><i class="fas fa-edit"></i> Edit</button>
                  <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this student permanently?')">
                    <input type="hidden" name="action" value="delete_student"/>
                    <input type="hidden" name="student_id" value="<?php echo $s['student_id']; ?>"/>
                    <button type="submit" class="btn btn-danger btn-sm"><i class="fas fa-trash"></i> Delete</button>
                  </form>
                </td>
              </tr>
              <?php endforeach; ?>
              <?php if(empty($students)): ?><tr><td colspan="7" style="text-align:center;color:var(--g3);padding:24px;">No students registered yet</td></tr><?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <?php // ════════════════ TEACHERS LIST ════════════════
    elseif ($active_tab === 'teachers'): ?>

    <div class="card">
      <div class="card-head"><h2><i class="fas fa-id-badge"></i> All Teachers (<?php echo $total_teachers; ?>)</h2></div>
      <div class="card-body">
        <div class="search-wrap">
          <i class="fas fa-search"></i>
          <input type="text" id="tchSearch" placeholder="Search by name or staff ID…" oninput="searchTable('tchSearch','tchTable')"/>
        </div>
        <div class="table-wrap">
          <table id="tchTable">
            <thead><tr><th>#</th><th>Name</th><th>Staff ID</th><th>Email</th><th>Phone</th><th class="no-print">Actions</th></tr></thead>
            <tbody>
              <?php $loop_tch_i=-1; foreach($teachers as $t): $loop_tch_i++;
                $t_photo = !empty($t['photo']) ? '../../../'.$t['photo'] : '';
                $t_search = strtolower($t['first_name'].' '.$t['last_name'].' '.$t['teacher_number'].' '.($t['email']??'').' '.($t['phone']??''));
              ?>
              <tr data-search="<?php echo htmlspecialchars($t_search); ?>">
                <td style="color:var(--g3);font-weight:700;font-size:12px;"><?php echo $loop_tch_i+1; ?></td>
                <td><strong><?php echo htmlspecialchars($t['first_name'].' '.$t['last_name']); ?></strong></td>
                <td><?php echo htmlspecialchars($t['teacher_number']); ?></td>
                <td><?php echo htmlspecialchars($t['email']??'—'); ?></td>
                <td><?php echo htmlspecialchars($t['phone']??'—'); ?></td>
                <td class="no-print">
                  <button class="btn btn-outline btn-sm" title="View Profile" onclick="openViewTeacher(<?php echo htmlspecialchars(json_encode($t)); ?>)"><i class="fas fa-eye"></i> View</button>
                  <button class="btn btn-outline btn-sm" title="Edit Teacher" onclick="openEditTeacher(<?php echo htmlspecialchars(json_encode($t)); ?>)"><i class="fas fa-edit"></i> Edit</button>
                  <form method="POST" style="display:inline;" onsubmit="return confirm('Delete this teacher permanently?')">
                    <input type="hidden" name="action" value="delete_teacher"/>
                    <input type="hidden" name="teacher_id" value="<?php echo $t['teacher_id']; ?>"/>
                    <button type="submit" class="btn btn-danger btn-sm"><i class="fas fa-trash"></i> Delete</button>
                  </form>
                </td>
              </tr>
              <?php endforeach; ?>
              <?php if(empty($teachers)): ?><tr><td colspan="6" style="text-align:center;color:var(--g3);padding:24px;">No teachers registered yet</td></tr><?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <?php // ════════════════ AWARD MARKS ════════════════
    elseif ($active_tab === 'marks'): ?>

    <div class="card">
      <div class="card-head"><h2><i class="fas fa-star"></i> Award Marks</h2><p>Select class, stream and subject — then enter marks for each student</p></div>
      <div class="card-body">
        <!-- Filter form -->
        <div class="form-grid" id="marksFilter">
          <div class="fg"><label>Exam Session <span class="req">*</span></label>
            <select id="mk_session">
              <option value="0">— Select Session (or leave for term-based) —</option>
              <?php foreach($exam_sessions as $es): ?>
                <option value="<?php echo $es['session_id']; ?>" <?php echo !$es['is_launched']?'style="color:#9ca3af;"':''; ?>>
                  <?php echo htmlspecialchars(($es['display_name']?:$es['exam_type']).' – '.($es['term_name']??'').' '.($es['academic_year']??'')); ?>
                  <?php echo $es['is_launched']?'✅':'(not launched)'; ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="fg"><label>Class <span class="req">*</span></label>
            <select id="mk_class" onchange="loadStreams('mk_stream','mk_class'); loadMarksSubjects(this.value)">
              <option value="">— Select Class —</option>
              <?php foreach($classes as $cl): ?><option value="<?php echo $cl['class_id']; ?>"><?php echo htmlspecialchars($cl['class_name']); ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="fg"><label>Stream</label>
            <select id="mk_stream"><option value="">— All Streams —</option></select>
          </div>
          <div class="fg"><label>Term <span class="req">*</span></label>
            <select id="mk_term">
              <option value="">— Select Term —</option>
              <?php foreach($terms as $t): ?>
                <option value="<?php echo $t['term_id']; ?>" <?php echo $t['is_current'] ? 'selected' : ''; ?>>
                  <?php echo htmlspecialchars($t['term_name'].' '.$t['academic_year']); ?><?php echo $t['is_current'] ? ' (Current)' : ''; ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="fg"><label>Subject <span class="req">*</span></label>
            <select id="mk_subject">
              <option value="">— Select Class First —</option>
              <?php foreach($db_subjects as $subj): ?><option value="<?php echo $subj['subject_id']; ?>"><?php echo htmlspecialchars($subj['subject_name']); ?></option><?php endforeach; ?>
            </select>
          </div>
        </div>
        <button class="btn btn-primary no-print" id="btnLoadMarks" onclick="loadMarksTable()"><i class="fas fa-table"></i> Load Marking Sheet</button>

        <div id="marksTableWrap" style="display:none;margin-top:20px;">
          <form method="POST" autocomplete="off">
            <input type="hidden" name="action" value="save_marks"/>
            <input type="hidden" name="class_id"   id="mk_class_h"/>
            <input type="hidden" name="stream_id"  id="mk_stream_h"/>
            <input type="hidden" name="subject_id" id="mk_subject_h"/>
            <input type="hidden" name="term_id"    id="mk_term_h"/>
            <input type="hidden" name="session_id" id="mk_session_h"/>
            <div class="table-wrap">
              <table>
                <thead><tr><th>#</th><th>Student</th><th>Reg No.</th><th>Marks (0–100)</th><th>Grade</th></tr></thead>
                <tbody id="marksTableBody"></tbody>
              </table>
            </div>
            <button type="submit" class="btn btn-success no-print" style="margin-top:12px;"><i class="fas fa-save"></i> Save Marks</button>
            <button type="button" class="btn btn-outline no-print" style="margin-top:12px;margin-left:8px;" onclick="printMarkingSheet()"><i class="fas fa-print"></i> Print Sheet</button>
          </form>
        </div>
      </div>
    </div>

    <?php // ════════════════ RESULTS ════════════════
    elseif ($active_tab === 'results'): ?>

    <div class="card">
      <div class="card-head"><h2><i class="fas fa-file-alt"></i> Results / Report Cards</h2><p>Select class, stream and term to load results</p></div>
      <div class="card-body">
        <div class="form-grid" style="margin-bottom:14px;">
          <div class="fg"><label>Class <span class="req">*</span></label>
            <select id="res_class" onchange="loadStreams('res_stream','res_class')">
              <option value="">— Select Class —</option>
              <?php foreach($classes as $cl): ?><option value="<?php echo $cl['class_id']; ?>"><?php echo htmlspecialchars($cl['class_name']); ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="fg"><label>Stream</label>
            <select id="res_stream"><option value="">— All Streams —</option></select>
          </div>
          <div class="fg"><label>Term <span class="req">*</span></label>
            <select id="res_term">
              <option value="">— Select Term —</option>
              <option value="1">Term 1</option>
              <option value="2">Term 2</option>
              <option value="3">Term 3</option>
            </select>
          </div>
          <div class="fg" style="display:flex;align-items:flex-end;">
            <button class="btn btn-primary" style="width:100%;" onclick="loadResults()"><i class="fas fa-search"></i> Load Results</button>
          </div>
        </div>
        <div id="resultsContent">
          <p style="color:var(--g3);text-align:center;padding:30px 0;">Select a class and term then click Load Results.</p>
        </div>
      </div>
    </div>

    <?php // ════════════════ ACTIVITIES ════════════════
    elseif ($active_tab === 'activities'):
    // Auto-archive activities that have passed their end_date
    mysqli_query($conn,"UPDATE activity SET is_archived=1 WHERE school_id=$school_id AND end_date IS NOT NULL AND end_date < CURDATE() AND is_archived=0");
    $active_acts  = array_filter($activities, fn($a)=>!$a['is_archived']);
    $archived_acts= array_filter($activities, fn($a)=>$a['is_archived']);
    ?>

    <div style="display:grid;grid-template-columns:1fr 1.5fr;gap:16px;align-items:start;">

      <!-- Add Activity form (hidden, shown on button click) -->
      <div class="card">
        <div class="card-head" style="display:flex;align-items:center;justify-content:space-between;">
          <h2><i class="fas fa-calendar-alt"></i> Activities</h2>
          <button class="btn btn-primary btn-sm" onclick="document.getElementById('addActForm').style.display=document.getElementById('addActForm').style.display?'':'block'">
            <i class="fas fa-plus"></i> Add Activity
          </button>
        </div>
        <div id="addActForm" style="display:none;padding:16px 20px;border-bottom:1px solid var(--g2);background:var(--g1);">
          <form method="POST" autocomplete="off">
            <input type="hidden" name="action" value="add_activity"/>
            <div class="fg"><label>Title <span class="req">*</span></label><input type="text" name="title" placeholder="e.g. Sports Day" required/></div>
            <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
              <div class="fg" style="margin:0;"><label>Start Date <span class="req">*</span></label><input type="date" name="activity_date" required/></div>
              <div class="fg" style="margin:0;"><label>End Date</label><input type="date" name="end_date"/>
                <div class="pw-hint">Auto-archived after end date</div>
              </div>
            </div>
            <div class="fg"><label>Description</label><textarea name="description" placeholder="Details…" style="min-height:60px;"></textarea></div>
            <button type="submit" class="btn btn-primary btn-sm" style="width:100%;justify-content:center;"><i class="fas fa-plus"></i> Add</button>
          </form>
        </div>

        <!-- Active Activities (max 5 visible, scrollable) -->
        <div class="card-body" style="padding:0;max-height:420px;overflow-y:auto;">
          <?php $act_i=0; foreach($active_acts as $act): $act_i++; ?>
            <div class="activity-item" style="padding:12px 18px;border-bottom:1px solid var(--g2);display:flex;align-items:flex-start;gap:12px;">
              <div class="act-date" style="flex-shrink:0;"><span><?php echo date('d',strtotime($act['activity_date'])); ?></span><?php echo date('M',strtotime($act['activity_date'])); ?></div>
              <div style="flex:1;min-width:0;">
                <strong style="font-size:13px;display:block;"><?php echo htmlspecialchars($act['title']); ?></strong>
                <?php if($act['end_date']): ?><div style="font-size:10px;color:var(--orange);">Ends <?php echo date('d M Y',strtotime($act['end_date'])); ?></div><?php endif; ?>
                <?php if($act['description']): ?><div style="font-size:11px;color:var(--g3);margin-top:2px;"><?php echo htmlspecialchars(substr($act['description'],0,80)); ?></div><?php endif; ?>
              </div>
              <form method="POST" onsubmit="return confirm('Delete this activity?')" style="flex-shrink:0;">
                <input type="hidden" name="action" value="delete_activity"/>
                <input type="hidden" name="activity_id" value="<?php echo $act['activity_id']; ?>"/>
                <button type="submit" class="btn btn-danger btn-sm" title="Delete"><i class="fas fa-trash"></i></button>
              </form>
            </div>
          <?php endforeach; ?>
          <?php if(!$act_i): ?><p style="color:var(--g3);text-align:center;padding:24px;font-size:13px;">No active activities.</p><?php endif; ?>
        </div>
      </div>

      <!-- History (archived) -->
      <div class="card">
        <div class="card-head"><h2><i class="fas fa-history"></i> Activity History (<?php echo count($archived_acts); ?>)</h2><p>Activities auto-archived after their end date</p></div>
        <div class="card-body" style="padding:0;max-height:500px;overflow-y:auto;">
          <?php if(empty($archived_acts)): ?><p style="color:var(--g3);text-align:center;padding:24px;font-size:13px;">No archived activities yet.</p><?php endif; ?>
          <?php foreach($archived_acts as $act): ?>
            <div style="display:flex;align-items:center;gap:10px;padding:10px 18px;border-bottom:1px solid var(--g2);opacity:.7;">
              <div class="act-date" style="flex-shrink:0;background:var(--g3);"><span><?php echo date('d',strtotime($act['activity_date'])); ?></span><?php echo date('M',strtotime($act['activity_date'])); ?></div>
              <div style="flex:1;">
                <strong style="font-size:12px;"><?php echo htmlspecialchars($act['title']); ?></strong>
                <div style="font-size:10px;color:var(--g3);">Ended: <?php echo $act['end_date']?date('d M Y',strtotime($act['end_date'])):'—'; ?></div>
              </div>
              <form method="POST" onsubmit="return confirm('Delete permanently?')" style="flex-shrink:0;">
                <input type="hidden" name="action" value="delete_activity"/>
                <input type="hidden" name="activity_id" value="<?php echo $act['activity_id']; ?>"/>
                <button type="submit" class="btn btn-danger btn-sm" style="font-size:10px;"><i class="fas fa-trash"></i></button>
              </form>
            </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <?php // ════════════════ DOWNLOADS ════════════════
    elseif ($active_tab === 'downloads'):
    // Build student list filtered by class/stream for PHP-side rendering
    $dl_class_id  = (int)($_GET['dl_class']  ?? 0);
    $dl_stream_id = (int)($_GET['dl_stream'] ?? 0);
    $dl_filtered = $students;
    if ($dl_class_id)  $dl_filtered = array_filter($dl_filtered, fn($s)=>$s['class_id']==$dl_class_id);
    if ($dl_stream_id) $dl_filtered = array_filter($dl_filtered, fn($s)=>$s['stream_id']==$dl_stream_id);
    $dl_filtered = array_values($dl_filtered);
    $dl_class_name  = '';
    $dl_stream_name = '';
    foreach($classes as $cl)  if($cl['class_id']==$dl_class_id)  $dl_class_name=$cl['class_name'];
    foreach($streams as $st)  if($st['stream_id']==$dl_stream_id) $dl_stream_name=$st['stream_name'];
    $school_badge_path = !empty($school['badge']) ? '../../../'.htmlspecialchars($school['badge']) : '';
    ?>

    <!-- Print-only CSS: hide URL, show badge, dSchools footer -->
    <style>
      @media print {
        .sidebar,.hdr,.btn,.no-print,.card-head p,footer{ display:none!important; }
        .main{ padding:0!important; }
        body{ background:#fff!important; }
        .print-header{ display:flex!important; }
        .print-footer{ display:block!important; }
        @page { margin:15mm; }
        /* Remove browser-added URL/date lines */
        html { -webkit-print-color-adjust: exact; }
      }
      .print-header{ display:none; align-items:center; gap:16px; margin-bottom:18px; border-bottom:2px solid #0f2044; padding-bottom:12px; }
      .print-header img{ width:64px; height:64px; object-fit:contain; }
      .print-header-text h2{ font-size:16px; font-weight:800; color:#0f2044; margin:0 0 2px; }
      .print-header-text p{ font-size:11px; color:#555; margin:0; }
      .print-footer{ display:none; text-align:center; margin-top:24px; font-size:11px; color:#888; border-top:1px solid #ddd; padding-top:10px; }
    </style>

    <div class="card no-print">
      <div class="card-head"><h2><i class="fas fa-download"></i> Downloads &amp; Print</h2><p>Filter by class and stream, then print</p></div>
      <div class="card-body">
        <form method="GET" action="dashboard.php" style="display:grid;grid-template-columns:1fr 1fr auto;gap:12px;align-items:end;margin-bottom:18px;">
          <input type="hidden" name="tab" value="downloads"/>
          <div class="fg" style="margin:0;"><label>Class</label>
            <select name="dl_class" id="dl_class_sel" onchange="loadDlStreams()">
              <option value="">— All Classes —</option>
              <?php foreach($classes as $cl): ?>
                <option value="<?php echo $cl['class_id']; ?>" <?php echo $dl_class_id==$cl['class_id']?'selected':''; ?>>
                  <?php echo htmlspecialchars($cl['class_name']); ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="fg" style="margin:0;"><label>Stream</label>
            <select name="dl_stream" id="dl_stream_sel">
              <option value="">— All Streams —</option>
              <?php foreach($streams as $st): ?>
                <option value="<?php echo $st['stream_id']; ?>" <?php echo $dl_stream_id==$st['stream_id']?'selected':''; ?>>
                  <?php echo htmlspecialchars($st['stream_name']); ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <button type="submit" class="btn btn-primary" style="height:38px;"><i class="fas fa-filter"></i> Filter</button>
        </form>
        <div style="display:flex;gap:10px;flex-wrap:wrap;">
          <button class="btn btn-outline" onclick="window.print()"><i class="fas fa-print"></i> Print / Save PDF</button>
        </div>
        <p style="font-size:12px;color:var(--g3);margin-top:8px;">
          Showing <strong><?php echo count($dl_filtered); ?></strong> students
          <?php if($dl_class_name) echo "in <strong>$dl_class_name</strong>"; ?>
          <?php if($dl_stream_name) echo " – Stream <strong>$dl_stream_name</strong>"; ?>
        </p>
      </div>
    </div>

    <!-- PRINTABLE DOCUMENT -->
    <div id="printable_doc" style="background:#fff;padding:0;">
      <!-- Print header (hidden on screen, shown on print) -->
      <div class="print-header">
        <?php if($school_badge_path): ?><img src="<?php echo $school_badge_path; ?>" alt="Badge"/><?php endif; ?>
        <div class="print-header-text">
          <h2><?php echo $school_nm; ?></h2>
          <p>Student Register <?php if($dl_class_name) echo "– $dl_class_name"; if($dl_stream_name) echo " / $dl_stream_name"; ?> &nbsp;|&nbsp; Generated: <?php echo date('d M Y'); ?></p>
        </div>
      </div>

      <table style="width:100%;border-collapse:collapse;font-size:12px;">
        <thead>
          <tr style="background:#0f2044;color:#fff;">
            <th style="padding:8px;text-align:left;">#</th>
            <th style="padding:8px;text-align:left;">Full Name</th>
            <th style="padding:8px;text-align:left;">Reg No.</th>
            <th style="padding:8px;text-align:left;">Class</th>
            <th style="padding:8px;text-align:left;">Stream</th>
            <th style="padding:8px;text-align:left;">Date of Birth</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach($dl_filtered as $i=>$s): ?>
          <tr style="<?php echo $i%2===0?'background:#f9fafb':''; ?>">
            <td style="padding:7px 8px;border-bottom:1px solid #e5e7eb;"><?php echo $i+1; ?></td>
            <td style="padding:7px 8px;border-bottom:1px solid #e5e7eb;font-weight:600;"><?php echo htmlspecialchars($s['first_name'].' '.$s['last_name']); ?></td>
            <td style="padding:7px 8px;border-bottom:1px solid #e5e7eb;"><?php echo htmlspecialchars($s['student_number']); ?></td>
            <td style="padding:7px 8px;border-bottom:1px solid #e5e7eb;"><?php echo htmlspecialchars($s['class_name']??'—'); ?></td>
            <td style="padding:7px 8px;border-bottom:1px solid #e5e7eb;"><?php echo htmlspecialchars($s['stream_name']??'—'); ?></td>
            <td style="padding:7px 8px;border-bottom:1px solid #e5e7eb;"><?php echo $s['date_of_birth']?date('d/m/Y',strtotime($s['date_of_birth'])):'—'; ?></td>
          </tr>
          <?php endforeach; ?>
          <?php if(empty($dl_filtered)): ?>
          <tr><td colspan="6" style="text-align:center;padding:24px;color:#9ca3af;">No students found for selected filters.</td></tr>
          <?php endif; ?>
        </tbody>
      </table>

      <!-- Print footer -->
      <div class="print-footer">
        Powered by <strong>dSchools</strong> &nbsp;·&nbsp; © <?php echo date('Y'); ?> <?php echo $school_nm; ?>
      </div>
    </div>

    <?php // ════════════════ SUBJECTS ════════════════
    elseif ($active_tab === 'subjects'): ?>

    <div style="display:grid;grid-template-columns:1fr 1.6fr;gap:16px;align-items:start;">
      <!-- Add Subject -->
      <div class="card">
        <div class="card-head"><h2><i class="fas fa-book-medical"></i> Add Subject</h2><p>Added subjects belong only to <?php echo $school_nm; ?></p></div>
        <div class="card-body">
          <form method="POST" autocomplete="off">
            <input type="hidden" name="action" value="add_custom_subject"/>
            <div class="fg"><label>Subject Name <span class="req">*</span></label>
              <input type="text" name="subject_name" placeholder="e.g. Kiswahili, Home Science…" required/>
            </div>
            <div class="fg"><label>Level</label>
              <select name="subject_level">
                <?php if($is_primary): ?>
                  <option value="PRIMARY">Primary</option>
                <?php else: ?>
                  <option value="O_LEVEL">O-Level (S.1–S.4)</option>
                  <option value="A_LEVEL">A-Level (S.5–S.6)</option>
                <?php endif; ?>
              </select>
            </div>
            <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;"><i class="fas fa-plus"></i> Add Subject</button>
          </form>
        </div>
      </div>

      <!-- Subjects List -->
      <div class="card">
        <div class="card-head" style="display:flex;align-items:center;justify-content:space-between;">
          <div><h2><i class="fas fa-list"></i> All Subjects (<?php echo count($db_subjects); ?>)</h2></div>
          <input type="text" id="subj_search" placeholder="Search…" oninput="filterSubjects()" style="padding:6px 10px;border:1.5px solid var(--g2);border-radius:8px;font-size:12px;width:160px;outline:none;"/>
        </div>
        <div class="card-body" style="padding:0;">
          <table id="subj_table">
            <thead><tr><th>#</th><th>Subject Name</th><th>Level</th><th>Scope</th></tr></thead>
            <tbody>
              <?php $si=0; foreach($db_subjects as $subj): $si++; ?>
              <tr data-name="<?php echo strtolower(htmlspecialchars($subj['subject_name'])); ?>">
                <td style="color:var(--g3);font-size:12px;"><?php echo $si; ?></td>
                <td style="font-weight:600;"><?php echo htmlspecialchars($subj['subject_name']); ?></td>
                <td><span class="pill <?php echo $subj['level']==='PRIMARY'?'pill-green':($subj['level']==='A_LEVEL'?'pill-orange':'pill-blue'); ?>">
                  <?php echo str_replace('_',' ',$subj['level']); ?></span></td>
                <td style="font-size:11px;color:<?php echo $subj['school_id']==$school_id?'var(--green)':'var(--g3)'; ?>;">
                  <?php echo $subj['school_id']==$school_id ? '🏫 This school' : '🌐 Global'; ?>
                </td>
              </tr>
              <?php endforeach; ?>
              <?php if(empty($db_subjects)): ?><tr><td colspan="4" style="text-align:center;color:var(--g3);padding:24px;">No subjects yet.</td></tr><?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>

    <?php // ════════════════ NOTICE BOARD ════════════════
    elseif ($active_tab === 'notices'): ?>

    <div style="display:grid;grid-template-columns:1fr 1.5fr;gap:16px;align-items:start;">
      <!-- Post Notice -->
      <div class="card">
        <div class="card-head"><h2><i class="fas fa-bullhorn"></i> Post Notice</h2><p>Visible to staff and/or students on their dashboards</p></div>
        <div class="card-body">
          <form method="POST" autocomplete="off">
            <input type="hidden" name="action" value="post_notice"/>
            <div class="fg"><label>Title <span class="req">*</span></label><input type="text" name="notice_title" placeholder="e.g. End of Term Exams" required/></div>
            <div class="fg"><label>Message</label><textarea name="notice_body" placeholder="Details…" style="min-height:100px;"></textarea></div>
            <div class="fg"><label>Audience</label>
              <select name="notice_audience">
                <option value="all">Everyone (Teachers &amp; Students)</option>
                <option value="teachers">Teachers Only</option>
                <option value="students">Students Only</option>
              </select>
            </div>
            <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;"><i class="fas fa-paper-plane"></i> Post Notice</button>
          </form>
        </div>
      </div>
      <!-- Notices List -->
      <div class="card">
        <div class="card-head"><h2><i class="fas fa-list"></i> Posted Notices (<?php echo count($notices); ?>)</h2></div>
        <div class="card-body" style="padding:0;">
          <?php if(empty($notices)): ?>
            <p style="text-align:center;color:var(--g3);padding:24px;">No notices posted yet.</p>
          <?php else: ?>
            <?php foreach($notices as $n): ?>
            <div style="padding:14px 18px;border-bottom:1px solid var(--g2);">
              <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:10px;">
                <div style="flex:1;">
                  <div style="font-weight:700;color:var(--navy);font-size:13px;"><?php echo htmlspecialchars($n['title']); ?></div>
                  <div style="font-size:11px;color:var(--g3);margin:3px 0;">
                    <?php echo date('d M Y H:i',strtotime($n['created_at'])); ?> &nbsp;·&nbsp;
                    By <?php echo htmlspecialchars(($n['first_name']??'').' '.($n['last_name']??'')); ?> &nbsp;·&nbsp;
                    <span style="color:var(--blue);font-weight:700;"><?php echo ucfirst($n['audience']); ?></span>
                  </div>
                  <?php if($n['body']): ?><div style="font-size:12px;color:var(--text);margin-top:4px;"><?php echo nl2br(htmlspecialchars($n['body'])); ?></div><?php endif; ?>
                </div>
                <form method="POST" onsubmit="return confirm('Delete this notice?')" style="flex-shrink:0;">
                  <input type="hidden" name="action" value="delete_notice"/>
                  <input type="hidden" name="notice_id" value="<?php echo $n['notice_id']; ?>"/>
                  <button type="submit" class="btn btn-danger btn-sm"><i class="fas fa-trash"></i></button>
                </form>
              </div>
            </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <?php // ════════════════ EXAMINATIONS ════════════════
    elseif ($active_tab === 'examinations'): ?>

    <div style="display:grid;grid-template-columns:1fr 1.5fr;gap:16px;align-items:start;">

      <!-- Create Session -->
      <div class="card">
        <div class="card-head"><h2><i class="fas fa-plus-circle"></i> Create Exam Session</h2><p>BOT, MOT, EOT or custom</p></div>
        <div class="card-body">
          <form method="POST" autocomplete="off">
            <input type="hidden" name="action" value="create_exam_session"/>
            <div class="fg"><label>Term <span class="req">*</span></label>
              <select name="term_id" required>
                <option value="">— Select Term —</option>
                <?php foreach($terms as $t): ?><option value="<?php echo $t['term_id']; ?>" <?php echo $t['is_current']?'selected':''; ?>><?php echo htmlspecialchars($t['term_name'].' '.$t['academic_year']); ?> <?php echo $t['is_current']?'(Current)':''; ?></option><?php endforeach; ?>
              </select>
            </div>
            <div class="fg"><label>Exam Type <span class="req">*</span></label>
              <select name="exam_type" id="exam_type_sel" onchange="toggleCustomName(this.value)" required>
                <option value="BOT">BOT — Beginning of Term</option>
                <option value="MOT">MOT — Middle of Term</option>
                <option value="EOT" selected>EOT — End of Term</option>
                <option value="OTHER">OTHER — Custom</option>
              </select>
            </div>
            <div class="fg" id="custom_name_wrap" style="display:none;">
              <label>Custom Exam Name</label>
              <input type="text" name="custom_name" placeholder="e.g. Mock Exams, PLE Trials…"/>
            </div>
            <div class="fg">
              <label>Display Name on Report Card</label>
              <input type="text" name="display_name" placeholder="e.g. End of Term Examination, Mid Term Test…"/>
              <div class="pw-hint">Leave blank to use type name (BOT/MOT/EOT)</div>
            </div>
            <div class="form-grid">
              <div class="fg" style="margin:0;"><label>Start Date</label><input type="date" name="start_date"/></div>
              <div class="fg" style="margin:0;"><label>Submission Deadline</label><input type="date" name="end_date"/></div>
            </div>
            <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;margin-top:12px;"><i class="fas fa-plus"></i> Create Session</button>
          </form>
        </div>
      </div>

      <!-- Sessions List -->
      <div class="card">
        <div class="card-head"><h2><i class="fas fa-list"></i> Exam Sessions</h2></div>
        <div class="card-body" style="padding:0;">
          <?php if(empty($exam_sessions)): ?>
            <p style="text-align:center;color:var(--g3);padding:24px;">No exam sessions yet. Create one to begin.</p>
          <?php else: ?>
            <?php foreach($exam_sessions as $es):
              $type_colors=['BOT'=>['#1a56db','#e8f0fe'],'MOT'=>['#7c3aed','#f3f0ff'],'EOT'=>['#16a34a','#dcfce7'],'OTHER'=>['#ea580c','#fff7ed']];
              $tc=$type_colors[$es['exam_type']]??['#8a9ab8','#f4f6fb'];
              $label=$es['display_name']?:($es['custom_name']?:$es['exam_type']);
            ?>
            <div style="padding:14px 18px;border-bottom:1px solid var(--g2);">
              <div style="display:flex;align-items:flex-start;gap:10px;">
                <span style="background:<?php echo $tc[1]; ?>;color:<?php echo $tc[0]; ?>;font-size:10px;font-weight:800;padding:3px 8px;border-radius:6px;margin-top:2px;flex-shrink:0;"><?php echo $es['exam_type']; ?></span>
                <div style="flex:1;">
                  <div style="font-weight:700;font-size:13px;color:var(--navy);"><?php echo htmlspecialchars($label); ?></div>
                  <div style="font-size:11px;color:var(--g3);margin-top:2px;">
                    <?php echo htmlspecialchars(($es['term_name']??'').' '.($es['academic_year']??'')); ?>
                    <?php if($es['start_date']): ?> &nbsp;·&nbsp; <?php echo date('d M',strtotime($es['start_date'])); ?> → <?php echo $es['end_date']?date('d M',strtotime($es['end_date'])):'?'; ?><?php endif; ?>
                    <?php if($es['extended_end']): ?> <span style="color:var(--orange);">(Extended to <?php echo date('d M',strtotime($es['extended_end'])); ?>)</span><?php endif; ?>
                  </div>
                  <div style="display:flex;gap:6px;margin-top:8px;flex-wrap:wrap;">
                    <?php if(!$es['is_launched']): ?>
                    <form method="POST" style="display:inline;">
                      <input type="hidden" name="action" value="launch_exam_session"/>
                      <input type="hidden" name="session_id" value="<?php echo $es['session_id']; ?>"/>
                      <button type="submit" class="btn btn-success btn-sm"><i class="fas fa-rocket"></i> Launch</button>
                    </form>
                    <?php else: ?>
                    <span style="background:#dcfce7;color:#16a34a;padding:3px 10px;border-radius:6px;font-size:11px;font-weight:700;"><i class="fas fa-check-circle"></i> Active</span>
                    <form method="POST" style="display:inline;">
                      <input type="hidden" name="action" value="close_exam_session"/>
                      <input type="hidden" name="session_id" value="<?php echo $es['session_id']; ?>"/>
                      <button type="submit" class="btn btn-outline btn-sm">Close</button>
                    </form>
                    <form method="POST" style="display:inline;">
                      <input type="hidden" name="action" value="toggle_student_visibility"/>
                      <input type="hidden" name="session_id" value="<?php echo $es['session_id']; ?>"/>
                      <input type="hidden" name="visible" value="<?php echo $es['report_visible_students']?0:1; ?>"/>
                      <button type="submit" class="btn btn-outline btn-sm" title="Toggle student visibility">
                        <i class="fas fa-<?php echo $es['report_visible_students']?'eye-slash':'eye'; ?>"></i>
                        <?php echo $es['report_visible_students']?'Hide from Students':'Show to Students'; ?>
                      </button>
                    </form>
                    <!-- Extend deadline -->
                    <button class="btn btn-outline btn-sm" onclick="document.getElementById('extend_<?php echo $es['session_id']; ?>').style.display='flex'"><i class="fas fa-clock"></i> Extend</button>
                    <div id="extend_<?php echo $es['session_id']; ?>" style="display:none;align-items:center;gap:6px;margin-top:4px;">
                      <form method="POST" style="display:flex;gap:6px;align-items:center;">
                        <input type="hidden" name="action" value="extend_exam_session"/>
                        <input type="hidden" name="session_id" value="<?php echo $es['session_id']; ?>"/>
                        <input type="date" name="extended_end" style="padding:4px 8px;border:1px solid var(--g2);border-radius:6px;font-size:12px;"/>
                        <button type="submit" class="btn btn-success btn-sm">Save</button>
                      </form>
                    </div>
                    <?php endif; ?>
                    <form method="POST" onsubmit="return confirm('Delete this session? All marks saved in it will lose their session link.')" style="display:inline;">
                      <input type="hidden" name="action" value="delete_exam_session"/>
                      <input type="hidden" name="session_id" value="<?php echo $es['session_id']; ?>"/>
                      <button type="submit" class="btn btn-danger btn-sm"><i class="fas fa-trash"></i></button>
                    </form>
                  </div>
                </div>
              </div>
            </div>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      </div>
    </div>

    <?php // ════════════════ REPORT CARDS ════════════════
    elseif ($active_tab === 'report_cards'):
    $rc_class_id  = (int)($_GET['rc_class']  ?? 0);
    $rc_stream_id = (int)($_GET['rc_stream'] ?? 0);
    $rc_term_id   = (int)($_GET['rc_term']   ?? ($current_term['term_id'] ?? 0));
    $rc_stu_id    = (int)($_GET['rc_student'] ?? 0);

    // Fetch students for selected class/stream
    $rc_students = [];
    if ($rc_class_id) {
        $rs_w = $rc_stream_id ? "AND s.stream_id=$rc_stream_id" : "";
        $rs_q = mysqli_connect("localhost","root","","dschools");
        $rs_r = mysqli_query($rs_q, "SELECT s.*, c.class_name, st.stream_name FROM student s LEFT JOIN class c ON c.class_id=s.class_id LEFT JOIN stream st ON st.stream_id=s.stream_id WHERE s.school_id=$school_id AND s.class_id=$rc_class_id $rs_w ORDER BY s.last_name");
        while($r=mysqli_fetch_assoc($rs_r)) $rc_students[]=$r;
        mysqli_close($rs_q);
    }
    // Fetch results for selected student — grouped by exam session
    $rc_results_by_session = [];
    $rc_student = null;
    $rc_enrolled_subjects = [];
    if ($rc_stu_id && $rc_term_id) {
        $rr_q = mysqli_connect("localhost","root","","dschools");
        // Get student info
        $rc_student = mysqli_fetch_assoc(mysqli_query($rr_q, "SELECT s.*, c.class_name, st.stream_name, c.class_id as cid, st.stream_id as sid2 FROM student s LEFT JOIN class c ON c.class_id=s.class_id LEFT JOIN stream st ON st.stream_id=s.stream_id WHERE s.student_id=$rc_stu_id LIMIT 1"));
        // Get teacher initials per subject for this class/stream
        $rc_teacher_map = [];
        $t_where = $rc_student ? "cs.class_id={$rc_student['cid']}" : "1=0";
        if (!empty($rc_student['sid2'])) $t_where .= " AND (cs.stream_id={$rc_student['sid2']} OR cs.stream_id IS NULL)";
        $tq = mysqli_query($rr_q, "SELECT cs.subject_id,
            CONCAT(UPPER(LEFT(t.first_name,1)),UPPER(LEFT(t.last_name,1))) as initials,
            CONCAT(t.first_name,' ',t.last_name) as full_name
            FROM class_subject cs
            JOIN teacher t ON t.teacher_id=cs.teacher_id
            WHERE $t_where");
        if ($tq) while($tr=mysqli_fetch_assoc($tq)) $rc_teacher_map[$tr['subject_id']] = $tr;
        // Get enrolled subjects
        $esq = mysqli_query($rr_q,"SELECT sub.subject_id, sub.subject_name FROM student_subject ss JOIN subject sub ON sub.subject_id=ss.subject_id WHERE ss.student_id=$rc_stu_id ORDER BY sub.subject_name");
        while($r=mysqli_fetch_assoc($esq)) $rc_enrolled_subjects[]=$r;
        // Get results grouped by session
        $rr_r = mysqli_query($rr_q, "SELECT r.*, sub.subject_name, es.exam_type, COALESCE(es.display_name,es.custom_name,es.exam_type) as session_label, es.session_id as es_id FROM result r JOIN subject sub ON sub.subject_id=r.subject_id LEFT JOIN exam_session es ON es.session_id=r.session_id WHERE r.student_id=$rc_stu_id AND r.term_id=$rc_term_id AND r.school_id=$school_id ORDER BY r.session_id, sub.subject_name");
        while($r=mysqli_fetch_assoc($rr_r)) {
            $sess_key = $r['es_id']??'general';
            $rc_results_by_session[$sess_key]['label'] = $r['session_label']??'Results';
            $rc_results_by_session[$sess_key]['rows'][] = $r;
        }
        mysqli_close($rr_q);
    }
    // Compute position — class and stream separately
    $rc_pos_class = null; $rc_pos_stream = null;
    if ($rc_student && $rc_term_id) {
        $pos_q = mysqli_connect("localhost","root","","dschools");
        // Class position
        $class_totals_r = mysqli_query($pos_q,"SELECT r.student_id, SUM(r.marks) as tot FROM result r JOIN student s ON s.student_id=r.student_id WHERE r.school_id=$school_id AND r.term_id=$rc_term_id AND s.class_id={$rc_student['cid']} GROUP BY r.student_id ORDER BY tot DESC");
        $class_totals=[]; while($p=mysqli_fetch_assoc($class_totals_r)) $class_totals[]=$p;
        $class_total_count=count($class_totals);
        $class_rank=0; foreach($class_totals as $i=>$p) { if($p['student_id']==$rc_stu_id){$class_rank=$i+1;break;} }
        if($class_rank) $rc_pos_class="$class_rank out of $class_total_count";
        // Stream position (if in a stream)
        if (!empty($rc_student['sid2'])) {
            $str_r=mysqli_query($pos_q,"SELECT r.student_id, SUM(r.marks) as tot FROM result r JOIN student s ON s.student_id=r.student_id WHERE r.school_id=$school_id AND r.term_id=$rc_term_id AND s.stream_id={$rc_student['sid2']} GROUP BY r.student_id ORDER BY tot DESC");
            $str_totals=[]; while($p=mysqli_fetch_assoc($str_r)) $str_totals[]=$p;
            $str_count=count($str_totals);
            $str_rank=0; foreach($str_totals as $i=>$p) { if($p['student_id']==$rc_stu_id){$str_rank=$i+1;break;} }
            if($str_rank) $rc_pos_stream="$str_rank out of $str_count";
        }
        mysqli_close($pos_q);
    }
    $rc_term_row = null;
    foreach($terms as $t) { if($t['term_id']==$rc_term_id) { $rc_term_row=$t; break; } }
    ?>

    <!-- Filter bar -->
    <div class="card no-print">
      <div class="card-head"><h2><i class="fas fa-file-invoice"></i> Report Cards</h2><p>Select class, stream and term — then pick a student</p></div>
      <div class="card-body">
        <form method="GET" action="dashboard.php" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;">
          <input type="hidden" name="tab" value="report_cards"/>
          <div class="fg" style="margin:0;flex:1;min-width:120px;"><label>Class</label>
            <select name="rc_class" onchange="this.form.submit()">
              <option value="">— Select —</option>
              <?php foreach($classes as $cl): ?><option value="<?php echo $cl['class_id']; ?>" <?php echo $rc_class_id==$cl['class_id']?'selected':''; ?>><?php echo htmlspecialchars($cl['class_name']); ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="fg" style="margin:0;flex:1;min-width:120px;"><label>Stream</label>
            <select name="rc_stream">
              <option value="">— All —</option>
              <?php foreach($streams as $st): if($st['class_id']==$rc_class_id||!$rc_class_id): ?><option value="<?php echo $st['stream_id']; ?>" <?php echo $rc_stream_id==$st['stream_id']?'selected':''; ?>><?php echo htmlspecialchars($st['stream_name']); ?></option><?php endif; endforeach; ?>
            </select>
          </div>
          <div class="fg" style="margin:0;flex:1;min-width:120px;"><label>Term</label>
            <select name="rc_term">
              <?php foreach($terms as $t): ?><option value="<?php echo $t['term_id']; ?>" <?php echo $rc_term_id==$t['term_id']?'selected':''; ?>><?php echo htmlspecialchars($t['term_name'].' '.$t['academic_year']); ?></option><?php endforeach; ?>
            </select>
          </div>
          <button type="submit" class="btn btn-primary" style="height:38px;"><i class="fas fa-filter"></i> Filter</button>
        </form>
        <?php if(!empty($rc_students)): ?>
        <div style="margin-top:14px;">
          <div style="font-size:11px;font-weight:700;text-transform:uppercase;color:var(--g3);margin-bottom:8px;">Select Student</div>
          <div style="display:flex;flex-wrap:wrap;gap:6px;">
            <?php foreach($rc_students as $rs): ?>
              <a href="dashboard.php?tab=report_cards&rc_class=<?php echo $rc_class_id; ?>&rc_stream=<?php echo $rc_stream_id; ?>&rc_term=<?php echo $rc_term_id; ?>&rc_student=<?php echo $rs['student_id']; ?>"
                 style="padding:6px 14px;border-radius:8px;font-size:12px;font-weight:700;border:1.5px solid var(--g2);background:<?php echo $rc_stu_id==$rs['student_id']?'var(--navy)':'#fff'; ?>;color:<?php echo $rc_stu_id==$rs['student_id']?'#fff':'var(--navy)'; ?>;">
                <?php echo htmlspecialchars($rs['last_name'].', '.$rs['first_name']); ?>
              </a>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endif; ?>
      </div>
    </div>

    <?php if($rc_student && $rc_term_row): ?>
    <!-- REPORT CARD -->
    <div id="reportCard" style="background:#fff;padding:24px;max-width:750px;margin:0 auto;border:1px solid var(--g2);border-radius:12px;">
      <!-- School header -->
      <div style="text-align:center;border-bottom:3px double #0f2044;padding-bottom:16px;margin-bottom:16px;">
        <?php if(!empty($school['badge'])): ?><img src="../../../<?php echo htmlspecialchars($school['badge']); ?>" style="height:80px;object-fit:contain;display:block;margin:0 auto 10px;" alt="Badge"/><?php endif; ?>
        <h2 style="font-family:'Playfair Display',serif;font-size:20px;color:#0f2044;margin-bottom:2px;"><?php echo $school_nm; ?></h2>
        <?php if(!empty($school['motto'])): ?><div style="font-style:italic;color:#666;font-size:12px;margin-bottom:4px;">"<?php echo htmlspecialchars($school['motto']); ?>"</div><?php endif; ?>
        <?php if(!empty($school['p_o_box'])): ?><div style="font-size:11px;color:#888;">P.O. Box <?php echo htmlspecialchars($school['p_o_box']); ?> &nbsp;·&nbsp; <?php echo htmlspecialchars($school['location']??''); ?></div><?php endif; ?>
        <div style="margin-top:10px;background:#0f2044;color:#fff;display:inline-block;padding:5px 24px;border-radius:4px;font-size:13px;font-weight:700;letter-spacing:.05em;">STUDENT REPORT CARD</div>
      </div>
      <!-- Student info row -->
      <div style="display:grid;grid-template-columns:auto 1fr;gap:16px;align-items:center;margin-bottom:16px;">
        <?php
          // Build absolute server-side path for report card photo
          $rc_photo_src = '';
          if(!empty($rc_student['photo'])) {
              // Strip any accidental leading slash so the relative path resolves correctly
              $rc_photo_src = '../../../' . htmlspecialchars(ltrim($rc_student['photo'], '/'));
          }
        ?>
        <?php if($rc_photo_src): ?>
          <img src="<?php echo $rc_photo_src; ?>" style="width:80px;height:80px;object-fit:cover;border:2px solid #0f2044;" alt="Photo" onerror="this.style.display='none';this.nextElementSibling.style.display='flex'"/>
          <div style="width:80px;height:80px;background:#e2e8f4;display:none;align-items:center;justify-content:center;"><i class="fas fa-user" style="font-size:28px;color:#8a9ab8;"></i></div>
        <?php else: ?>
          <div style="width:80px;height:80px;background:#e2e8f4;display:flex;align-items:center;justify-content:center;"><i class="fas fa-user" style="font-size:28px;color:#8a9ab8;"></i></div>
        <?php endif; ?>
        <table style="font-size:12px;border-collapse:collapse;width:100%;">
          <tr><td style="padding:3px 8px;font-weight:700;color:#555;width:120px;">Full Name:</td><td style="padding:3px 8px;font-weight:800;color:#0f2044;"><?php echo htmlspecialchars($rc_student['first_name'].' '.$rc_student['last_name']); ?></td>
              <td style="padding:3px 8px;font-weight:700;color:#555;width:120px;">Reg. No:</td><td style="padding:3px 8px;font-weight:800;color:#0f2044;"><?php echo htmlspecialchars($rc_student['student_number']); ?></td></tr>
          <tr><td style="padding:3px 8px;font-weight:700;color:#555;">Class:</td><td style="padding:3px 8px;"><?php echo htmlspecialchars($rc_student['class_name']); ?> <?php echo htmlspecialchars($rc_student['stream_name']??''); ?></td>
              <td style="padding:3px 8px;font-weight:700;color:#555;">Term:</td><td style="padding:3px 8px;"><?php echo $rc_term_row?htmlspecialchars($rc_term_row['term_name'].' '.$rc_term_row['academic_year']):'—'; ?></td></tr>
          <tr><td style="padding:3px 8px;font-weight:700;color:#555;">Position:</td><td style="padding:3px 8px;font-weight:700;color:#0f2044;"><?php echo $rc_pos_class??'—'; ?><?php if($rc_pos_stream): ?> (Stream: <?php echo $rc_pos_stream; ?>)<?php endif; ?></td>
              <td style="padding:3px 8px;font-weight:700;color:#555;">Date:</td><td style="padding:3px 8px;"><?php echo date('d M Y'); ?></td></tr>
        </table>
      </div>
      <!-- Results table -->
      <?php
        // Build subject-session matrix
        // Sessions involved this term
        $rc_sessions_for_term = array_filter($exam_sessions, fn($s)=>$s['term_id']==$rc_term_id);
        // Build results lookup: subject_id => session_id => marks
        $rc_lookup = [];
        foreach ($rc_results_by_session as $sess_key=>$sess_data) {
            foreach ($sess_data['rows'] as $row) {
                $rc_lookup[$row['subject_id']][$sess_key] = $row;
            }
        }
        $all_totals = []; $grand_total=0; $grand_count=0;
        $sessions_ordered = array_values($rc_sessions_for_term);
        $has_any_marks = !empty($rc_results_by_session);
      ?>

      <?php if(empty($rc_enrolled_subjects)): ?>
        <p style="text-align:center;color:#9ca3af;padding:20px;">Student not enrolled in any subjects yet.</p>
      <?php else: ?>
      <table style="width:100%;border-collapse:collapse;font-size:11px;margin-bottom:16px;">
        <thead>
          <tr style="background:#0f2044;color:#fff;">
            <th style="padding:7px 8px;text-align:left;min-width:130px;">#&nbsp;&nbsp;Subject</th>
            <?php foreach($sessions_ordered as $sess): ?>
              <th style="padding:7px 8px;text-align:center;min-width:70px;"><?php echo htmlspecialchars(strtoupper($sess['exam_type'])); ?><br><span style="font-size:9px;opacity:.7;">/100</span></th>
            <?php endforeach; ?>
            <?php if(count($sessions_ordered)>1): ?>
              <th style="padding:7px 8px;text-align:center;">Avg</th>
            <?php endif; ?>
            <th style="padding:7px 8px;text-align:center;">Grade</th>
            <th style="padding:7px 8px;text-align:center;">Teacher</th>
            <th style="padding:7px 8px;text-align:left;">Remarks</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach($rc_enrolled_subjects as $ei=>$enr_subj):
            $subj_marks = [];
            $subj_total = 0; $subj_count = 0;
            foreach($sessions_ordered as $sess) {
                $sess_k = $sess['session_id'];
                $row = $rc_lookup[$enr_subj['subject_id']][$sess_k] ?? null;
                $subj_marks[$sess_k] = $row;
                if ($row && $row['marks']!==null) { $subj_total+=$row['marks']; $subj_count++; }
            }
            $avg = $subj_count>0 ? round($subj_total/$subj_count,1) : null;
            $overall_mark = $avg ?? null;
            $grade = $overall_mark!==null ? gradeFromMarks($overall_mark) : '—';
            $remarks = $overall_mark!==null ? ($overall_mark>=80?'Excellent':($overall_mark>=70?'Very Good':($overall_mark>=60?'Good':($overall_mark>=50?'Satisfactory':($overall_mark>=45?'Pass':'Fail'))))) : 'Not Awarded';
            $gc = $overall_mark!==null ? ($overall_mark>=50?'#166534':'#991b1b') : '#6b7280';
            if ($overall_mark!==null) { $grand_total+=$overall_mark; $grand_count++; }
          ?>
          <tr style="<?php echo $ei%2===0?'background:#f9fafb':''; ?>">
            <td style="padding:6px 8px;border-bottom:1px solid #e5e7eb;font-weight:600;"><?php echo ($ei+1).'. '.htmlspecialchars($enr_subj['subject_name']); ?></td>
            <?php foreach($sessions_ordered as $sess):
              $row=$subj_marks[$sess['session_id']]??null;
            ?>
            <td style="padding:6px 8px;border-bottom:1px solid #e5e7eb;text-align:center;font-weight:700;"><?php echo $row&&$row['marks']!==null ? $row['marks'] : '—'; ?></td>
            <?php endforeach; ?>
            <?php if(count($sessions_ordered)>1): ?>
              <td style="padding:6px 8px;border-bottom:1px solid #e5e7eb;text-align:center;font-weight:700;"><?php echo $avg!==null?$avg:'—'; ?></td>
            <?php endif; ?>
            <td style="padding:6px 8px;border-bottom:1px solid #e5e7eb;text-align:center;font-weight:800;color:<?php echo $gc; ?>;"><?php echo $grade; ?></td>
            <td style="padding:6px 8px;border-bottom:1px solid #e5e7eb;text-align:center;font-size:10px;color:#374151;"><?php
              $tinfo = $rc_teacher_map[$enr_subj['subject_id']] ?? null;
              echo $tinfo ? '<span title="'.htmlspecialchars($tinfo['full_name']).'">'.htmlspecialchars($tinfo['initials']).'</span>' : '—';
            ?></td>
            <td style="padding:6px 8px;border-bottom:1px solid #e5e7eb;color:#555;"><?php echo $remarks; ?></td>
          </tr>
          <?php endforeach; ?>
          <tr style="background:#0f2044;color:#fff;">
            <td style="padding:7px 8px;font-weight:700;" colspan="<?php echo 1+count($sessions_ordered)+(count($sessions_ordered)>1?1:0); ?>">
              TOTAL: <strong><?php echo round($grand_total,1); ?></strong> &nbsp;|&nbsp;
              AVERAGE: <strong><?php echo $grand_count>0?round($grand_total/$grand_count,1):'—'; ?></strong>
            </td>
            <td style="padding:7px 8px;" colspan="3">
              <?php if($rc_pos_class): ?><span>Class: <strong><?php echo $rc_pos_class; ?></strong></span><?php endif; ?>
              <?php if($rc_pos_stream): ?> &nbsp;|&nbsp; <span>Stream: <strong><?php echo $rc_pos_stream; ?></strong></span><?php endif; ?>
            </td>
          </tr>
        </tbody>
      </table>
      <?php endif; ?>
      <!-- Signature lines -->
      <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:20px;margin-top:24px;font-size:11px;">
        <div style="text-align:center;"><div style="border-top:1px solid #0f2044;padding-top:6px;margin-top:30px;">Class Teacher</div></div>
        <div style="text-align:center;"><div style="border-top:1px solid #0f2044;padding-top:6px;margin-top:30px;">Head Teacher</div></div>
        <div style="text-align:center;"><div style="border-top:1px solid #0f2044;padding-top:6px;margin-top:30px;">Parent / Guardian</div></div>
      </div>
      <!-- Footer -->
      <div style="text-align:center;margin-top:18px;font-size:10px;color:#9ca3af;border-top:1px solid #e5e7eb;padding-top:8px;">
        Powered by <strong>dSchools</strong> &nbsp;·&nbsp; © <?php echo date('Y'); ?> <?php echo $school_nm; ?>
      </div>
    </div>
    <!-- Print button -->
    <div style="text-align:center;margin-top:14px;" class="no-print">
      <button class="btn btn-primary" onclick="window.print()"><i class="fas fa-print"></i> Print Report Card</button>
      <a href="dashboard.php?tab=report_cards&rc_class=<?php echo $rc_class_id; ?>&rc_stream=<?php echo $rc_stream_id; ?>&rc_term=<?php echo $rc_term_id; ?>" class="btn btn-outline" style="margin-left:8px;"><i class="fas fa-arrow-left"></i> Back to List</a>
    </div>
    <?php elseif($rc_class_id && empty($rc_students)): ?>
      <div class="card"><div class="card-body" style="text-align:center;color:var(--g3);padding:32px;">No students found in this class/stream.</div></div>
    <?php elseif(!$rc_class_id): ?>
      <div class="card"><div class="card-body" style="text-align:center;color:var(--g3);padding:32px;"><i class="fas fa-file-invoice" style="font-size:36px;color:var(--g2);display:block;margin-bottom:10px;"></i>Select a class and term above to generate report cards.</div></div>
    <?php endif; ?>

    <?php // ════════════════ SETTINGS ════════════════
    elseif ($active_tab === 'settings'): ?>

    <!-- Change Password Modal -->
    <div id="pw_modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:900;align-items:center;justify-content:center;">
      <div style="background:#fff;border-radius:16px;padding:28px;width:100%;max-width:400px;box-shadow:0 20px 60px rgba(0,0,0,.3);">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:18px;">
          <h3 style="font-size:16px;font-weight:700;color:var(--navy);margin:0;"><i class="fas fa-key" style="color:var(--blue);margin-right:8px;"></i>Change Password</h3>
          <button onclick="document.getElementById('pw_modal').style.display='none'" style="background:none;border:none;font-size:22px;cursor:pointer;color:var(--g3);">&times;</button>
        </div>
        <form method="POST" autocomplete="off">
          <input type="hidden" name="action" value="change_own_password"/>
          <div class="fg"><label>Current Password</label><input type="password" name="old_password" required autocomplete="current-password" placeholder="Enter current password"/></div>
          <div class="fg"><label>New Password</label>
            <input type="password" name="new_password" required autocomplete="new-password" placeholder="Min 6 characters" oninput="checkPwHint(this,'cpw_hint')"/>
            <div class="pw-hint" id="cpw_hint"></div>
          </div>
          <div class="fg"><label>Confirm New Password</label><input type="password" name="conf_password" required autocomplete="new-password" placeholder="Repeat new password"/></div>
          <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;margin-top:4px;"><i class="fas fa-key"></i> Update Password</button>
        </form>
      </div>
    </div>

    <!-- Profile Photo Modal -->
    <div id="photo_modal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:900;align-items:center;justify-content:center;">
      <div style="background:#fff;border-radius:16px;padding:28px;width:100%;max-width:420px;box-shadow:0 20px 60px rgba(0,0,0,.3);">
        <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:18px;">
          <h3 style="font-size:16px;font-weight:700;color:var(--navy);margin:0;"><i class="fas fa-camera" style="color:var(--blue);margin-right:8px;"></i>Update Profile Photo</h3>
          <button onclick="document.getElementById('photo_modal').style.display='none'" style="background:none;border:none;font-size:22px;cursor:pointer;color:var(--g3);">&times;</button>
        </div>
        <form method="POST" enctype="multipart/form-data" autocomplete="off">
          <input type="hidden" name="action" value="update_admin_photo"/>
          <input type="hidden" name="admin_camera_data" id="adm_cam_data"/>
          <div class="photo-tabs">
            <button type="button" class="ptab active" onclick="setPhotoMode('adm','upload',event)"><i class="fas fa-upload"></i> Upload</button>
            <button type="button" class="ptab" onclick="setPhotoMode('adm','camera',event)"><i class="fas fa-camera"></i> Camera</button>
          </div>
          <div id="adm_upload_area" class="upload-box" style="margin-top:8px;">
            <input type="file" name="admin_photo" accept="image/*" onchange="previewPhoto(event,'adm_prev')"/>
            <i class="fas fa-user-circle"></i><p><strong>Click to upload</strong> photo (JPG/PNG)</p>
            <img class="preview-circle" id="adm_prev" src="" alt=""/>
          </div>
          <div id="adm_camera_area" style="display:none;margin-top:8px;">
            <div id="adm_native_capture" style="display:none;">
              <div class="upload-box" style="border-color:var(--green);">
                <input type="file" name="admin_photo" accept="image/*" capture="user" onchange="previewPhoto(event,'adm_prev')"/>
                <i class="fas fa-camera" style="color:var(--green);"></i><p style="color:var(--green);"><strong>Tap to open camera</strong></p>
                <img class="preview-circle" id="adm_cam_native_prev" src="" alt=""/>
              </div>
            </div>
            <div id="adm_stream_area">
              <div class="cam-wrap"><video id="adm_video" autoplay playsinline muted></video></div>
              <img class="preview-circle" id="adm_cam_preview" src="" alt="" style="display:none;margin:8px auto;"/>
              <div class="cam-btns">
                <button type="button" class="cam-btn snap" id="adm_snap_btn" onclick="snapCam('adm','adm_cam_data')" style="display:none;"><i class="fas fa-camera"></i> Snap</button>
                <button type="button" class="cam-btn retake" id="adm_retake_btn" onclick="retakeCam('adm')" style="display:none;"><i class="fas fa-redo"></i> Retake</button>
              </div>
            </div>
          </div>
          <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;margin-top:12px;"><i class="fas fa-save"></i> Save Photo</button>
        </form>
      </div>
    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;align-items:start;">

      <!-- School Details -->
      <div class="card">
        <div class="card-head" style="display:flex;align-items:center;justify-content:space-between;">
          <h2><i class="fas fa-school"></i> School Details</h2>
          <button class="btn btn-outline btn-sm" onclick="toggleSettingsEdit()"><i class="fas fa-edit"></i> Edit</button>
        </div>

        <!-- Display view -->
        <div class="card-body" id="settings_display">
          <?php if(!empty($school['badge'])): ?>
            <img src="../../../<?php echo htmlspecialchars($school['badge']); ?>" style="height:60px;object-fit:contain;display:block;margin-bottom:12px;" alt="Badge" onerror="this.style.display='none'"/>
          <?php endif; ?>
          <div style="font-size:20px;font-weight:800;color:var(--navy);margin-bottom:4px;"><?php echo htmlspecialchars($school['school_name']??''); ?></div>
          <?php if(!empty($school['motto'])): ?>
            <div style="font-style:italic;color:var(--g3);font-size:13px;margin-bottom:6px;">"<?php echo htmlspecialchars($school['motto']); ?>"</div>
          <?php endif; ?>
          <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:12px;font-size:12px;">
            <div style="background:var(--g1);padding:8px 10px;border-radius:8px;"><div style="color:var(--g3);font-size:10px;font-weight:700;text-transform:uppercase;">Location</div><div style="font-weight:600;color:var(--navy);"><?php echo htmlspecialchars($school['location']??'—'); ?></div></div>
            <div style="background:var(--g1);padding:8px 10px;border-radius:8px;"><div style="color:var(--g3);font-size:10px;font-weight:700;text-transform:uppercase;">P.O. Box</div><div style="font-weight:600;color:var(--navy);"><?php echo htmlspecialchars($school['p_o_box']??'—'); ?></div></div>
            <div style="background:var(--g1);padding:8px 10px;border-radius:8px;grid-column:1/-1;"><div style="color:var(--g3);font-size:10px;font-weight:700;text-transform:uppercase;">Student No. Prefix</div><div style="font-weight:600;color:var(--navy);"><?php echo htmlspecialchars(!empty($school['student_prefix'])?$school['student_prefix']:'Auto from school name'); ?></div></div>
          </div>
          <div style="display:flex;gap:8px;margin-top:16px;flex-wrap:wrap;">
            <button class="btn btn-primary btn-sm" onclick="document.getElementById('pw_modal').style.display='flex'">
              <i class="fas fa-key"></i> Change Password
            </button>
            <button class="btn btn-outline btn-sm" onclick="document.getElementById('photo_modal').style.display='flex'">
              <i class="fas fa-camera"></i> Update My Photo
            </button>
          </div>
        </div>

        <!-- Edit form (hidden) -->
        <div class="card-body" id="settings_edit" style="display:none;border-top:2px solid var(--bluelt);background:var(--g1);">
          <form method="POST" enctype="multipart/form-data" autocomplete="off">
            <input type="hidden" name="action" value="save_settings"/>
            <div class="fg"><label>School Name <span class="req">*</span></label><input type="text" name="school_name" value="<?php echo htmlspecialchars($school['school_name']??''); ?>" required/></div>
            <div class="fg"><label>Motto</label><input type="text" name="motto" value="<?php echo htmlspecialchars($school['motto']??''); ?>"/></div>
            <div class="fg-row" style="display:grid;grid-template-columns:1fr 1fr;gap:10px;">
              <div class="fg"><label>P.O. Box</label><input type="text" name="p_o_box" value="<?php echo htmlspecialchars($school['p_o_box']??''); ?>"/></div>
              <div class="fg"><label>Location</label><input type="text" name="location" value="<?php echo htmlspecialchars($school['location']??''); ?>"/></div>
            </div>
            <div class="fg"><label>Student Number Prefix</label>
              <input type="text" name="student_prefix" maxlength="10" placeholder="e.g. BPS, MHS" value="<?php echo htmlspecialchars($school['student_prefix']??''); ?>"/>
              <div class="pw-hint">Used in: <strong>PREFIX/STREAM/CLASS/YEAR/001</strong></div>
            </div>
            <div class="fg"><label>School Badge</label>
              <?php if(!empty($school['badge'])): ?>
                <div style="margin-bottom:6px;display:flex;align-items:center;gap:8px;"><img src="../../../<?php echo htmlspecialchars($school['badge']); ?>" style="height:40px;object-fit:contain;" onerror="this.style.display='none'"/><span style="font-size:11px;color:var(--g3);">Current</span></div>
              <?php endif; ?>
              <div class="upload-box">
                <input type="file" name="school_badge" accept="image/*" onchange="previewPhoto(event,'badge_prev')"/>
                <i class="fas fa-image"></i><p><strong>Click to upload</strong> new badge</p>
                <img class="preview-circle" id="badge_prev" src="" alt="" style="border-radius:0;"/>
              </div>
            </div>
            <div style="display:flex;gap:8px;margin-top:4px;">
              <button type="submit" class="btn btn-primary" style="flex:1;justify-content:center;"><i class="fas fa-save"></i> Save</button>
              <button type="button" class="btn btn-outline" onclick="toggleSettingsEdit()" style="flex:1;justify-content:center;">Cancel</button>
            </div>
          </form>
        </div>
      </div>

      <!-- Right column: Terms -->
      <div class="card">
        <div class="card-head"><h2><i class="fas fa-calendar"></i> Academic Terms</h2></div>
        <div class="card-body">
          <!-- Current term highlight -->
          <?php if($current_term): ?>
          <div style="background:linear-gradient(135deg,var(--navy),var(--navy2));color:#fff;border-radius:10px;padding:14px 16px;margin-bottom:16px;">
            <div style="font-size:10px;color:rgba(255,255,255,.5);text-transform:uppercase;letter-spacing:.05em;margin-bottom:2px;">Current Term</div>
            <div style="font-size:18px;font-weight:800;"><?php echo htmlspecialchars($current_term['term_name'].' — '.$current_term['academic_year']); ?></div>
            <?php if($current_term['start_date']): ?>
              <div style="font-size:11px;color:rgba(255,255,255,.6);margin-top:4px;">
                <?php echo date('d M Y',strtotime($current_term['start_date'])); ?> → <?php echo $current_term['end_date']?date('d M Y',strtotime($current_term['end_date'])):'Ongoing'; ?>
              </div>
            <?php endif; ?>
          </div>
          <?php endif; ?>

          <!-- Term list -->
          <?php foreach($terms as $t): ?>
          <div style="display:flex;align-items:center;gap:8px;padding:9px 0;border-bottom:1px solid var(--g2);">
            <div style="flex:1;min-width:0;">
              <div style="font-size:13px;font-weight:700;color:var(--navy);"><?php echo htmlspecialchars($t['term_name'].' '.$t['academic_year']); ?>
                <?php if($t['is_current']): ?><span class="pill pill-green" style="margin-left:6px;font-size:9px;">Current</span><?php endif; ?></div>
              <?php if($t['start_date']): ?><div style="font-size:10px;color:var(--g3);"><?php echo date('d M Y',strtotime($t['start_date'])); ?> → <?php echo $t['end_date']?date('d M Y',strtotime($t['end_date'])):'?'; ?></div><?php endif; ?>
            </div>
            <?php if(!$t['is_current']): ?>
            <form method="POST" style="display:inline;">
              <input type="hidden" name="action" value="set_current_term"/>
              <input type="hidden" name="term_id" value="<?php echo $t['term_id']; ?>"/>
              <button type="submit" class="btn btn-outline btn-sm" style="font-size:10px;padding:4px 8px;">Set Current</button>
            </form>
            <?php endif; ?>
            <form method="POST" onsubmit="return confirm('Delete this term?')" style="display:inline;">
              <input type="hidden" name="action" value="delete_term"/>
              <input type="hidden" name="term_id" value="<?php echo $t['term_id']; ?>"/>
              <button type="submit" class="btn btn-danger btn-sm" style="padding:4px 8px;"><i class="fas fa-trash"></i></button>
            </form>
          </div>
          <?php endforeach; ?>
          <?php if(empty($terms)): ?><p style="color:var(--g3);font-size:13px;text-align:center;padding:16px 0;">No terms yet.</p><?php endif; ?>

          <!-- Add term form -->
          <div style="margin-top:14px;background:var(--g1);border-radius:10px;padding:14px;">
            <div style="font-size:11px;font-weight:700;color:var(--navy);text-transform:uppercase;letter-spacing:.04em;margin-bottom:10px;">Add New Term</div>
            <form method="POST" autocomplete="off">
              <input type="hidden" name="action" value="save_term"/>
              <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;">
                <div class="fg" style="margin:0;"><label style="font-size:10px;">Term</label>
                  <select name="term_name"><option>Term 1</option><option>Term 2</option><option>Term 3</option></select>
                </div>
                <div class="fg" style="margin:0;"><label style="font-size:10px;">Year</label>
                  <input type="number" name="academic_year" value="<?php echo date('Y'); ?>" min="2020" max="2040"/>
                </div>
                <div class="fg" style="margin:0;"><label style="font-size:10px;">Start Date</label><input type="date" name="start_date"/></div>
                <div class="fg" style="margin:0;"><label style="font-size:10px;">End Date</label><input type="date" name="end_date"/></div>
              </div>
              <button type="submit" class="btn btn-success btn-sm" style="margin-top:10px;width:100%;justify-content:center;"><i class="fas fa-plus"></i> Add Term</button>
            </form>
          </div>
        </div>
      </div>
    </div>

    <?php endif; ?>

  </main>
</div>

<!-- ── VIEW STUDENT MODAL ── -->
<div class="modal-overlay" id="viewStudentModal">
  <div class="modal" style="max-width:580px;">
    <h3>Student Profile <button class="modal-close" onclick="closeModal('viewStudentModal')">×</button></h3>
    <!-- Photo + basic info -->
    <div style="display:flex;gap:16px;align-items:flex-start;margin-bottom:16px;">
      <div style="flex-shrink:0;">
        <img id="vs_photo" src="" alt="" style="width:90px;height:90px;object-fit:cover;border:2px solid var(--blue);display:none;"/>
        <div id="vs_avatar_icon" style="width:90px;height:90px;background:var(--g2);display:flex;align-items:center;justify-content:center;"><i class="fas fa-user" style="font-size:32px;color:var(--g3);"></i></div>
      </div>
      <div style="flex:1;">
        <h4 id="vs_name" style="font-size:17px;font-weight:800;color:var(--navy);margin-bottom:2px;"></h4>
        <div id="vs_number" style="font-size:12px;color:var(--g3);margin-bottom:8px;"></div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:7px;font-size:12px;">
          <div style="background:var(--g1);padding:8px;border-radius:6px;"><div style="color:var(--g3);font-size:10px;font-weight:700;text-transform:uppercase;">Class</div><div id="vs_class" style="font-weight:600;color:var(--navy);"></div></div>
          <div style="background:var(--g1);padding:8px;border-radius:6px;"><div style="color:var(--g3);font-size:10px;font-weight:700;text-transform:uppercase;">Stream</div><div id="vs_stream" style="font-weight:600;color:var(--navy);"></div></div>
          <div style="background:var(--g1);padding:8px;border-radius:6px;"><div style="color:var(--g3);font-size:10px;font-weight:700;text-transform:uppercase;">Date of Birth</div><div id="vs_dob" style="font-weight:600;color:var(--navy);"></div></div>
          <div style="background:var(--g1);padding:8px;border-radius:6px;"><div style="color:var(--g3);font-size:10px;font-weight:700;text-transform:uppercase;">Date Joined</div><div id="vs_joined" style="font-weight:600;color:var(--navy);"></div></div>
        </div>
      </div>
    </div>
    <!-- Tabs: Subjects / Results -->
    <div style="display:flex;gap:4px;border-bottom:2px solid var(--g2);margin-bottom:12px;">
      <button onclick="vsTab('subjects')" id="vsTabSubj" style="padding:7px 14px;border:none;background:none;font-family:'Manrope',sans-serif;font-size:12px;font-weight:700;color:var(--blue);border-bottom:2px solid var(--blue);margin-bottom:-2px;cursor:pointer;"><i class="fas fa-book"></i> Subjects</button>
      <button onclick="vsTab('results')"  id="vsTabRes"  style="padding:7px 14px;border:none;background:none;font-family:'Manrope',sans-serif;font-size:12px;font-weight:700;color:var(--g3);border-bottom:2px solid transparent;margin-bottom:-2px;cursor:pointer;"><i class="fas fa-chart-bar"></i> Results</button>
    </div>
    <div id="vs_subjects_pane">
      <div id="vs_subjects_list" style="display:flex;flex-wrap:wrap;gap:6px;min-height:40px;"></div>
    </div>
    <div id="vs_results_pane" style="display:none;">
      <div id="vs_results_list"></div>
    </div>
    <!-- Actions -->
    <div style="display:flex;gap:8px;margin-top:16px;">
      <button class="btn btn-outline" style="flex:1;justify-content:center;" onclick="closeModal('viewStudentModal');openEditStudent(window._vsData)"><i class="fas fa-edit"></i> Edit</button>
      <form method="POST" style="flex:1;" onsubmit="return confirm('Delete this student?')">
        <input type="hidden" name="action" value="delete_student"/>
        <input type="hidden" name="student_id" id="vs_del_id"/>
        <button type="submit" class="btn btn-danger" style="width:100%;justify-content:center;"><i class="fas fa-trash"></i> Delete</button>
      </form>
    </div>
  </div>
</div>

<!-- ── VIEW TEACHER MODAL ── -->
<div class="modal-overlay" id="viewTeacherModal">
  <div class="modal" style="max-width:560px;">
    <h3>Teacher Profile <button class="modal-close" onclick="closeModal('viewTeacherModal')">×</button></h3>
    <div style="display:flex;gap:16px;align-items:flex-start;margin-bottom:16px;">
      <div style="flex-shrink:0;">
        <img id="vt_photo" src="" alt="" style="width:90px;height:90px;object-fit:cover;border-radius:50%;border:2px solid var(--blue);display:none;"/>
        <div id="vt_avatar_icon" style="width:90px;height:90px;border-radius:50%;background:var(--g2);display:flex;align-items:center;justify-content:center;"><i class="fas fa-user" style="font-size:32px;color:var(--g3);"></i></div>
      </div>
      <div style="flex:1;">
        <h4 id="vt_name" style="font-size:17px;font-weight:800;color:var(--navy);margin-bottom:2px;"></h4>
        <div id="vt_number" style="font-size:12px;color:var(--g3);margin-bottom:8px;"></div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:7px;font-size:12px;">
          <div style="background:var(--g1);padding:8px;border-radius:6px;"><div style="color:var(--g3);font-size:10px;font-weight:700;text-transform:uppercase;">Email</div><div id="vt_email" style="font-weight:600;color:var(--navy);word-break:break-all;"></div></div>
          <div style="background:var(--g1);padding:8px;border-radius:6px;"><div style="color:var(--g3);font-size:10px;font-weight:700;text-transform:uppercase;">Phone</div><div id="vt_phone" style="font-weight:600;color:var(--navy);"></div></div>
        </div>
      </div>
    </div>
    <div style="font-size:12px;font-weight:700;color:var(--navy);text-transform:uppercase;letter-spacing:.05em;margin-bottom:8px;"><i class="fas fa-chalkboard"></i> Teaching Assignments</div>
    <div id="vt_assignments" style="min-height:36px;"></div>
    <div style="display:flex;gap:8px;margin-top:16px;">
      <button class="btn btn-outline" style="flex:1;justify-content:center;" onclick="closeModal('viewTeacherModal');openEditTeacher(window._vtData)"><i class="fas fa-edit"></i> Edit</button>
      <form method="POST" style="flex:1;" onsubmit="return confirm('Delete this teacher?')">
        <input type="hidden" name="action" value="delete_teacher"/>
        <input type="hidden" name="teacher_id" id="vt_del_id"/>
        <button type="submit" class="btn btn-danger" style="width:100%;justify-content:center;"><i class="fas fa-trash"></i> Delete</button>
      </form>
    </div>
  </div>
</div>

<!-- ── EDIT STUDENT MODAL ── -->
<div class="modal-overlay" id="editStudentModal">
  <div class="modal" style="max-width:560px;">
    <h3>Edit Student <button class="modal-close" onclick="closeModal('editStudentModal')">×</button></h3>
    <form method="POST" enctype="multipart/form-data" autocomplete="off">
      <input type="hidden" name="action" value="edit_student"/>
      <input type="hidden" name="student_id" id="edit_stu_id"/>
      <input type="hidden" name="edit_stu_camera_data" id="edit_stu_cam_data"/>
      <!-- Current photo preview -->
      <div style="text-align:center;margin-bottom:14px;">
        <img id="edit_stu_cur_photo" src="" alt="" style="width:72px;height:72px;object-fit:cover;border:2px solid var(--blue);display:none;"/>
        <div id="edit_stu_no_photo" style="width:72px;height:72px;background:var(--g2);display:inline-flex;align-items:center;justify-content:center;"><i class="fas fa-user" style="font-size:24px;color:var(--g3);"></i></div>
        <div style="font-size:11px;color:var(--g3);margin-top:4px;">Current photo</div>
      </div>
      <div class="form-grid">
        <div class="fg"><label>First Name</label><input type="text" name="first_name" id="edit_stu_first" required/></div>
        <div class="fg"><label>Last Name</label><input type="text" name="last_name" id="edit_stu_last" required/></div>
        <div class="fg"><label>Date of Birth</label><input type="date" name="date_of_birth" id="edit_stu_dob"/></div>
        <div class="fg"><label>Class</label>
          <select name="class_id" id="edit_stu_class" onchange="loadStreams('edit_stu_stream','edit_stu_class')">
            <?php foreach($classes as $cl): ?><option value="<?php echo $cl['class_id']; ?>"><?php echo htmlspecialchars($cl['class_name']); ?></option><?php endforeach; ?>
          </select>
        </div>
        <div class="fg"><label>Stream</label>
          <select name="stream_id" id="edit_stu_stream"><option value="">— None —</option></select>
        </div>
        <div class="fg full"><label>Update Photo <small style="font-weight:400;text-transform:none;font-size:10px;color:var(--g3);">(optional — leave blank to keep current)</small></label>
          <div class="photo-tabs">
            <button type="button" class="ptab active" onclick="setPhotoMode('edit_stu','upload',event)"><i class="fas fa-upload"></i> Upload</button>
            <button type="button" class="ptab" onclick="setPhotoMode('edit_stu','camera',event)"><i class="fas fa-camera"></i> Camera</button>
          </div>
          <div id="edit_stu_upload_area" class="upload-box" style="margin-top:6px;">
            <input type="file" name="edit_stu_photo" accept="image/*" onchange="previewPhoto(event,'edit_stu_new_prev')"/>
            <i class="fas fa-image"></i><p><strong>Click to choose</strong> new photo</p>
            <img class="preview-circle" id="edit_stu_new_prev" src="" alt=""/>
          </div>
          <div id="edit_stu_camera_area" style="display:none;">
            <div id="edit_stu_native_capture" style="display:none;">
              <div class="upload-box" style="border-color:var(--green);">
                <input type="file" name="edit_stu_photo" accept="image/*" capture="user" onchange="previewPhoto(event,'edit_stu_new_prev')"/>
                <i class="fas fa-camera" style="color:var(--green);"></i><p style="color:var(--green);"><strong>Tap to open camera</strong></p>
              </div>
            </div>
            <div id="edit_stu_stream_area">
              <div class="cam-wrap"><video id="edit_stu_video" autoplay playsinline muted></video></div>
              <img class="preview-circle" id="edit_stu_cam_preview" src="" alt="" style="display:none;margin:8px auto;"/>
              <div class="cam-btns">
                <button type="button" class="cam-btn snap" id="edit_stu_snap_btn" onclick="snapCam('edit_stu','edit_stu_cam_data')" style="display:none;"><i class="fas fa-camera"></i> Snap</button>
                <button type="button" class="cam-btn retake" id="edit_stu_retake_btn" onclick="retakeCam('edit_stu')" style="display:none;"><i class="fas fa-redo"></i> Retake</button>
              </div>
            </div>
          </div>
        </div>
      </div>
      <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;margin-top:8px;"><i class="fas fa-save"></i> Save Changes</button>
    </form>
  </div>
</div>

<!-- ── EDIT TEACHER MODAL ── -->
<div class="modal-overlay" id="editTeacherModal">
  <div class="modal" style="max-width:560px;">
    <h3>Edit Teacher <button class="modal-close" onclick="closeModal('editTeacherModal')">×</button></h3>
    <form method="POST" enctype="multipart/form-data" autocomplete="off">
      <input type="hidden" name="action" value="edit_teacher"/>
      <input type="hidden" name="teacher_id" id="edit_tch_id"/>
      <input type="hidden" name="edit_tch_camera_data" id="edit_tch_cam_data"/>
      <div style="text-align:center;margin-bottom:14px;">
        <img id="edit_tch_cur_photo" src="" alt="" style="width:72px;height:72px;object-fit:cover;border-radius:50%;border:2px solid var(--blue);display:none;"/>
        <div id="edit_tch_no_photo" style="width:72px;height:72px;border-radius:50%;background:var(--g2);display:inline-flex;align-items:center;justify-content:center;"><i class="fas fa-user" style="font-size:24px;color:var(--g3);"></i></div>
        <div style="font-size:11px;color:var(--g3);margin-top:4px;">Current photo</div>
      </div>
      <div class="form-grid">
        <div class="fg"><label>First Name</label><input type="text" name="first_name" id="edit_tch_first" required/></div>
        <div class="fg"><label>Last Name</label><input type="text" name="last_name" id="edit_tch_last" required/></div>
        <div class="fg"><label>Email</label><input type="email" name="email" id="edit_tch_email"/></div>
        <div class="fg"><label>Phone</label><input type="text" name="phone" id="edit_tch_phone"/></div>
        <div class="fg full"><label>Update Photo <small style="font-weight:400;text-transform:none;font-size:10px;color:var(--g3);">(optional)</small></label>
          <div class="photo-tabs">
            <button type="button" class="ptab active" onclick="setPhotoMode('edit_tch','upload',event)"><i class="fas fa-upload"></i> Upload</button>
            <button type="button" class="ptab" onclick="setPhotoMode('edit_tch','camera',event)"><i class="fas fa-camera"></i> Camera</button>
          </div>
          <div id="edit_tch_upload_area" class="upload-box" style="margin-top:6px;">
            <input type="file" name="edit_tch_photo" accept="image/*" onchange="previewPhoto(event,'edit_tch_new_prev')"/>
            <i class="fas fa-image"></i><p><strong>Click to choose</strong> new photo</p>
            <img class="preview-circle" id="edit_tch_new_prev" src="" alt=""/>
          </div>
          <div id="edit_tch_camera_area" style="display:none;">
            <div id="edit_tch_native_capture" style="display:none;">
              <div class="upload-box" style="border-color:var(--green);">
                <input type="file" name="edit_tch_photo" accept="image/*" capture="user" onchange="previewPhoto(event,'edit_tch_new_prev')"/>
                <i class="fas fa-camera" style="color:var(--green);"></i><p style="color:var(--green);"><strong>Tap to open camera</strong></p>
              </div>
            </div>
            <div id="edit_tch_stream_area">
              <div class="cam-wrap"><video id="edit_tch_video" autoplay playsinline muted></video></div>
              <img class="preview-circle" id="edit_tch_cam_preview" src="" alt="" style="display:none;margin:8px auto;"/>
              <div class="cam-btns">
                <button type="button" class="cam-btn snap" id="edit_tch_snap_btn" onclick="snapCam('edit_tch','edit_tch_cam_data')" style="display:none;"><i class="fas fa-camera"></i> Snap</button>
                <button type="button" class="cam-btn retake" id="edit_tch_retake_btn" onclick="retakeCam('edit_tch')" style="display:none;"><i class="fas fa-redo"></i> Retake</button>
              </div>
            </div>
          </div>
        </div>
      </div>
      <button type="submit" class="btn btn-primary" style="width:100%;justify-content:center;margin-top:8px;"><i class="fas fa-save"></i> Save Changes</button>
    </form>
  </div>
</div>

<!-- Sidebar overlay for mobile -->
<div id="sidebarOverlay" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:140;" onclick="closeSidebar()"></div>

<script>
// ── DATA FROM PHP ──
const streamsData   = <?php echo json_encode($streams); ?>;
const studentsData  = <?php echo json_encode($students); ?>;
const currentTerm   = <?php echo json_encode($current_term); ?>;
const allTerms      = <?php echo json_encode($terms); ?>;
const schoolPrefix  = <?php echo json_encode($school['student_prefix']??''); ?>;
const examSessions  = <?php echo json_encode($exam_sessions??[]); ?>;
const stuSubjMap    = <?php echo json_encode($stu_subjects_map); ?>;   // {student_id: [subj_name,...]}
const stuResultsMap = <?php echo json_encode($results_map); ?>;         // {student_id: [{subject_name,marks,grade,term_id},...]}
const tchAssignMap  = <?php echo json_encode($tch_assign_map); ?>;      // {teacher_id: [{class_name,stream_name,subject_name},...]}

// ── TAB NAVIGATION ──
function goTab(tab) {
  window.location.href = 'dashboard.php?tab=' + tab;
}

// ── SIDEBAR ──
document.getElementById('burgerBtn').addEventListener('click', () => {
  document.getElementById('sidebar').classList.toggle('open');
  document.getElementById('sidebarOverlay').style.display =
    document.getElementById('sidebar').classList.contains('open') ? 'block' : 'none';
});
function closeSidebar() {
  document.getElementById('sidebar').classList.remove('open');
  document.getElementById('sidebarOverlay').style.display = 'none';
}

// ── LOAD STREAMS FOR A CLASS SELECT ──
function loadStreams(streamSelectId, classSelectId) {
  const classId  = document.getElementById(classSelectId)?.value;
  const sel      = document.getElementById(streamSelectId);
  if (!sel) return;
  sel.innerHTML  = '<option value="">— None —</option>';
  streamsData.filter(s => s.class_id == classId).forEach(s => {
    const opt = document.createElement('option');
    opt.value = s.stream_id;
    opt.textContent = s.stream_name;
    sel.appendChild(opt);
  });
}

function loadMarksSubjects(classId) {
  const sel = document.getElementById('mk_subject');
  if (!sel || !classId) return;
  sel.innerHTML = '<option value="">Loading subjects…</option>';
  fetch(`dashboard.php?action=get_subjects_for_class&class_id=${classId}`)
    .then(r => r.json())
    .then(data => {
      sel.innerHTML = '<option value="">— Select Subject —</option>';
      if (!data.subjects || !data.subjects.length) {
        sel.innerHTML += '<option value="" disabled>No subjects assigned to this class yet</option>';
        return;
      }
      data.subjects.forEach(s => {
        const opt = document.createElement('option');
        opt.value = s.subject_id;
        opt.textContent = s.subject_name + (s.is_compulsory == 0 ? ' (Optional)' : '');
        sel.appendChild(opt);
      });
    })
    .catch(() => { sel.innerHTML = '<option value="">Error loading subjects</option>'; });
}

// ── MARKS TABLE ──
function loadMarksTable() {
  const classId   = document.getElementById('mk_class').value;
  const streamId  = document.getElementById('mk_stream').value;
  const subjectId = document.getElementById('mk_subject').value;
  const termId    = document.getElementById('mk_term').value;

  if (!classId || !subjectId) { alert('Please select a class and subject.'); return; }

  document.getElementById('mk_class_h').value   = classId;
  document.getElementById('mk_stream_h').value  = streamId;
  document.getElementById('mk_subject_h').value = subjectId;
  document.getElementById('mk_term_h').value    = termId;
  const sessionSel = document.getElementById('mk_session');
  document.getElementById('mk_session_h').value = sessionSel ? sessionSel.value : 0;

  const tbody = document.getElementById('marksTableBody');
  tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;color:var(--g3);padding:16px;">Loading…</td></tr>';
  document.getElementById('marksTableWrap').style.display = 'block';

  // Use AJAX to get students — avoids stale JS data issues
  fetch(`dashboard.php?action=get_students_for_marks&class_id=${classId}&stream_id=${streamId||0}`)
    .then(r=>r.json())
    .then(d=>{
      tbody.innerHTML = '';
      const students = d.students || [];
      if (!students.length) {
        tbody.innerHTML = '<tr><td colspan="5" style="text-align:center;color:var(--g3);padding:20px;">No students found in this class/stream.</td></tr>';
      } else {
        students.forEach((s,i)=>{
          const tr = document.createElement('tr');
          tr.innerHTML = `
            <td>${i+1}</td>
            <td><strong>${s.first_name} ${s.last_name}</strong></td>
            <td>${s.student_number}</td>
            <td><input type="number" name="marks[${s.student_id}]" class="marks-input" min="0" max="100" step="0.5" placeholder="0" oninput="autoGrade(this)"/></td>
            <td id="grade_${s.student_id}" style="font-weight:700;color:var(--navy);">—</td>`;
          tbody.appendChild(tr);
        });
      }
    })
    .catch(()=>{ tbody.innerHTML='<tr><td colspan="5" style="text-align:center;color:var(--red);padding:16px;">Failed to load students.</td></tr>'; });
}

function autoGrade(input) {
  const row = input.closest('tr');
  const stuId = input.name.match(/\d+/)[0];
  const m = parseFloat(input.value);
  let g = '—';
  if (!isNaN(m)) {
    if(m>=80) g='D1'; else if(m>=75) g='D2'; else if(m>=70) g='C3';
    else if(m>=65) g='C4'; else if(m>=60) g='C5'; else if(m>=55) g='C6';
    else if(m>=50) g='P7'; else if(m>=45) g='P8'; else g='F9';
  }
  const gCell = document.getElementById('grade_' + stuId);
  if (gCell) { gCell.textContent = g; gCell.style.color = m >= 50 ? 'var(--green)' : 'var(--red)'; }
}

// ── TABLE SEARCH ──
function searchTable(inputId, tableId) {
  const q = document.getElementById(inputId).value.toLowerCase().trim();
  document.querySelectorAll('#' + tableId + ' tbody tr').forEach(tr => {
    // Use data-search attribute if present (fast & image-safe), fall back to textContent
    const haystack = (tr.dataset.search || tr.textContent).toLowerCase();
    tr.style.display = (!q || haystack.includes(q)) ? '' : 'none';
  });
}

// ── IMAGE FALLBACK (fixes broken photo in lists) ──
function imgFallback(img) {
  img.onerror = null;               // prevent infinite loop
  img.style.display = 'none';       // hide broken img
  const icon = document.createElement('i');
  icon.className = 'fas fa-user';
  img.parentNode.appendChild(icon);
}

// ── PHOTO UPLOAD PREVIEW ──
function previewPhoto(e, previewId) {
  const f = e.target.files[0]; if (!f) return;
  const img = document.getElementById(previewId);
  if (!img) return;
  const reader = new FileReader();
  reader.onload = (ev) => {
    img.src = ev.target.result;
    img.style.display = 'block';
    // Also store as hidden field data for camera-data field if applicable
    const prefix = previewId.replace('_preview','').replace('_new_prev','');
    const camField = document.getElementById(prefix + '_cam_data') ||
                     document.getElementById(prefix + '_camera_data') ||
                     document.getElementById(prefix.replace('edit_','edit_') + '_cam_data');
    // Don't overwrite camera field — file upload goes via $_FILES, not base64
  };
  reader.readAsDataURL(f);
}

function showNativePreview(prefix) {
  // When native camera capture fires, show the preview img
  const prev = document.getElementById(prefix + '_native_preview');
  if (prev && prev.src) prev.style.display = 'block';
}

// ── CAMERA: detect HTTP vs HTTPS ──
// On HTTP (local IP on mobile), getUserMedia is blocked by browser security.
// We detect this and automatically use native <input capture> instead.
const cameraRefs = {};
// Detect mobile device
const isMobile = /Android|iPhone|iPad|iPod/i.test(navigator.userAgent);

function setPhotoMode(prefix, mode, event) {
  const uploadArea = document.getElementById(prefix + '_upload_area');
  const cameraArea = document.getElementById(prefix + '_camera_area');
  const nativeCap  = document.getElementById(prefix + '_native_capture');
  const streamArea = document.getElementById(prefix + '_stream_area');

  // Update tab highlight
  const ev = event || window.event;
  const clickedTab = ev && ev.target ? ev.target.closest('.ptab') : null;
  document.querySelectorAll('.ptab').forEach(b => {
    if (b.getAttribute('onclick') && b.getAttribute('onclick').includes("'" + prefix + "'")) b.classList.remove('active');
  });
  if (clickedTab) clickedTab.classList.add('active');

  if (mode === 'upload') {
    if (uploadArea) uploadArea.style.display = '';
    if (cameraArea) cameraArea.style.display = 'none';
    stopCam(prefix);
  } else {
    if (uploadArea) uploadArea.style.display = 'none';
    if (cameraArea) cameraArea.style.display = '';

    if (isMobile) {
      // Mobile: ALWAYS use native capture — works on HTTP, Android & iOS
      if (nativeCap)  nativeCap.style.display  = '';
      if (streamArea) streamArea.style.display = 'none';
    } else if (navigator.mediaDevices && navigator.mediaDevices.getUserMedia) {
      // Desktop with getUserMedia support
      if (nativeCap)  nativeCap.style.display  = 'none';
      if (streamArea) streamArea.style.display = '';
      startCam(prefix);
    } else {
      // Desktop without getUserMedia (HTTP) — fall back to native
      if (nativeCap)  nativeCap.style.display  = '';
      if (streamArea) streamArea.style.display = 'none';
    }
  }
}

function startCam(prefix) {
  const video    = document.getElementById(prefix + '_video');
  const snapBtn  = document.getElementById(prefix + '_snap_btn');
  if (!video) return;

  video.style.display = '';
  if (snapBtn) snapBtn.style.display = 'none';

  // Remove old error
  const oldErr = document.getElementById(prefix + '_cam_err');
  if (oldErr) oldErr.remove();

  if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
    _showCamErr(prefix, '⚠️ Camera not available. Use the Upload tab instead.');
    return;
  }

  // Try constraints: front cam ideal → front cam → any cam
  const constraints = [
    { video: { facingMode: { ideal: 'user' }, width: { ideal: 1280 }, height: { ideal: 720 } }, audio: false },
    { video: { facingMode: 'user' }, audio: false },
    { video: true, audio: false }
  ];

  function tryNext(i) {
    if (i >= constraints.length) {
      _showCamErr(prefix, '📷 Could not start camera. Try the Upload tab.');
      return;
    }
    navigator.mediaDevices.getUserMedia(constraints[i])
      .then(stream => {
        stopCam(prefix);
        cameraRefs[prefix] = stream;
        video.srcObject = stream;
        video.setAttribute('playsinline', '');
        video.setAttribute('muted', '');
        video.play().catch(() => {});
        if (snapBtn) snapBtn.style.display = '';
      })
      .catch(err => {
        if (err.name === 'NotAllowedError' || err.name === 'PermissionDeniedError') {
          _showCamErr(prefix, '🚫 Camera permission denied. Allow camera access in your browser settings.');
        } else if (err.name === 'NotFoundError') {
          _showCamErr(prefix, '📷 No camera found on this device. Use the Upload tab.');
        } else {
          tryNext(i + 1);
        }
      });
  }
  tryNext(0);
}

function _showCamErr(prefix, msg) {
  const area = document.getElementById(prefix + '_camera_area');
  if (!area) return;
  const old = document.getElementById(prefix + '_cam_err');
  if (old) old.remove();
  const div = document.createElement('div');
  div.id = prefix + '_cam_err';
  div.style.cssText = 'background:#fee2e2;color:#991b1b;border:1px solid #fca5a5;border-radius:8px;padding:10px 13px;font-size:12px;margin-top:8px;text-align:center;line-height:1.6;';
  div.textContent = msg;
  area.appendChild(div);
}

function snapCam(prefix, dataFieldId) {
  const video = document.getElementById(prefix + '_video');
  if (!video || !video.videoWidth) {
    alert('Camera not ready yet. Please wait a moment.');
    return;
  }
  const canvas = document.createElement('canvas');
  canvas.width  = video.videoWidth;
  canvas.height = video.videoHeight;
  canvas.getContext('2d').drawImage(video, 0, 0);
  const dataUrl = canvas.toDataURL('image/jpeg', 0.88);

  const dataField = document.getElementById(dataFieldId);
  if (dataField) dataField.value = dataUrl;

  // Show snapshot preview
  const prev = document.getElementById(prefix + '_cam_preview');
  if (prev) { prev.src = dataUrl; prev.style.display = 'block'; }

  video.style.display = 'none';
  const snapBtn   = document.getElementById(prefix + '_snap_btn');
  const retakeBtn = document.getElementById(prefix + '_retake_btn');
  if (snapBtn)   snapBtn.style.display   = 'none';
  if (retakeBtn) retakeBtn.style.display = '';
  stopCam(prefix);
}

function retakeCam(prefix) {
  const prev      = document.getElementById(prefix + '_cam_preview');
  const video     = document.getElementById(prefix + '_video');
  const retakeBtn = document.getElementById(prefix + '_retake_btn');
  const oldErr    = document.getElementById(prefix + '_cam_err');
  if (prev)    { prev.style.display = 'none'; prev.src = ''; }
  if (video)     video.style.display = '';
  if (retakeBtn) retakeBtn.style.display = 'none';
  if (oldErr)    oldErr.remove();
  const camData = document.getElementById(prefix + '_cam_data');
  if (camData) camData.value = '';
  startCam(prefix);
}

function stopCam(prefix) {
  if (cameraRefs[prefix]) {
    cameraRefs[prefix].getTracks().forEach(t => t.stop());
    delete cameraRefs[prefix];
  }
}
window.addEventListener('beforeunload', () => Object.keys(cameraRefs).forEach(stopCam));

// Close overlay modals on backdrop click
['pw_modal','photo_modal'].forEach(id => {
  const el = document.getElementById(id);
  if (el) el.addEventListener('click', e => { if(e.target===el) el.style.display='none'; });
});

// ── MODALS ──
function openEditStudent(s) {
  document.getElementById('edit_stu_id').value    = s.student_id;
  document.getElementById('edit_stu_first').value = s.first_name;
  document.getElementById('edit_stu_last').value  = s.last_name;
  document.getElementById('edit_stu_dob').value   = s.date_of_birth || '';
  document.getElementById('edit_stu_class').value = s.class_id;
  loadStreams('edit_stu_stream','edit_stu_class');
  setTimeout(() => { document.getElementById('edit_stu_stream').value = s.stream_id || ''; }, 100);
  // Show current photo in edit modal
  const ph = document.getElementById('edit_stu_cur_photo');
  const ic = document.getElementById('edit_stu_no_photo');
  if (s.photo) {
    ph.onload  = () => { ph.style.display='block'; ic.style.display='none'; };
    ph.onerror = () => { ph.style.display='none'; ic.style.display='inline-flex'; };
    ph.style.display = 'none'; ic.style.display = 'inline-flex';
    ph.src = getWebRoot() + s.photo;
  } else { ph.style.display='none'; ic.style.display='inline-flex'; }
  document.getElementById('edit_stu_cam_data').value = '';
  document.getElementById('editStudentModal').classList.add('show');
}

function openEditTeacher(t) {
  document.getElementById('edit_tch_id').value    = t.teacher_id;
  document.getElementById('edit_tch_first').value = t.first_name;
  document.getElementById('edit_tch_last').value  = t.last_name;
  document.getElementById('edit_tch_email').value = t.email || '';
  document.getElementById('edit_tch_phone').value = t.phone || '';
  const ph = document.getElementById('edit_tch_cur_photo');
  const ic = document.getElementById('edit_tch_no_photo');
  if (t.photo) {
    ph.onload  = () => { ph.style.display='block'; ic.style.display='none'; };
    ph.onerror = () => { ph.style.display='none'; ic.style.display='inline-flex'; };
    ph.style.display = 'none'; ic.style.display = 'inline-flex';
    ph.src = getWebRoot() + t.photo;
  } else { ph.style.display='none'; ic.style.display='inline-flex'; }
  document.getElementById('edit_tch_cam_data').value = '';
  document.getElementById('editTeacherModal').classList.add('show');
}

function closeModal(id) {
  document.getElementById(id).classList.remove('show');
}

// Close modal on overlay click
document.querySelectorAll('.modal-overlay').forEach(overlay => {
  overlay.addEventListener('click', e => { if(e.target === overlay) overlay.classList.remove('show'); });
});

// ── PRINT SECTION ──
function printSection(sectionId) {
  const el = document.getElementById(sectionId);
  el.style.display = 'block';
  window.print();
}

// ── PASSWORD HINT ──
function checkPwHint(input, hintId) {
  const h = document.getElementById(hintId), l = input.value.length;
  if(!l)     { h.textContent='Min 6 characters'; h.style.color='var(--g3)'; }
  else if(l<6){ h.textContent='⚠ Too short'; h.style.color='var(--red)'; }
  else        { h.textContent='✅ Good'; h.style.color='var(--green)'; }
}

// ── LOAD RESULTS ──
function loadResults() {
  const classId  = document.getElementById('res_class').value;
  const streamId = document.getElementById('res_stream').value;
  const term     = document.getElementById('res_term').value;
  const className = document.getElementById('res_class').options[document.getElementById('res_class').selectedIndex]?.text||'';
  if (!classId || !term) { alert('Please select a class and term.'); return; }
  const el = document.getElementById('resultsContent');
  el.innerHTML = '<p style="text-align:center;padding:20px;color:var(--g3);">Loading…</p>';
  fetch(`dashboard.php?action=get_results&class_id=${classId}&stream_id=${streamId}&term_id=${term}`)
    .then(r=>r.json())
    .then(d=>{
      const rows = d.rows || [];
      if (!rows.length) { el.innerHTML='<p style="text-align:center;padding:24px;color:var(--g3);">No results found for this selection. Award marks first.</p>'; return; }
      // Group by student
      const byStudent = {};
      rows.forEach(r=>{ const k=r.student_number; if(!byStudent[k]) byStudent[k]={name:r.first_name+' '+r.last_name,num:r.student_number,subjects:[]}; byStudent[k].subjects.push(r); });
      let html = `<button class="btn btn-outline no-print" onclick="window.print()" style="margin-bottom:12px;"><i class="fas fa-print"></i> Print Results</button>`;
      html += '<div style="overflow-x:auto;">';
      // Build columns from unique subjects
      const allSubjects = [...new Set(rows.map(r=>r.subject_name))];
      html += `<table style="width:100%;border-collapse:collapse;font-size:12px;">
        <thead><tr style="background:var(--navy);color:#fff;">
          <th style="padding:8px;text-align:left;">#</th>
          <th style="padding:8px;text-align:left;">Name</th>
          <th style="padding:8px;text-align:left;">Reg No.</th>
          ${allSubjects.map(s=>`<th style="padding:8px;text-align:center;">${s}</th>`).join('')}
          <th style="padding:8px;text-align:center;">Total</th>
          <th style="padding:8px;text-align:center;">Avg</th>
        </tr></thead><tbody>`;
      let i=0;
      for(const [num,stu] of Object.entries(byStudent)) {
        i++;
        const subjMap = {}; stu.subjects.forEach(s=>{ subjMap[s.subject_name]={marks:s.marks,grade:s.grade}; });
        const marks   = allSubjects.map(s=>parseFloat(subjMap[s]?.marks||0));
        const total   = marks.reduce((a,b)=>a+b,0);
        const avg     = marks.length ? (total/marks.length).toFixed(1) : '—';
        html += `<tr style="${i%2===0?'background:var(--g1)':''}">
          <td style="padding:7px 8px;border-bottom:1px solid var(--g2);">${i}</td>
          <td style="padding:7px 8px;border-bottom:1px solid var(--g2);font-weight:600;">${stu.name}</td>
          <td style="padding:7px 8px;border-bottom:1px solid var(--g2);">${stu.num}</td>
          ${allSubjects.map(s=>{
            const r=subjMap[s]; const m=r?.marks??'—'; const g=r?.grade??'—';
            const col=parseFloat(m)>=50?'var(--green)':'var(--red)';
            return `<td style="padding:7px 8px;border-bottom:1px solid var(--g2);text-align:center;"><div style="font-weight:700;">${m}</div><div style="font-size:10px;color:${col};">${g}</div></td>`;
          }).join('')}
          <td style="padding:7px 8px;border-bottom:1px solid var(--g2);text-align:center;font-weight:700;">${total.toFixed(0)}</td>
          <td style="padding:7px 8px;border-bottom:1px solid var(--g2);text-align:center;font-weight:700;color:${parseFloat(avg)>=50?'var(--green)':'var(--red)'};">${avg}</td>
        </tr>`;
      }
      html += '</tbody></table></div>';
      el.innerHTML = html;
    })
    .catch(()=>{ el.innerHTML='<p style="color:var(--red);text-align:center;padding:20px;">Failed to load results.</p>'; });
}

// ── PRINT MARKING SHEET ──
function printMarkingSheet() {
  const className   = document.getElementById('mk_class').options[document.getElementById('mk_class').selectedIndex]?.text||'';
  const streamName  = document.getElementById('mk_stream').options[document.getElementById('mk_stream').selectedIndex]?.text||'All';
  const subjectName = document.getElementById('mk_subject').options[document.getElementById('mk_subject').selectedIndex]?.text||'';
  const term        = document.getElementById('mk_term').value;
  const rows = document.querySelectorAll('#marksTableBody tr');
  if (!rows.length) { alert('Load marking sheet first.'); return; }
  const win = window.open('','_blank');
  let html = `<!DOCTYPE html><html><head><title>Marking Sheet</title>
    <style>body{font-family:Arial,sans-serif;margin:20mm;}h2{font-size:16px;margin-bottom:4px;}p{font-size:12px;color:#555;margin-bottom:16px;}
    table{width:100%;border-collapse:collapse;font-size:12px;}th{background:#0f2044;color:#fff;padding:8px;text-align:left;}
    td{padding:8px;border-bottom:1px solid #ddd;}tr:nth-child(even){background:#f9fafb;}
    .marks-col{width:100px;border-bottom:2px solid #ccc;}
    .footer{margin-top:20px;text-align:center;font-size:10px;color:#aaa;border-top:1px solid #ddd;padding-top:8px;}
    @media print{@page{margin:15mm;}}</style></head><body>
    <h2><?php echo addslashes($school_nm); ?></h2>
    <p>Class: <strong>${className}</strong> &nbsp;|&nbsp; Stream: <strong>${streamName}</strong> &nbsp;|&nbsp; Subject: <strong>${subjectName}</strong> &nbsp;|&nbsp; Term: <strong>${term}</strong></p>
    <table><thead><tr><th>#</th><th>Student Name</th><th>Reg No.</th><th class="marks-col">Marks (0–100)</th><th>Grade</th></tr></thead><tbody>`;
  rows.forEach((tr,i)=>{
    const cells=tr.querySelectorAll('td');
    if(cells.length>=3) html+=`<tr><td>${i+1}</td><td>${cells[1].textContent.trim()}</td><td>${cells[2].textContent.trim()}</td><td style="border-bottom:2px solid #999;">&nbsp;</td><td>&nbsp;</td></tr>`;
  });
  html+=`</tbody></table><div class="footer">Powered by dSchools &nbsp;·&nbsp; <?php echo addslashes($school_nm); ?></div></body></html>`;
  win.document.write(html);
  win.document.close();
  win.focus();
  setTimeout(()=>win.print(),400);
}

// ── TOGGLE CLASS SUBJECTS PANEL ──
function toggleClassSubjects(classId) {
  const panel = document.getElementById('subj_panel_'+classId);
  if (panel) panel.style.display = panel.style.display==='none' ? '' : 'none';
}

// ── TOAST AUTO-DISMISS WITH BEEP ──
window.addEventListener('load', () => {
  const toast = document.getElementById('flashMsg');
  if (!toast) return;
  try {
    const ctx  = new (window.AudioContext||window.webkitAudioContext)();
    const osc  = ctx.createOscillator();
    const gain = ctx.createGain();
    osc.connect(gain); gain.connect(ctx.destination);
    osc.type = 'sine'; osc.frequency.value = 880;
    gain.gain.setValueAtTime(0.12, ctx.currentTime);
    gain.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.3);
    osc.start(); osc.stop(ctx.currentTime + 0.3);
  } catch(e){}
  setTimeout(() => {
    toast.style.transition='opacity .5s,transform .5s';
    toast.style.opacity='0'; toast.style.transform='translateX(60px)';
    setTimeout(()=>toast.remove(),500);
  }, 4000);
});

// ── COMPUTE WEB ROOT (works regardless of how deep the page is) ──
// dashboard.php lives at: /schools/{folder}/admin/dashboard.php
// So we go up 3 segments from the current URL to get the web root
function getWebRoot() {
  const parts = window.location.pathname.split('/');
  // Remove last 3 segments: dashboard.php, admin, {folder}  → gives /dSchools/ or /
  const rootParts = parts.slice(0, parts.length - 3);
  return window.location.origin + rootParts.join('/') + '/';
}

// ── VIEW STUDENT PROFILE ──
function openViewStudent(s) {
  window._vsData = s;
  const photoEl = document.getElementById('vs_photo');
  const iconEl  = document.getElementById('vs_avatar_icon');

  function showIcon() {
    photoEl.style.display = 'none';
    iconEl.style.display  = 'flex';
  }

  if (s.photo) {
    const url = getWebRoot() + s.photo;
    photoEl.onload  = () => { photoEl.style.display = 'block'; iconEl.style.display = 'none'; };
    photoEl.onerror = () => showIcon();
    photoEl.style.display = 'none'; // hide until loaded
    iconEl.style.display  = 'flex'; // show icon while loading
    photoEl.src = url;
  } else {
    showIcon();
  }
  document.getElementById('vs_name').textContent   = s.first_name + ' ' + s.last_name;
  document.getElementById('vs_number').textContent = 'Reg No: ' + s.student_number;
  document.getElementById('vs_class').textContent  = s.class_name || '—';
  document.getElementById('vs_stream').textContent = s.stream_name || '—';
  document.getElementById('vs_dob').textContent    = s.date_of_birth || '—';
  document.getElementById('vs_joined').textContent = s.date_joined || '—';
  document.getElementById('vs_del_id').value        = s.student_id;
  // Load subjects
  const subjList = stuSubjMap[s.student_id] || [];
  const subjEl = document.getElementById('vs_subjects_list');
  subjEl.innerHTML = subjList.length
    ? subjList.map(n=>`<span class="pill pill-blue" style="margin:2px;">${n}</span>`).join('')
    : '<span style="color:var(--g3);font-size:12px;">No subjects enrolled yet.</span>';
  // Load results
  const resArr = stuResultsMap[s.student_id] || [];
  const resEl  = document.getElementById('vs_results_list');
  if (!resArr.length) {
    resEl.innerHTML = '<p style="color:var(--g3);font-size:12px;text-align:center;padding:12px 0;">No results recorded yet.</p>';
  } else {
    // Group by term
    const byTerm = {};
    resArr.forEach(r => { (byTerm[r.term_id]||(byTerm[r.term_id]=[])).push(r); });
    resEl.innerHTML = Object.entries(byTerm).map(([term,rows])=>`
      <div style="margin-bottom:10px;">
        <div style="font-size:11px;font-weight:700;color:var(--navy);text-transform:uppercase;margin-bottom:4px;">Term ${term}</div>
        <table style="width:100%;border-collapse:collapse;font-size:12px;">
          <thead><tr style="background:var(--g1);">
            <th style="padding:5px 8px;text-align:left;border-bottom:1px solid var(--g2);">Subject</th>
            <th style="padding:5px 8px;text-align:center;border-bottom:1px solid var(--g2);">Marks</th>
            <th style="padding:5px 8px;text-align:center;border-bottom:1px solid var(--g2);">Grade</th>
          </tr></thead>
          <tbody>${rows.map(r=>`<tr>
            <td style="padding:5px 8px;border-bottom:1px solid var(--g2);">${r.subject_name}</td>
            <td style="padding:5px 8px;text-align:center;border-bottom:1px solid var(--g2);">${r.marks??'—'}</td>
            <td style="padding:5px 8px;text-align:center;border-bottom:1px solid var(--g2);font-weight:700;color:${parseFloat(r.marks)>=50?'var(--green)':'var(--red)'};">${r.grade??'—'}</td>
          </tr>`).join('')}</tbody>
        </table>
      </div>`).join('');
  }
  vsTab('subjects');
  document.getElementById('viewStudentModal').classList.add('show');
}

function vsTab(tab) {
  const isSubj = tab==='subjects';
  document.getElementById('vs_subjects_pane').style.display = isSubj?'':'none';
  document.getElementById('vs_results_pane').style.display  = isSubj?'none':'';
  const ts = document.getElementById('vsTabSubj');
  const tr = document.getElementById('vsTabRes');
  ts.style.color = isSubj?'var(--blue)':'var(--g3)';
  ts.style.borderBottomColor = isSubj?'var(--blue)':'transparent';
  tr.style.color = isSubj?'var(--g3)':'var(--blue)';
  tr.style.borderBottomColor = isSubj?'transparent':'var(--blue)';
}

// ── VIEW TEACHER PROFILE ──
function openViewTeacher(t) {
  window._vtData = t;
  const photoEl = document.getElementById('vt_photo');
  const iconEl  = document.getElementById('vt_avatar_icon');

  function showTchIcon() {
    photoEl.style.display = 'none';
    iconEl.style.display  = 'flex';
  }

  if (t.photo) {
    const url = getWebRoot() + t.photo;
    photoEl.onload  = () => { photoEl.style.display = 'block'; iconEl.style.display = 'none'; };
    photoEl.onerror = () => showTchIcon();
    photoEl.style.display = 'none';
    iconEl.style.display  = 'flex';
    photoEl.src = url;
  } else {
    showTchIcon();
  }
  document.getElementById('vt_name').textContent   = t.first_name + ' ' + t.last_name;
  document.getElementById('vt_number').textContent = 'Staff ID: ' + t.teacher_number;
  document.getElementById('vt_email').textContent  = t.email || '—';
  document.getElementById('vt_phone').textContent  = t.phone || '—';
  document.getElementById('vt_del_id').value        = t.teacher_id;
  // Assignments from PHP map
  const assigns = tchAssignMap[t.teacher_id] || [];
  const el = document.getElementById('vt_assignments');
  if (!assigns.length) {
    el.innerHTML = '<span style="color:var(--g3);font-size:12px;">No class/subject assignments yet.</span>';
  } else {
    el.innerHTML = assigns.map(a=>`
      <div style="display:inline-flex;align-items:center;gap:4px;padding:4px 10px;background:var(--bluelt);border-radius:6px;font-size:12px;margin:2px;color:var(--navy);">
        <i class="fas fa-door-open" style="color:var(--blue);font-size:10px;"></i>
        <strong>${a.class_name}</strong>${a.stream_name?' / '+a.stream_name:''} — ${a.subject_name}
      </div>`).join('');
  }
  document.getElementById('viewTeacherModal').classList.add('show');
}

// ── STUDENT CLASS CHANGED: load streams then generate number ──
function stuClassChanged() {
  const classId = document.getElementById('stu_class').value;
  const sel = document.getElementById('stu_stream');
  if (!sel) return;
  sel.innerHTML = '<option value="">— None / No Stream —</option>';
  streamsData
    .filter(s => String(s.class_id) === String(classId))
    .forEach(s => {
      const opt = document.createElement('option');
      opt.value = s.stream_id;
      opt.textContent = s.stream_name;
      sel.appendChild(opt);
    });
  // Load subjects for this class
  loadSubjectsForClass(classId);
  // Generate student number after a tick
  setTimeout(autoStudentNumber, 100);
}

// ── AUTO-GENERATE STUDENT NUMBER ──
function autoStudentNumber() {
  const classId  = document.getElementById('stu_class')?.value;
  const streamId = document.getElementById('stu_stream')?.value || '';
  const numField = document.getElementById('auto_student_number');
  const hint     = document.getElementById('stnum_hint');
  if (!classId || !numField) return;
  hint && (hint.textContent = 'Generating…');
  fetch(`dashboard.php?action=get_next_student_number&class_id=${classId}&stream_id=${streamId}`)
    .then(r=>r.json())
    .then(d=>{ numField.value = d.student_number; if(hint) hint.textContent = 'Auto-generated student number'; })
    .catch(()=>{ if(hint) hint.textContent = 'Could not auto-generate. Enter manually.'; numField.readOnly=false; });
}

// stuClassChanged() handles student registration stream loading + number gen

// ── STUDENT FILTER BY CLASS/STREAM ──
function filterStudentsByClass() {
  const classId = document.getElementById('filter_class').value;
  const streamSel = document.getElementById('filter_stream');
  streamSel.innerHTML = '<option value="">— All Streams —</option>';
  streamsData.filter(s=>s.class_id==classId).forEach(s=>{
    const o=document.createElement('option'); o.value=s.stream_id; o.textContent=s.stream_name; streamSel.appendChild(o);
  });
  filterStudentsTable();
}

function filterStudentsTable() {
  const classId  = document.getElementById('filter_class').value;
  const streamId = document.getElementById('filter_stream').value;
  const q = document.getElementById('stuSearch').value.toLowerCase().trim();
  document.querySelectorAll('#stuTable tbody tr').forEach(tr => {
    const hay = (tr.dataset.search || tr.textContent).toLowerCase();
    const matchQ      = !q || hay.includes(q);
    // class_id and stream_id embedded in data-search; use student data from PHP
    const matchClass  = !classId  || hay.includes(('class_id:'+classId).toLowerCase()) || true; // fallback: show all (filter via studentsData)
    tr.style.display = matchQ ? '' : 'none';
  });
  // Better: use studentsData JS array to filter by class+stream
  const rows = document.querySelectorAll('#stuTable tbody tr');
  const dataArr = studentsData;
  rows.forEach((tr, i) => {
    if (!dataArr[i]) return;
    const s = dataArr[i];
    const matchClass  = !classId  || s.class_id  == classId;
    const matchStream = !streamId || s.stream_id == streamId;
    const hay = (tr.dataset.search || '').toLowerCase();
    const matchQ = !q || hay.includes(q);
    tr.style.display = (matchClass && matchStream && matchQ) ? '' : 'none';
  });
}

// ── DOWNLOAD MARKING SHEET (CSV) ──
function downloadMarkingSheet() {
  const className   = document.getElementById('mk_class').options[document.getElementById('mk_class').selectedIndex]?.text || '';
  const streamName  = document.getElementById('mk_stream').options[document.getElementById('mk_stream').selectedIndex]?.text || 'All';
  const subjectName = document.getElementById('mk_subject').options[document.getElementById('mk_subject').selectedIndex]?.text || '';
  const term        = document.getElementById('mk_term').value;
  const rows = document.querySelectorAll('#marksTableBody tr');
  if (!rows.length) { alert('Load students first before downloading.'); return; }
  let csv = `dSchools Marking Sheet\nClass: ${className}  Stream: ${streamName}  Subject: ${subjectName}  Term: ${term}\n\n#,Student Name,Reg No.,Marks (0-100),Grade\n`;
  rows.forEach((tr,i)=>{
    const cells = tr.querySelectorAll('td');
    if (cells.length >= 3) csv += `${i+1},"${cells[1].textContent.trim()}","${cells[2].textContent.trim()}",,\n`;
  });
  const blob = new Blob([csv], {type:'text/csv'});
  const a = document.createElement('a');
  a.href = URL.createObjectURL(blob);
  a.download = `marking_sheet_${className}_${subjectName}_Term${term}.csv`.replace(/\s+/g,'_');
  a.click();
}

// ── STREAM CHANGE TRIGGERS STUDENT NUMBER ──
document.addEventListener('change', function(e) {
  if (e.target && e.target.id === 'stu_stream') autoStudentNumber();
});

// ── AUTO-GENERATE TEACHER NUMBER ──
(function() {
  const numField = document.getElementById('auto_teacher_number');
  if (!numField) return;
  fetch('dashboard.php?action=get_next_teacher_number')
    .then(r=>r.json())
    .then(d=>{ numField.value = d.teacher_number; document.getElementById('tnum_hint').textContent='Auto-generated staff number'; })
    .catch(()=>{ if(numField) { numField.readOnly=false; numField.placeholder='Enter manually'; } });
})();

// ── SUBJECT SEARCH ──
function filterSubjects() {
  const q = document.getElementById('subj_search').value.toLowerCase();
  document.querySelectorAll('#subj_table tbody tr').forEach(tr => {
    tr.style.display = (!q || (tr.dataset.name||'').includes(q)) ? '' : 'none';
  });
}

// ── SETTINGS: toggle school edit form ──
function toggleSettingsEdit() {
  const disp = document.getElementById('settings_display');
  const edit = document.getElementById('settings_edit');
  if (!disp || !edit) return;
  const isHidden = edit.style.display === 'none';
  disp.style.display = isHidden ? 'none' : '';
  edit.style.display = isHidden ? '' : 'none';
}
// Keep old name for compat
function toggleSchoolEdit() { toggleSettingsEdit(); }
// ── EXAMS: toggle custom name field ──
function toggleCustomName(val) {
  const w = document.getElementById('custom_name_wrap');
  if (w) w.style.display = val === 'OTHER' ? '' : 'none';
}

// ── DOWNLOADS: populate stream dropdown when class changes ──
function loadDlStreams() {
  const classId = document.getElementById('dl_class_sel')?.value;
  const sel     = document.getElementById('dl_stream_sel');
  if (!sel) return;
  sel.innerHTML = '<option value="">— All Streams —</option>';
  streamsData.filter(s => !classId || s.class_id == classId).forEach(s => {
    const o = document.createElement('option');
    o.value = s.stream_id; o.textContent = s.stream_name;
    sel.appendChild(o);
  });
}

// ── SUBJECTS DATA FROM PHP ──
const subjectsData = <?php
  // Pass all db subjects as JSON for JS to use
  $subj_js = [];
  foreach ($db_subjects as $s) {
      $subj_js[] = ['id' => (int)$s['subject_id'], 'name' => $s['subject_name'], 'level' => $s['level']];
  }
  echo json_encode($subj_js);
?>;

// ── LOAD SUBJECTS FOR CLASS (show checkboxes) ──
function loadSubjectsForClass(classId) {
  const wrap = document.getElementById('stu_subjects_wrap');
  const list = document.getElementById('stu_subjects_list');
  if (!wrap || !list || !classId) return;

  // Find class level from streamsData / classesData
  const classEl = document.getElementById('stu_class');
  const classText = classEl?.options[classEl.selectedIndex]?.text?.toLowerCase() || '';
  const schoolType = <?php echo json_encode(strtolower($school['school_type'] ?? 'secondary')); ?>;
  const isPrimary  = schoolType.includes('primary');

  // Determine curriculum group
  let subjects = [];
  if (isPrimary) {
    const isLower = /p[.\s]?[123]|primary.*(one|two|three|1|2|3)/i.test(classText);
    const lowerSubjects = ['English Language','Mathematics','Religious Education','Local Language','Creative Arts','Physical Education'];
    const upperSubjects = ['English Language','Mathematics','Science','Social Studies','Religious Education (CRE)','Agriculture','Creative Arts','Physical Education','Local Language'];
    subjects = isLower ? lowerSubjects : upperSubjects;
  } else {
    const isALevel = /s[.\s]?[56]|a.level|senior.*(five|six)/i.test(classText);
    subjects = subjectsData.filter(s => s.level === (isALevel ? 'A_LEVEL' : 'O_LEVEL')).map(s=>s.name);
  }

  // Match with DB subjects to get IDs
  const matchedSubjects = subjects
    .map(name => subjectsData.find(s => s.name.toLowerCase() === name.toLowerCase()))
    .filter(Boolean);
  // Also include any subjects already in DB that might not be in our list
  const allForLevel = subjectsData.filter(s =>
    isPrimary ? s.level === 'PRIMARY' : (s.level === 'O_LEVEL' || s.level === 'A_LEVEL')
  );
  const combined = [...matchedSubjects];
  allForLevel.forEach(s => { if (!combined.find(c=>c.id===s.id)) combined.push(s); });

  if (combined.length === 0) {
    wrap.style.display = 'none'; return;
  }

  list.innerHTML = '';
  combined.forEach(subj => {
    const lbl = document.createElement('label');
    lbl.style.cssText = 'display:flex;align-items:center;gap:7px;padding:6px 8px;border-radius:6px;background:#fff;border:1px solid var(--g2);cursor:pointer;font-size:12px;font-weight:600;color:var(--navy);';
    const chk = document.createElement('input');
    chk.type  = 'checkbox';
    chk.name  = 'enrolled_subjects[]';
    chk.value = subj.id;
    // Primary: all compulsory (pre-checked, not disabled so they submit)
    chk.checked = isPrimary ? true : (subjects.includes(subj.name));
    lbl.appendChild(chk);
    lbl.appendChild(document.createTextNode(subj.name));
    list.appendChild(lbl);
  });

  wrap.style.display = '';
}

function selectAllSubjects(check) {
  document.querySelectorAll('#stu_subjects_list input[type=checkbox]')
    .forEach(c => c.checked = check);
}
</script>
<footer style="background:var(--navy);color:rgba(255,255,255,.4);text-align:center;padding:14px;font-size:12px;margin-top:auto;">
  Developed by <strong style="color:var(--accent);">dSchools</strong> &nbsp;·&nbsp; 
  &copy; <?php echo date('Y'); ?> <?php echo htmlspecialchars($school['school_name']); ?>
</footer>
</body>
</html>
