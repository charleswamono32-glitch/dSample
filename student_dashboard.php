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
if (empty($_SESSION['role']) || $_SESSION['role'] !== 'student' || empty($_SESSION['school_id'])) {
    $sid = $_SESSION['school_id'] ?? '';
    header("Location: ../../../login.php" . ($sid ? "?school_id=$sid" : ''));
    exit;
}

$school_id  = (int)$_SESSION['school_id'];
$student_id = (int)$_SESSION['user_id'];

$conn = mysqli_connect("localhost","root","","dschools");
if (!$conn) die("DB error: " . mysqli_connect_error());

// ── AUTO-CREATE TABLES ──
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS notice (notice_id INT AUTO_INCREMENT PRIMARY KEY, school_id INT NOT NULL, title VARCHAR(200) NOT NULL, body TEXT, audience ENUM('all','teachers','students') NOT NULL DEFAULT 'all', posted_by INT NOT NULL, created_at TIMESTAMP DEFAULT NOW())");
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS academic_term (term_id INT AUTO_INCREMENT PRIMARY KEY, school_id INT NOT NULL, term_name VARCHAR(20) NOT NULL, academic_year YEAR NOT NULL, start_date DATE, end_date DATE, is_current TINYINT(1) NOT NULL DEFAULT 0, created_at TIMESTAMP DEFAULT NOW())");
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS result (result_id INT AUTO_INCREMENT PRIMARY KEY, school_id INT NOT NULL, student_id INT NOT NULL, subject_id INT NOT NULL, term_id INT, class_id INT, stream_id INT, marks DECIMAL(5,2), grade VARCHAR(5), created_at TIMESTAMP DEFAULT NOW(), UNIQUE KEY uq_result (school_id,student_id,subject_id,term_id))");

// ── FETCH STUDENT ──
$s_res   = mysqli_query($conn, "SELECT s.*, c.class_name, st.stream_name FROM student s LEFT JOIN class c ON c.class_id=s.class_id LEFT JOIN stream st ON st.stream_id=s.stream_id WHERE s.student_id=$student_id AND s.school_id=$school_id LIMIT 1");
$student = mysqli_fetch_assoc($s_res);
if (!$student) { session_destroy(); header("Location: ../../../login.php?school_id=$school_id"); exit; }

// ── FETCH SCHOOL ──
$sc_res = mysqli_query($conn, "SELECT * FROM school WHERE school_id=$school_id LIMIT 1");
$school = mysqli_fetch_assoc($sc_res);
$school_nm = htmlspecialchars($school['school_name']);

// ── CURRENT TERM ──
$term_res    = mysqli_query($conn, "SELECT * FROM academic_term WHERE school_id=$school_id AND is_current=1 LIMIT 1");
$current_term= mysqli_fetch_assoc($term_res);
if (!$current_term) {
    $term_res2   = mysqli_query($conn, "SELECT * FROM academic_term WHERE school_id=$school_id ORDER BY academic_year DESC,term_name LIMIT 1");
    $current_term= mysqli_fetch_assoc($term_res2);
}

// ── ALL TERMS ──
$terms_res = mysqli_query($conn, "SELECT * FROM academic_term WHERE school_id=$school_id ORDER BY academic_year DESC,term_name");
$terms=[]; if($terms_res) while($r=mysqli_fetch_assoc($terms_res)) $terms[]=$r;

// ── ENROLLED SUBJECTS ──
$subj_res = mysqli_query($conn, "SELECT sub.subject_name, sub.subject_id FROM student_subject ss JOIN subject sub ON sub.subject_id=ss.subject_id WHERE ss.student_id=$student_id AND ss.school_id=$school_id ORDER BY sub.subject_name");
$my_subjects=[];
if ($subj_res) while($r=mysqli_fetch_assoc($subj_res)) $my_subjects[]=$r;

// ── NOTICES ──
$notices_res = mysqli_query($conn, "SELECT * FROM notice WHERE school_id=$school_id AND audience IN ('all','students') ORDER BY created_at DESC LIMIT 10");
$notices=[]; if($notices_res) while($r=mysqli_fetch_assoc($notices_res)) $notices[]=$r;

// ── RESULTS (all terms) ──
$res_res = mysqli_query($conn, "SELECT r.*, sub.subject_name, at.term_name, at.academic_year FROM result r JOIN subject sub ON sub.subject_id=r.subject_id LEFT JOIN academic_term at ON at.term_id=r.term_id WHERE r.student_id=$student_id AND r.school_id=$school_id ORDER BY r.term_id DESC, sub.subject_name");
$all_results=[]; if($res_res) while($r=mysqli_fetch_assoc($res_res)) $all_results[]=$r;

// Group by term
$results_by_term=[];
foreach($all_results as $r) {
    $key = $r['term_id'].'|'.($r['term_name']??'Term').'-'.($r['academic_year']??'');
    $results_by_term[$key][]=$r;
}

// ── PHOTO PATH ──
$stu_photo = !empty($student['photo']) ? '../../../'.htmlspecialchars($student['photo']) : '';

$active_tab = $_GET['tab'] ?? 'overview';

mysqli_close($conn);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title><?php echo $school_nm; ?> – Student Portal</title>
  <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;600;700;800&family=Playfair+Display:wght@700&display=swap" rel="stylesheet"/>
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>
  <style>
    :root{--navy:#0f2044;--navy2:#1a3260;--blue:#1a56db;--bluelt:#e8f0fe;--accent:#f0a500;--green:#16a34a;--red:#dc2626;--white:#fff;--g1:#f4f6fb;--g2:#e2e8f4;--g3:#8a9ab8;--text:#1e2a3a;--rad:10px;}
    *,*::before,*::after{margin:0;padding:0;box-sizing:border-box;}
    body{font-family:'Manrope',sans-serif;background:var(--g1);color:var(--text);min-height:100vh;display:flex;flex-direction:column;}
    a{text-decoration:none;color:inherit;}
    .hdr{background:var(--navy);height:62px;display:flex;align-items:center;justify-content:space-between;padding:0 20px;position:sticky;top:0;z-index:200;}
    .hdr-left{display:flex;align-items:center;gap:12px;}
    .hdr-badge{width:36px;height:36px;object-fit:contain;border:none;}
    .school-title{font-size:13px;font-weight:800;color:#fff;max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;}
    .school-title small{display:block;font-size:10px;color:var(--accent);}
    .hdr-right{display:flex;align-items:center;gap:10px;}
    .stu-avatar{width:36px;height:36px;border-radius:50%;border:2px solid rgba(240,165,0,.4);object-fit:cover;background:var(--navy2);overflow:hidden;display:flex;align-items:center;justify-content:center;}
    .stu-avatar img{width:100%;height:100%;object-fit:cover;}
    .stu-name strong{font-size:12px;color:#fff;display:block;line-height:1.2;} .stu-name span{font-size:10px;color:var(--accent);}
    .btn-logout{display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:600;color:rgba(255,100,100,.8);background:rgba(220,38,38,.15);border:1px solid rgba(220,38,38,.3);padding:6px 12px;border-radius:8px;cursor:pointer;}
    /* Bottom nav for mobile-first feel */
    .bottom-nav{display:none;position:fixed;bottom:0;left:0;right:0;background:var(--navy);z-index:300;display:flex;border-top:1px solid rgba(255,255,255,.1);}
    .bnav-btn{flex:1;display:flex;flex-direction:column;align-items:center;gap:3px;padding:10px 4px;background:none;border:none;color:rgba(255,255,255,.5);font-size:10px;font-weight:700;cursor:pointer;font-family:'Manrope',sans-serif;transition:color .2s;}
    .bnav-btn i{font-size:18px;}
    .bnav-btn.active,.bnav-btn:hover{color:var(--accent);}
    .main{flex:1;padding:20px;padding-bottom:80px;max-width:700px;margin:0 auto;width:100%;}
    .card{background:#fff;border:1px solid var(--g2);border-radius:14px;overflow:hidden;margin-bottom:16px;}
    .card-head{padding:14px 18px 10px;border-bottom:1px solid var(--g2);}
    .card-head h2{font-size:14px;font-weight:700;color:var(--navy);display:flex;align-items:center;gap:8px;}
    .card-head h2 i{color:var(--blue);}
    .card-body{padding:16px 18px;}
    .pill{display:inline-block;padding:2px 9px;border-radius:10px;font-size:11px;font-weight:600;}
    .pill-blue{background:var(--bluelt);color:var(--blue);}
    .pill-green{background:#dcfce7;color:var(--green);}
    .pill-red{background:#fee2e2;color:var(--red);}
    table{width:100%;border-collapse:collapse;font-size:13px;}
    thead th{background:var(--g1);color:var(--navy);font-size:11px;font-weight:700;text-transform:uppercase;padding:8px 10px;text-align:left;border-bottom:1px solid var(--g2);}
    tbody td{padding:8px 10px;border-bottom:1px solid var(--g2);}
    tbody tr:last-child td{border-bottom:none;}
    .notice-item{padding:10px 0;border-bottom:1px solid var(--g2);}
    .notice-item:last-child{border-bottom:none;}
    .profile-row{display:flex;gap:14px;align-items:center;}
    .profile-photo{width:80px;height:80px;object-fit:cover;flex-shrink:0;border:2px solid var(--blue);}
    .profile-photo-placeholder{width:80px;height:80px;background:var(--g2);display:flex;align-items:center;justify-content:center;flex-shrink:0;}
    .info-grid{display:grid;grid-template-columns:1fr 1fr;gap:8px;font-size:12px;}
    .info-cell{background:var(--g1);padding:8px;border-radius:6px;}
    .info-cell .lbl{font-size:10px;font-weight:700;text-transform:uppercase;color:var(--g3);}
    .info-cell .val{font-weight:600;color:var(--navy);margin-top:2px;}
    footer{background:var(--navy);color:rgba(255,255,255,.4);text-align:center;padding:12px;font-size:11px;margin-bottom:60px;}
    @media print{.bottom-nav,.hdr,footer{display:none!important;}.main{padding:0;max-width:100%;}}
  </style>
</head>
<body>
<header class="hdr">
  <div class="hdr-left">
    <?php if(!empty($school['badge'])): ?><img src="../../../<?php echo htmlspecialchars($school['badge']); ?>" class="hdr-badge" alt=""/><?php endif; ?>
    <div class="school-title"><?php echo $school_nm; ?><small>Student Portal</small></div>
  </div>
  <div class="hdr-right">
    <div class="stu-avatar">
      <?php if($stu_photo): ?><img src="<?php echo $stu_photo; ?>" alt="" onerror="this.style.display='none'"/><?php else: ?><i class="fas fa-user" style="font-size:14px;color:rgba(255,255,255,.6);"></i><?php endif; ?>
    </div>
    <div class="stu-name"><strong><?php echo htmlspecialchars($student['first_name'].' '.$student['last_name']); ?></strong><span><?php echo htmlspecialchars($student['student_number']); ?></span></div>
    <a href="../../../login.php?school_id=<?php echo $school_id; ?>" class="btn-logout" onclick="return confirm('Sign out?')"><i class="fas fa-sign-out-alt"></i></a>
  </div>
</header>

<main class="main">
  <?php if($current_term): ?>
  <div style="background:linear-gradient(135deg,var(--navy),var(--navy2));color:#fff;border-radius:12px;padding:12px 16px;margin-bottom:14px;">
    <div style="font-size:10px;color:rgba(255,255,255,.5);text-transform:uppercase;">Current Term</div>
    <div style="font-size:16px;font-weight:800;"><?php echo htmlspecialchars($current_term['term_name'].' — '.$current_term['academic_year']); ?></div>
  </div>
  <?php endif; ?>

  <?php if($active_tab==='overview'): ?>

  <!-- Profile Card -->
  <div class="card">
    <div class="card-body">
      <div class="profile-row" style="margin-bottom:14px;">
        <?php if($stu_photo): ?>
          <img src="<?php echo $stu_photo; ?>" class="profile-photo" alt="Photo" onerror="this.style.display='none';this.nextElementSibling.style.display='flex'"/>
          <div class="profile-photo-placeholder" style="display:none;"><i class="fas fa-user" style="font-size:28px;color:var(--g3);"></i></div>
        <?php else: ?>
          <div class="profile-photo-placeholder"><i class="fas fa-user" style="font-size:28px;color:var(--g3);"></i></div>
        <?php endif; ?>
        <div>
          <div style="font-size:17px;font-weight:800;color:var(--navy);"><?php echo htmlspecialchars($student['first_name'].' '.$student['last_name']); ?></div>
          <div style="font-size:12px;color:var(--g3);"><?php echo htmlspecialchars($student['student_number']); ?></div>
        </div>
      </div>
      <div class="info-grid">
        <div class="info-cell"><div class="lbl">Class</div><div class="val"><?php echo htmlspecialchars($student['class_name']??'—'); ?></div></div>
        <div class="info-cell"><div class="lbl">Stream</div><div class="val"><?php echo htmlspecialchars($student['stream_name']??'—'); ?></div></div>
        <div class="info-cell"><div class="lbl">Date of Birth</div><div class="val"><?php echo $student['date_of_birth']?date('d M Y',strtotime($student['date_of_birth'])):'—'; ?></div></div>
        <div class="info-cell"><div class="lbl">Subjects</div><div class="val"><?php echo count($my_subjects); ?></div></div>
      </div>
    </div>
  </div>

  <!-- Subjects -->
  <div class="card">
    <div class="card-head"><h2><i class="fas fa-book"></i> My Subjects (<?php echo count($my_subjects); ?>)</h2></div>
    <div class="card-body">
      <?php if(empty($my_subjects)): ?><p style="color:var(--g3);font-size:13px;">No subjects enrolled. Contact your class teacher.</p><?php endif; ?>
      <div style="display:flex;flex-wrap:wrap;gap:6px;">
        <?php foreach($my_subjects as $s): ?>
          <span class="pill pill-blue"><?php echo htmlspecialchars($s['subject_name']); ?></span>
        <?php endforeach; ?>
      </div>
    </div>
  </div>

  <!-- Latest Notices -->
  <?php if(!empty($notices)): ?>
  <div class="card">
    <div class="card-head"><h2><i class="fas fa-bullhorn"></i> Latest Notices</h2></div>
    <div class="card-body">
      <?php foreach(array_slice($notices,0,3) as $n): ?>
      <div class="notice-item">
        <div style="font-weight:700;color:var(--navy);font-size:13px;"><?php echo htmlspecialchars($n['title']); ?></div>
        <div style="font-size:11px;color:var(--g3);"><?php echo date('d M Y',strtotime($n['created_at'])); ?></div>
        <?php if($n['body']): ?><div style="font-size:12px;margin-top:3px;"><?php echo nl2br(htmlspecialchars(substr($n['body'],0,150))); ?></div><?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

  <?php elseif($active_tab==='results'): ?>

  <div class="card">
    <div class="card-head"><h2><i class="fas fa-chart-bar"></i> My Results</h2></div>
    <div class="card-body">
      <?php if(empty($results_by_term)): ?>
        <p style="color:var(--g3);text-align:center;padding:24px;">No results recorded yet.</p>
      <?php else: ?>
        <?php foreach($results_by_term as $key=>$rows):
          $parts = explode('|',$key,2);
          $term_label = $parts[1] ?? 'Term';
          $total=0; $count=0;
          foreach($rows as $r){$total+=$r['marks'];$count++;}
          $avg=$count?round($total/$count,1):0;
        ?>
        <div style="margin-bottom:20px;">
          <div style="font-weight:800;font-size:13px;color:var(--navy);background:var(--g1);padding:8px 10px;border-radius:6px;margin-bottom:8px;">
            <?php echo htmlspecialchars($term_label); ?>
            &nbsp;<span style="font-size:11px;font-weight:600;color:var(--g3);">Total: <?php echo $total; ?> | Avg: <?php echo $avg; ?></span>
          </div>
          <table>
            <thead><tr><th>#</th><th>Subject</th><th>Marks</th><th>Grade</th><th>Remarks</th></tr></thead>
            <tbody>
              <?php foreach($rows as $i=>$r):
                $remarks=$r['marks']>=80?'Excellent':($r['marks']>=70?'Very Good':($r['marks']>=60?'Good':($r['marks']>=50?'Satisfactory':($r['marks']>=45?'Pass':'Needs Improvement'))));
                $color=$r['marks']>=50?'var(--green)':'var(--red)';
              ?>
              <tr>
                <td><?php echo $i+1; ?></td>
                <td><?php echo htmlspecialchars($r['subject_name']); ?></td>
                <td style="font-weight:700;"><?php echo $r['marks']; ?></td>
                <td style="font-weight:800;color:<?php echo $color; ?>;"><?php echo $r['grade']; ?></td>
                <td style="color:#555;font-size:12px;"><?php echo $remarks; ?></td>
              </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <?php endforeach; ?>
        <button class="btn" style="background:var(--navy);color:#fff;margin-top:8px;" onclick="window.print()"><i class="fas fa-print"></i> Print Results</button>
      <?php endif; ?>
    </div>
  </div>

  <?php elseif($active_tab==='notices'): ?>

  <div class="card">
    <div class="card-head"><h2><i class="fas fa-bullhorn"></i> Notice Board</h2></div>
    <div class="card-body">
      <?php if(empty($notices)): ?><p style="color:var(--g3);text-align:center;padding:24px;">No notices yet.</p><?php endif; ?>
      <?php foreach($notices as $n): ?>
      <div class="notice-item">
        <div style="font-weight:700;color:var(--navy);font-size:14px;"><?php echo htmlspecialchars($n['title']); ?></div>
        <div style="font-size:11px;color:var(--g3);margin:3px 0;"><?php echo date('d M Y H:i',strtotime($n['created_at'])); ?></div>
        <?php if($n['body']): ?><div style="font-size:13px;line-height:1.6;margin-top:4px;"><?php echo nl2br(htmlspecialchars($n['body'])); ?></div><?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>
  </div>

  <?php endif; ?>
</main>

<!-- Bottom Navigation -->
<nav class="bottom-nav">
  <button class="bnav-btn <?php echo $active_tab==='overview'?'active':''; ?>" onclick="goTab('overview')"><i class="fas fa-home"></i>Home</button>
  <button class="bnav-btn <?php echo $active_tab==='results'?'active':''; ?>" onclick="goTab('results')"><i class="fas fa-chart-bar"></i>Results</button>
  <button class="bnav-btn <?php echo $active_tab==='notices'?'active':''; ?>" onclick="goTab('notices')"><i class="fas fa-bullhorn"></i>Notices</button>
</nav>

<footer>Developed by <strong>dSchools</strong> &nbsp;·&nbsp; © <?php echo date('Y'); ?> <?php echo $school_nm; ?></footer>

<script>
function goTab(t) { window.location.href='dashboard.php?tab='+t; }
</script>
</body>
</html>
