<?php
session_start();

// ── SESSION TIMEOUT 30 MIN ──
if (!empty($_SESSION['last_active']) && (time() - $_SESSION['last_active'] > 1800)) {
    session_destroy();
    header("Location: ../../../login.php?timeout=1");
    exit;
}
$_SESSION['last_active'] = time();

// ── AUTH ──
if (empty($_SESSION['role']) || $_SESSION['role'] !== 'teacher' || empty($_SESSION['school_id'])) {
    $sid = $_SESSION['school_id'] ?? '';
    header("Location: ../../../login.php" . ($sid ? "?school_id=$sid" : ''));
    exit;
}

$school_id  = (int)$_SESSION['school_id'];
$teacher_id = (int)$_SESSION['user_id'];

$conn = mysqli_connect("localhost","root","","dschools");
if (!$conn) die("DB error: " . mysqli_connect_error());

// ── AUTO-CREATE TABLES ──
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS notice (notice_id INT AUTO_INCREMENT PRIMARY KEY, school_id INT NOT NULL, title VARCHAR(200) NOT NULL, body TEXT, audience ENUM('all','teachers','students') NOT NULL DEFAULT 'all', posted_by INT NOT NULL, created_at TIMESTAMP DEFAULT NOW())");
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS academic_term (term_id INT AUTO_INCREMENT PRIMARY KEY, school_id INT NOT NULL, term_name VARCHAR(20) NOT NULL, academic_year YEAR NOT NULL, start_date DATE, end_date DATE, is_current TINYINT(1) NOT NULL DEFAULT 0, created_at TIMESTAMP DEFAULT NOW())");
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS result (result_id INT AUTO_INCREMENT PRIMARY KEY, school_id INT NOT NULL, student_id INT NOT NULL, subject_id INT NOT NULL, term_id INT, class_id INT, stream_id INT, marks DECIMAL(5,2), grade VARCHAR(5), created_at TIMESTAMP DEFAULT NOW(), UNIQUE KEY uq_result (school_id,student_id,subject_id,term_id))");

// ── FETCH TEACHER ──
$t_res    = mysqli_query($conn, "SELECT * FROM teacher WHERE teacher_id=$teacher_id AND school_id=$school_id LIMIT 1");
$teacher  = mysqli_fetch_assoc($t_res);
if (!$teacher) { session_destroy(); header("Location: ../../../login.php?school_id=$school_id"); exit; }

// ── FETCH SCHOOL ──
$s_res  = mysqli_query($conn, "SELECT * FROM school WHERE school_id=$school_id LIMIT 1");
$school = mysqli_fetch_assoc($s_res);
$school_nm = htmlspecialchars($school['school_name']);

// ── FETCH THIS TEACHER'S CLASSES & SUBJECTS ──
$assign_res = mysqli_query($conn, "SELECT cs.*, c.class_name, c.class_id, COALESCE(st.stream_name,'') as stream_name, COALESCE(st.stream_id,0) as stream_id_val, sub.subject_name, sub.subject_id FROM class_subject cs JOIN class c ON c.class_id=cs.class_id LEFT JOIN stream st ON st.stream_id=cs.stream_id JOIN subject sub ON sub.subject_id=cs.subject_id WHERE cs.teacher_id=$teacher_id AND cs.school_id=$school_id ORDER BY c.class_name, sub.subject_name");
$assignments = [];
if ($assign_res) while ($r=mysqli_fetch_assoc($assign_res)) $assignments[]=$r;

// ── CURRENT TERM ──
$term_res    = mysqli_query($conn, "SELECT * FROM academic_term WHERE school_id=$school_id AND is_current=1 LIMIT 1");
$current_term= mysqli_fetch_assoc($term_res);
if (!$current_term) {
    $term_res2   = mysqli_query($conn, "SELECT * FROM academic_term WHERE school_id=$school_id ORDER BY academic_year DESC,term_name LIMIT 1");
    $current_term= mysqli_fetch_assoc($term_res2);
}

// ── NOTICES ──
$notices_res = mysqli_query($conn, "SELECT * FROM notice WHERE school_id=$school_id AND audience IN ('all','teachers') ORDER BY created_at DESC LIMIT 10");
$notices = [];
if ($notices_res) while ($r=mysqli_fetch_assoc($notices_res)) $notices[]=$r;

// ── GET UNIQUE CLASSES ──
$my_classes = [];
foreach ($assignments as $a) {
    $key = $a['class_id'].'-'.$a['stream_id_val'];
    if (!isset($my_classes[$key])) $my_classes[$key] = ['class_id'=>$a['class_id'],'class_name'=>$a['class_name'],'stream_id'=>$a['stream_id_val'],'stream_name'=>$a['stream_name'],'subjects'=>[]];
    $my_classes[$key]['subjects'][] = ['subject_id'=>$a['subject_id'],'subject_name'=>$a['subject_name']];
}

// ── SAVE MARKS (teacher) ──
$flash=''; $flash_type='';
if ($_SERVER['REQUEST_METHOD']==='POST' && ($_POST['action']??'')==='save_marks_teacher') {
    $class_id   = (int)($_POST['class_id']   ?? 0);
    $stream_id  = (int)($_POST['stream_id']  ?? 0);
    $subject_id = (int)($_POST['subject_id'] ?? 0);
    $term_id    = (int)($_POST['term_id']    ?? ($current_term['term_id']??0));
    $marks_arr  = $_POST['marks'] ?? [];
    $saved=0;
    foreach ($marks_arr as $stu_id=>$mark) {
        $stu_id=(int)$stu_id; $mark=floatval($mark);
        if ($mark < 0 || $mark > 100) continue;
        $grade = $mark>=80?'D1':($mark>=75?'D2':($mark>=70?'C3':($mark>=65?'C4':($mark>=60?'C5':($mark>=55?'C6':($mark>=50?'P7':($mark>=45?'P8':'F9')))))));
        $sv = $stream_id>0?$stream_id:'NULL';
        mysqli_query($conn, "INSERT INTO result (school_id,student_id,subject_id,term_id,class_id,stream_id,marks,grade) VALUES ($school_id,$stu_id,$subject_id,$term_id,$class_id,$sv,$mark,'$grade') ON DUPLICATE KEY UPDATE marks=$mark,grade='$grade'");
        $saved++;
    }
    $flash="Marks saved for $saved student(s)."; $flash_type='success';
    $_SESSION['flash_t']=[$flash,$flash_type];
    header("Location: dashboard.php?tab=marks"); exit;
}
if (!empty($_SESSION['flash_t'])) { [$flash,$flash_type]=$_SESSION['flash_t']; unset($_SESSION['flash_t']); }

$active_tab = $_GET['tab'] ?? 'overview';

// ── FETCH STUDENTS FOR MARKS TAB ──
$mk_class_id  = (int)($_GET['mk_class']  ?? 0);
$mk_stream_id = (int)($_GET['mk_stream'] ?? 0);
$mk_students  = [];
if ($mk_class_id) {
    $sw = $mk_stream_id ? "AND stream_id=$mk_stream_id" : "";
    $sq = mysqli_query($conn, "SELECT * FROM student WHERE school_id=$school_id AND class_id=$mk_class_id $sw ORDER BY last_name");
    if ($sq) while ($r=mysqli_fetch_assoc($sq)) $mk_students[]=$r;
}

// ── TEACHER PHOTO PATH ──
$base        = rtrim(str_replace('\\','/',dirname(dirname(dirname(__FILE__)))),'/');
$slug        = strtolower(trim(preg_replace('/[^a-zA-Z0-9]+/','_',$school['school_name']),'_'));
$folder_name = $school_id.'_'.$slug;

$tch_photo = !empty($teacher['photo']) ? '../../../'.htmlspecialchars($teacher['photo']) : '';

mysqli_close($conn);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title><?php echo $school_nm; ?> – Teacher Portal</title>
  <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;600;700;800&family=Playfair+Display:wght@700&display=swap" rel="stylesheet"/>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>
  <style>
    :root{--navy:#0f2044;--navy2:#1a3260;--blue:#1a56db;--bluelt:#e8f0fe;--accent:#f0a500;--green:#16a34a;--red:#dc2626;--orange:#ea580c;--white:#fff;--g1:#f4f6fb;--g2:#e2e8f4;--g3:#8a9ab8;--text:#1e2a3a;--rad:10px;--sidebar-w:230px;}
    *,*::before,*::after{margin:0;padding:0;box-sizing:border-box;}
    body{font-family:'Manrope',sans-serif;background:var(--g1);color:var(--text);min-height:100vh;display:flex;flex-direction:column;}
    a{text-decoration:none;color:inherit;}
    input,select,textarea,button{font-family:'Manrope',sans-serif;}
    .hdr{background:var(--navy);height:62px;display:flex;align-items:center;justify-content:space-between;padding:0 20px;position:sticky;top:0;z-index:200;box-shadow:0 2px 16px rgba(0,0,0,.25);}
    .hdr-left{display:flex;align-items:center;gap:12px;}
    .hdr-badge{width:36px;height:36px;object-fit:contain;border:none;border-radius:0;}
    .school-title{font-size:13px;font-weight:800;color:#fff;max-width:220px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
    .school-title small{display:block;font-size:10px;font-weight:500;color:var(--accent);}
    .hdr-right{display:flex;align-items:center;gap:10px;}
    .tch-avatar{width:36px;height:36px;border-radius:50%;border:2px solid rgba(240,165,0,.4);object-fit:cover;background:var(--navy2);overflow:hidden;}
    .tch-avatar img{width:100%;height:100%;object-fit:cover;}
    .tch-name{line-height:1.2;} .tch-name strong{font-size:12px;color:#fff;display:block;} .tch-name span{font-size:10px;color:var(--accent);}
    .btn-logout{display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:600;color:rgba(255,100,100,.8);background:rgba(220,38,38,.15);border:1px solid rgba(220,38,38,.3);padding:6px 12px;border-radius:8px;cursor:pointer;transition:all .2s;}
    .btn-logout:hover{color:#fff;background:rgba(220,38,38,.35);}
    .page{display:flex;flex:1;}
    .sidebar{width:var(--sidebar-w);min-height:calc(100vh - 62px);background:var(--navy);display:flex;flex-direction:column;position:sticky;top:62px;flex-shrink:0;}
    .sidebar-inner{padding:16px 0;flex:1;overflow-y:auto;}
    .nav-section-title{font-size:10px;font-weight:700;letter-spacing:.1em;text-transform:uppercase;color:rgba(255,255,255,.3);padding:8px 12px 4px;}
    .nav-item{display:flex;align-items:center;gap:10px;padding:10px 14px;border-radius:8px;font-size:13px;font-weight:600;color:rgba(255,255,255,.6);cursor:pointer;transition:all .2s;border:none;background:none;width:100%;text-align:left;margin-bottom:2px;}
    .nav-item i{width:18px;text-align:center;font-size:14px;}
    .nav-item:hover{background:rgba(255,255,255,.08);color:#fff;}
    .nav-item.active{background:rgba(26,86,219,.35);color:#fff;border-left:3px solid var(--blue);}
    .main{flex:1;padding:24px;min-width:0;}
    .flash{padding:12px 16px;border-radius:var(--rad);font-size:13px;font-weight:500;margin-bottom:20px;display:flex;align-items:center;gap:10px;}
    .flash.success{background:#dcfce7;color:#15803d;border:1px solid #86efac;}
    .flash.error{background:#fee2e2;color:#991b1b;border:1px solid #fca5a5;}
    .card{background:#fff;border:1px solid var(--g2);border-radius:14px;overflow:hidden;margin-bottom:20px;}
    .card-head{padding:16px 20px 12px;border-bottom:1px solid var(--g2);}
    .card-head h2{font-size:14px;font-weight:700;color:var(--navy);display:flex;align-items:center;gap:8px;}
    .card-head h2 i{color:var(--blue);}
    .card-head p{font-size:12px;color:var(--g3);margin-top:2px;}
    .card-body{padding:18px 20px;}
    .stats-grid{display:grid;grid-template-columns:repeat(3,1fr);gap:14px;margin-bottom:20px;}
    .stat-card{background:#fff;border:1px solid var(--g2);border-radius:12px;padding:16px 18px;display:flex;align-items:center;gap:12px;}
    .stat-icon{width:44px;height:44px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0;}
    .stat-icon.blue{background:var(--bluelt);color:var(--blue);}
    .stat-icon.green{background:#dcfce7;color:var(--green);}
    .stat-icon.orange{background:#fff7ed;color:var(--orange);}
    .stat-num{font-size:24px;font-weight:800;color:var(--navy);line-height:1;}
    .stat-lbl{font-size:11px;color:var(--g3);margin-top:2px;}
    .fg{margin-bottom:12px;}
    .fg label{display:block;font-size:11px;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:var(--navy);margin-bottom:4px;}
    .fg input,.fg select,.fg textarea{width:100%;padding:8px 11px;border:1.5px solid var(--g2);border-radius:var(--rad);font-size:13px;color:var(--text);background:var(--g1);outline:none;transition:border-color .2s;}
    .fg input:focus,.fg select:focus{border-color:var(--blue);background:#fff;}
    .form-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;}
    .btn{display:inline-flex;align-items:center;gap:7px;padding:9px 18px;border:none;border-radius:var(--rad);font-size:13px;font-weight:700;cursor:pointer;transition:all .2s;}
    .btn-primary{background:var(--navy);color:#fff;} .btn-primary:hover{background:var(--blue);}
    .btn-success{background:var(--green);color:#fff;} .btn-success:hover{background:#15803d;}
    .btn-outline{background:transparent;color:var(--blue);border:1.5px solid var(--blue);} .btn-outline:hover{background:var(--bluelt);}
    .marks-input{width:80px;padding:6px 8px;border:1.5px solid var(--g2);border-radius:6px;font-size:13px;text-align:center;}
    .marks-input:focus{border-color:var(--blue);outline:none;}
    table{width:100%;border-collapse:collapse;font-size:13px;}
    thead th{background:var(--g1);color:var(--navy);font-size:11px;font-weight:700;text-transform:uppercase;padding:9px 11px;text-align:left;border-bottom:1px solid var(--g2);}
    tbody td{padding:9px 11px;border-bottom:1px solid var(--g2);}
    tbody tr:last-child td{border-bottom:none;}
    tbody tr:hover{background:var(--g1);}
    .pill{display:inline-block;padding:2px 9px;border-radius:10px;font-size:11px;font-weight:600;}
    .pill-blue{background:var(--bluelt);color:var(--blue);}
    .pill-green{background:#dcfce7;color:var(--green);}
    .notice-item{padding:12px 0;border-bottom:1px solid var(--g2);}
    .notice-item:last-child{border-bottom:none;}
    @media(max-width:768px){.sidebar{display:none;}.main{padding:14px;}.stats-grid{grid-template-columns:1fr 1fr;}.form-grid{grid-template-columns:1fr;}}
    footer{background:var(--navy);color:rgba(255,255,255,.4);text-align:center;padding:14px;font-size:12px;}
    @media print{.sidebar,.hdr,footer,.no-print{display:none!important;}.main{padding:0;}}
  </style>
</head>
<body>
<header class="hdr">
  <div class="hdr-left">
    <?php if(!empty($school['badge'])): ?><img src="../../../<?php echo htmlspecialchars($school['badge']); ?>" class="hdr-badge" alt=""/><?php endif; ?>
    <div class="school-title"><?php echo $school_nm; ?><small>Teacher Portal</small></div>
  </div>
  <div class="hdr-right">
    <div class="tch-avatar">
      <?php if($tch_photo): ?><img src="<?php echo $tch_photo; ?>" alt="" onerror="this.style.display='none'"/><?php else: ?><i class="fas fa-user" style="font-size:14px;color:rgba(255,255,255,.6);display:flex;align-items:center;justify-content:center;width:100%;height:100%;"></i><?php endif; ?>
    </div>
    <div class="tch-name"><strong><?php echo htmlspecialchars($teacher['first_name'].' '.$teacher['last_name']); ?></strong><span><?php echo htmlspecialchars($teacher['teacher_number']); ?></span></div>
    <a href="../../../login.php?school_id=<?php echo $school_id; ?>" class="btn-logout" onclick="return confirm('Sign out?')"><i class="fas fa-sign-out-alt"></i> Out</a>
  </div>
</header>

<div class="page">
  <aside class="sidebar">
    <div class="sidebar-inner">
      <div class="nav-section-title">Menu</div>
      <button class="nav-item <?php echo $active_tab==='overview'?'active':''; ?>" onclick="goTab('overview')"><i class="fas fa-th-large"></i> Overview</button>
      <button class="nav-item <?php echo $active_tab==='marks'?'active':''; ?>" onclick="goTab('marks')"><i class="fas fa-star"></i> Award Marks</button>
      <button class="nav-item <?php echo $active_tab==='my_classes'?'active':''; ?>" onclick="goTab('my_classes')"><i class="fas fa-door-open"></i> My Classes</button>
      <button class="nav-item <?php echo $active_tab==='notices'?'active':''; ?>" onclick="goTab('notices')"><i class="fas fa-bullhorn"></i> Notices <?php if(!empty($notices)): ?><span style="background:var(--accent);color:#000;font-size:10px;font-weight:700;padding:1px 6px;border-radius:8px;margin-left:auto;"><?php echo count($notices); ?></span><?php endif; ?></button>
    </div>
  </aside>

  <main class="main">
    <?php if($flash): ?><div class="flash <?php echo $flash_type; ?>"><?php echo $flash; ?></div><?php endif; ?>

    <?php if($active_tab==='overview'): ?>

    <div class="stats-grid">
      <div class="stat-card"><div class="stat-icon blue"><i class="fas fa-door-open"></i></div><div><div class="stat-num"><?php echo count($my_classes); ?></div><div class="stat-lbl">My Classes</div></div></div>
      <div class="stat-card"><div class="stat-icon green"><i class="fas fa-book"></i></div><div><div class="stat-num"><?php echo count($assignments); ?></div><div class="stat-lbl">Subjects</div></div></div>
      <div class="stat-card"><div class="stat-icon orange"><i class="fas fa-bullhorn"></i></div><div><div class="stat-num"><?php echo count($notices); ?></div><div class="stat-lbl">Notices</div></div></div>
    </div>

    <?php if($current_term): ?>
    <div style="background:linear-gradient(135deg,var(--navy),var(--navy2));color:#fff;border-radius:12px;padding:14px 20px;margin-bottom:16px;">
      <div style="font-size:10px;color:rgba(255,255,255,.5);text-transform:uppercase;">Current Term</div>
      <div style="font-size:17px;font-weight:800;"><?php echo htmlspecialchars($current_term['term_name'].' — '.$current_term['academic_year']); ?></div>
    </div>
    <?php endif; ?>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;">
      <div class="card">
        <div class="card-head"><h2><i class="fas fa-chalkboard"></i> My Assignments</h2></div>
        <div class="card-body" style="padding:0;">
          <table>
            <thead><tr><th>Class</th><th>Stream</th><th>Subject</th></tr></thead>
            <tbody>
              <?php foreach($assignments as $a): ?>
              <tr>
                <td><?php echo htmlspecialchars($a['class_name']); ?></td>
                <td><?php echo htmlspecialchars($a['stream_name']??'—'); ?></td>
                <td><span class="pill pill-blue"><?php echo htmlspecialchars($a['subject_name']); ?></span></td>
              </tr>
              <?php endforeach; ?>
              <?php if(empty($assignments)): ?><tr><td colspan="3" style="text-align:center;color:var(--g3);padding:20px;">No assignments yet. Contact the admin.</td></tr><?php endif; ?>
            </tbody>
          </table>
        </div>
      </div>
      <div class="card">
        <div class="card-head"><h2><i class="fas fa-bullhorn"></i> Latest Notices</h2></div>
        <div class="card-body">
          <?php if(empty($notices)): ?><p style="color:var(--g3);font-size:13px;">No notices.</p><?php endif; ?>
          <?php foreach(array_slice($notices,0,5) as $n): ?>
          <div class="notice-item">
            <div style="font-weight:700;font-size:13px;color:var(--navy);"><?php echo htmlspecialchars($n['title']); ?></div>
            <div style="font-size:11px;color:var(--g3);"><?php echo date('d M Y',strtotime($n['created_at'])); ?></div>
            <?php if($n['body']): ?><div style="font-size:12px;margin-top:3px;"><?php echo nl2br(htmlspecialchars(substr($n['body'],0,120))); ?></div><?php endif; ?>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <?php elseif($active_tab==='marks'): ?>

    <div class="card">
      <div class="card-head"><h2><i class="fas fa-star"></i> Award Marks</h2><p>Select your class and subject, then enter marks</p></div>
      <div class="card-body">
        <div class="form-grid" style="margin-bottom:14px;">
          <div class="fg"><label>Class / Stream</label>
            <select id="mk_cls" onchange="loadMkStudents()">
              <option value="">— Select —</option>
              <?php foreach($my_classes as $mc): ?>
                <option value="<?php echo $mc['class_id']; ?>|<?php echo $mc['stream_id']; ?>">
                  <?php echo htmlspecialchars($mc['class_name'].($mc['stream_name']?' – '.$mc['stream_name']:'')); ?>
                </option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="fg"><label>Subject</label>
            <select id="mk_subj">
              <option value="">— Select class first —</option>
            </select>
          </div>
        </div>
        <button class="btn btn-primary" onclick="loadMkTable()"><i class="fas fa-table"></i> Load Marking Sheet</button>

        <div id="mk_wrap" style="display:none;margin-top:20px;">
          <form method="POST" autocomplete="off">
            <input type="hidden" name="action" value="save_marks_teacher"/>
            <input type="hidden" name="class_id"   id="mk_class_h"/>
            <input type="hidden" name="stream_id"  id="mk_stream_h"/>
            <input type="hidden" name="subject_id" id="mk_subject_h"/>
            <input type="hidden" name="term_id"    value="<?php echo $current_term['term_id']??0; ?>"/>
            <div style="overflow-x:auto;">
              <table>
                <thead><tr><th>#</th><th>Student</th><th>Reg No.</th><th>Marks (0-100)</th><th>Grade</th></tr></thead>
                <tbody id="mk_tbody"></tbody>
              </table>
            </div>
            <button type="submit" class="btn btn-success" style="margin-top:12px;"><i class="fas fa-save"></i> Save Marks</button>
            <button type="button" class="btn btn-outline" style="margin-top:12px;margin-left:8px;" onclick="printTchSheet()"><i class="fas fa-print"></i> Print Sheet</button>
          </form>
        </div>
      </div>
    </div>

    <?php elseif($active_tab==='my_classes'): ?>

    <div class="card">
      <div class="card-head"><h2><i class="fas fa-door-open"></i> My Classes &amp; Students</h2></div>
      <div class="card-body">
        <?php foreach($my_classes as $mc): ?>
        <div style="margin-bottom:20px;">
          <div style="font-weight:800;font-size:14px;color:var(--navy);margin-bottom:6px;padding-bottom:6px;border-bottom:2px solid var(--g2);">
            <?php echo htmlspecialchars($mc['class_name'].($mc['stream_name']?' – '.$mc['stream_name']:'')); ?>
            <span style="font-size:11px;font-weight:600;color:var(--g3);margin-left:8px;">
              Subjects: <?php echo implode(', ', array_column($mc['subjects'],'subject_name')); ?>
            </span>
          </div>
          <?php
          $stu_conn = mysqli_connect("localhost","root","","dschools");
          $sw = $mc['stream_id']>0 ? "AND stream_id={$mc['stream_id']}" : "";
          $stu_q = mysqli_query($stu_conn, "SELECT first_name,last_name,student_number,date_of_birth FROM student WHERE school_id=$school_id AND class_id={$mc['class_id']} $sw ORDER BY last_name");
          $stu_count=0;
          echo '<table><thead><tr><th>#</th><th>Name</th><th>Reg No.</th><th>DOB</th></tr></thead><tbody>';
          while($s=mysqli_fetch_assoc($stu_q)) {
              $stu_count++;
              echo '<tr><td>'.$stu_count.'</td><td>'.htmlspecialchars($s['first_name'].' '.$s['last_name']).'</td><td>'.htmlspecialchars($s['student_number']).'</td><td>'.($s['date_of_birth']?date('d/m/Y',strtotime($s['date_of_birth'])):'—').'</td></tr>';
          }
          if($stu_count===0) echo '<tr><td colspan="4" style="text-align:center;color:var(--g3);padding:16px;">No students in this class yet.</td></tr>';
          echo '</tbody></table>';
          mysqli_close($stu_conn);
          ?>
        </div>
        <?php endforeach; ?>
        <?php if(empty($my_classes)): ?><p style="color:var(--g3);text-align:center;padding:24px;">No class assignments yet.</p><?php endif; ?>
      </div>
    </div>

    <?php elseif($active_tab==='notices'): ?>

    <div class="card">
      <div class="card-head"><h2><i class="fas fa-bullhorn"></i> Notice Board</h2></div>
      <div class="card-body">
        <?php if(empty($notices)): ?><p style="color:var(--g3);text-align:center;padding:24px;">No notices posted.</p><?php endif; ?>
        <?php foreach($notices as $n): ?>
        <div class="notice-item">
          <div style="font-weight:700;font-size:14px;color:var(--navy);"><?php echo htmlspecialchars($n['title']); ?></div>
          <div style="font-size:11px;color:var(--g3);margin:3px 0;"><?php echo date('d M Y H:i',strtotime($n['created_at'])); ?></div>
          <?php if($n['body']): ?><div style="font-size:13px;line-height:1.6;margin-top:4px;"><?php echo nl2br(htmlspecialchars($n['body'])); ?></div><?php endif; ?>
        </div>
        <?php endforeach; ?>
      </div>
    </div>

    <?php endif; ?>
  </main>
</div>

<footer>Developed by <strong>dSchools</strong> &nbsp;·&nbsp; © <?php echo date('Y'); ?> <?php echo $school_nm; ?></footer>

<script>
function goTab(t) { window.location.href='dashboard.php?tab='+t; }

const myClasses = <?php echo json_encode(array_values($my_classes)); ?>;

function loadMkStudents() {
  const val = document.getElementById('mk_cls').value;
  const subjSel = document.getElementById('mk_subj');
  subjSel.innerHTML = '<option value="">— Select subject —</option>';
  if (!val) return;
  const [classId] = val.split('|');
  const mc = myClasses.find(m => String(m.class_id)===classId);
  if (!mc) return;
  mc.subjects.forEach(s => {
    const o = document.createElement('option');
    o.value = s.subject_id; o.textContent = s.subject_name;
    subjSel.appendChild(o);
  });
}

function loadMkTable() {
  const val = document.getElementById('mk_cls').value;
  const subjId = document.getElementById('mk_subj').value;
  if (!val || !subjId) { alert('Select class and subject first.'); return; }
  const [classId, streamId] = val.split('|');
  document.getElementById('mk_class_h').value   = classId;
  document.getElementById('mk_stream_h').value  = streamId||0;
  document.getElementById('mk_subject_h').value = subjId;
  fetch(`dashboard.php?action=get_students_for_marks&class_id=${classId}&stream_id=${streamId||0}`)
    .then(r=>r.json())
    .then(d=>{
      const tbody = document.getElementById('mk_tbody');
      tbody.innerHTML = '';
      if(!d.students||!d.students.length) { tbody.innerHTML='<tr><td colspan="5" style="text-align:center;color:#9ca3af;padding:20px;">No students in this class.</td></tr>'; }
      else d.students.forEach((s,i)=>{
        const tr=document.createElement('tr');
        tr.innerHTML=`<td>${i+1}</td><td><strong>${s.first_name} ${s.last_name}</strong></td><td>${s.student_number}</td>
          <td><input type="number" name="marks[${s.student_id}]" class="marks-input" min="0" max="100" step="0.5" placeholder="0" oninput="autoGrade(this)"/></td>
          <td id="tg_${s.student_id}" style="font-weight:700;">—</td>`;
        tbody.appendChild(tr);
      });
      document.getElementById('mk_wrap').style.display='';
    });
}

function autoGrade(input) {
  const stuId = input.name.match(/\d+/)[0];
  const m = parseFloat(input.value); let g='—';
  if(!isNaN(m)){if(m>=80)g='D1';else if(m>=75)g='D2';else if(m>=70)g='C3';else if(m>=65)g='C4';else if(m>=60)g='C5';else if(m>=55)g='C6';else if(m>=50)g='P7';else if(m>=45)g='P8';else g='F9';}
  const c=document.getElementById('tg_'+stuId);
  if(c){c.textContent=g;c.style.color=m>=50?'var(--green)':'var(--red)';}
}

function printTchSheet() {
  window.print();
}
</script>
</body>
</html>
