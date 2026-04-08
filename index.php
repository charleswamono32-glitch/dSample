<?php
$host   = "localhost";
$user   = "root";
$pass   = "";
$dbname = "dschools";

$conn = mysqli_connect($host, $user, $pass, $dbname);
if (!$conn) die("Connection failed: " . mysqli_connect_error());

$result = mysqli_query($conn, "SELECT school_id, school_name, location, badge FROM school WHERE status = 'active' OR status IS NULL ORDER BY school_name ASC");
$schools = [];
if ($result) {
    while ($row = mysqli_fetch_assoc($result)) $schools[] = $row;
}
mysqli_close($conn);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <title>dSchools – Digital School Management</title>
  <link rel="icon" href="assets/images/logo/favicon.png"/>
  <link rel="preconnect" href="https://fonts.googleapis.com"/>
  <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&family=Playfair+Display:wght@700&display=swap" rel="stylesheet"/>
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
      --rad:    12px;
    }
    *, *::before, *::after { margin:0; padding:0; box-sizing:border-box; }
    body { font-family:'Manrope',sans-serif; background:var(--white); color:var(--text); line-height:1.6; }
    a { text-decoration:none; color:inherit; }
    .container { max-width:1160px; margin:0 auto; padding:0 24px; }

    /* HEADER */
    header { position:sticky; top:0; z-index:1000; background:var(--white); border-bottom:1px solid var(--g2); box-shadow:0 1px 12px rgba(15,32,68,.07); }
    .hdr { display:flex; align-items:center; justify-content:space-between; height:70px; }
    .brand { display:flex; align-items:center; gap:10px; }
    .brand video { width:44px; height:44px; object-fit:contain; border-radius:8px; }
    .brand-text { font-size:20px; font-weight:800; color:var(--navy); letter-spacing:-.02em; }
    .brand-text em { color:var(--blue); font-style:normal; }
    nav ul { display:flex; align-items:center; gap:4px; list-style:none; }
    nav ul li a { font-size:14px; font-weight:500; padding:7px 14px; border-radius:8px; color:var(--text); transition:background .2s,color .2s; }
    nav ul li a:hover, nav ul li a.active { background:var(--bluelt); color:var(--blue); }
    .nav-cta { background:var(--navy)!important; color:var(--white)!important; font-weight:700!important; padding:8px 18px!important; }
    .nav-cta:hover { background:var(--blue)!important; }
    .menu-toggle { display:none; flex-direction:column; gap:5px; background:none; border:none; cursor:pointer; padding:4px; }
    .menu-toggle span { width:24px; height:2px; background:var(--navy); border-radius:2px; transition:all .3s; }

    /* HERO */
    .hero { background:linear-gradient(135deg,var(--navy) 0%,var(--navy2) 60%,#1e3a6e 100%); min-height:88vh; display:flex; align-items:center; position:relative; overflow:hidden; }
    .hero::before { content:''; position:absolute; inset:0; background:radial-gradient(ellipse 70% 60% at 80% 50%,rgba(26,86,219,.18) 0%,transparent 70%),radial-gradient(ellipse 40% 40% at 10% 80%,rgba(240,165,0,.07) 0%,transparent 60%); }
    .hero::after { content:''; position:absolute; inset:0; background-image:radial-gradient(rgba(255,255,255,.05) 1px,transparent 1px); background-size:32px 32px; }
    .hero-inner { position:relative; z-index:1; display:grid; grid-template-columns:1fr 1fr; align-items:center; gap:60px; padding:80px 0; }
    .hero-badge { display:inline-flex; align-items:center; gap:8px; background:rgba(240,165,0,.15); border:1px solid rgba(240,165,0,.3); color:var(--accent); font-size:12px; font-weight:600; letter-spacing:.08em; text-transform:uppercase; padding:6px 14px; border-radius:20px; margin-bottom:22px; }
    .hero h1 { font-family:'Playfair Display',serif; font-size:clamp(2rem,4vw,3rem); color:var(--white); line-height:1.2; margin-bottom:20px; }
    .hero h1 span { color:var(--accent); }
    .hero-desc { font-size:16px; color:rgba(255,255,255,.7); line-height:1.8; margin-bottom:36px; max-width:460px; }
    .hero-btns { display:flex; gap:14px; flex-wrap:wrap; }
    .btn-primary { display:inline-flex; align-items:center; gap:8px; background:var(--blue); color:var(--white); font-family:'Manrope',sans-serif; font-size:14px; font-weight:700; padding:13px 26px; border-radius:var(--rad); border:none; cursor:pointer; transition:background .2s,transform .2s,box-shadow .2s; }
    .btn-primary:hover { background:#1446c0; transform:translateY(-2px); box-shadow:0 8px 24px rgba(26,86,219,.35); }
    .btn-outline { display:inline-flex; align-items:center; gap:8px; background:transparent; color:var(--white); font-family:'Manrope',sans-serif; font-size:14px; font-weight:600; padding:13px 26px; border-radius:var(--rad); border:1.5px solid rgba(255,255,255,.3); transition:border-color .2s,background .2s; cursor:pointer; }
    .btn-outline:hover { border-color:rgba(255,255,255,.7); background:rgba(255,255,255,.08); }
    .hero-stats { display:flex; gap:32px; margin-top:44px; }
    .stat-num { font-size:26px; font-weight:800; color:var(--white); line-height:1; }
    .stat-num span { color:var(--accent); }
    .stat-label { font-size:12px; color:rgba(255,255,255,.5); margin-top:2px; }
    /* Hero visual */
    .hero-visual { width:100%; max-width:360px; background:rgba(255,255,255,.06); border:1px solid rgba(255,255,255,.12); border-radius:20px; padding:24px; backdrop-filter:blur(10px); }
    .hero-visual-title { font-size:12px; font-weight:600; color:rgba(255,255,255,.45); letter-spacing:.08em; text-transform:uppercase; margin-bottom:14px; }
    .vis-item { display:flex; align-items:center; gap:12px; padding:11px 13px; border-radius:10px; background:rgba(255,255,255,.07); margin-bottom:9px; border:1px solid rgba(255,255,255,.07); }
    .vis-icon { width:34px; height:34px; border-radius:8px; background:linear-gradient(135deg,var(--blue),#1446c0); display:flex; align-items:center; justify-content:center; font-size:16px; flex-shrink:0; }
    .vis-name { font-size:13px; font-weight:600; color:#fff; }
    .vis-loc  { font-size:11px; color:rgba(255,255,255,.4); }
    .vis-dot  { width:8px; height:8px; border-radius:50%; background:#22c55e; margin-left:auto; flex-shrink:0; box-shadow:0 0 0 3px rgba(34,197,94,.2); animation:pulse 2s infinite; }
    @keyframes pulse { 0%,100%{box-shadow:0 0 0 3px rgba(34,197,94,.2);}50%{box-shadow:0 0 0 6px rgba(34,197,94,.07);} }
    .vis-empty { text-align:center; padding:16px 0; font-size:12px; color:rgba(255,255,255,.3); }

    /* SECTIONS COMMON */
    .section-label { font-size:12px; font-weight:700; letter-spacing:.1em; text-transform:uppercase; color:var(--blue); margin-bottom:10px; }
    .section-title { font-family:'Playfair Display',serif; font-size:clamp(1.6rem,3vw,2.2rem); color:var(--navy); margin-bottom:14px; line-height:1.25; }
    .section-sub { font-size:15px; color:var(--g3); max-width:520px; line-height:1.7; margin-bottom:52px; }

    /* FEATURES */
    .features { padding:100px 0; background:var(--g1); }
    .feature-grid { display:grid; grid-template-columns:repeat(2,1fr); gap:22px; }
    .feature-card { background:var(--white); border:1px solid var(--g2); border-radius:16px; padding:30px 26px; opacity:0; transform:translateY(28px); transition:opacity .5s,transform .5s,box-shadow .3s,border-color .3s; }
    .feature-card:hover { box-shadow:0 12px 36px rgba(15,32,68,.1); border-color:var(--blue); }
    .feature-icon { width:50px; height:50px; border-radius:12px; background:var(--bluelt); display:flex; align-items:center; justify-content:center; margin-bottom:18px; }
    .feature-icon i { font-size:21px; color:var(--blue); }
    .feature-card h3 { font-size:16px; font-weight:700; color:var(--navy); margin-bottom:8px; }
    .feature-card p  { font-size:14px; color:var(--g3); line-height:1.7; }

    /* HOW IT WORKS */
    .how-it-works { padding:100px 0; text-align:center; }
    .steps { display:grid; grid-template-columns:repeat(4,1fr); gap:28px; max-width:860px; margin:0 auto; }
    .step { opacity:0; transform:translateY(20px); transition:opacity .5s,transform .5s; }
    .step-num { width:50px; height:50px; border-radius:50%; background:var(--navy); color:var(--white); font-size:18px; font-weight:800; display:flex; align-items:center; justify-content:center; margin:0 auto 16px; }
    .step h3 { font-size:14px; font-weight:700; color:var(--navy); margin-bottom:8px; }
    .step p  { font-size:13px; color:var(--g3); line-height:1.6; }

    /* SELECT SCHOOL */
    .select-school { padding:100px 0; background:var(--g1); }
    .school-search-wrap { max-width:540px; margin:0 auto 24px; position:relative; }
    .school-search-wrap i { position:absolute; left:16px; top:50%; transform:translateY(-50%); color:var(--g3); font-size:14px; pointer-events:none; }
    .school-search-wrap input { width:100%; padding:13px 16px 13px 44px; border:1.5px solid var(--g2); border-radius:var(--rad); font-family:'Manrope',sans-serif; font-size:14px; color:var(--text); background:var(--white); outline:none; transition:border-color .2s,box-shadow .2s; }
    .school-search-wrap input:focus { border-color:var(--blue); box-shadow:0 0 0 3px rgba(26,86,219,.1); }
    .school-count { text-align:center; font-size:13px; color:var(--g3); margin-bottom:28px; }
    .school-count strong { color:var(--blue); font-weight:700; }
    .school-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(250px,1fr)); gap:16px; }
    .school-card { background:var(--white); border:1.5px solid var(--g2); border-radius:14px; padding:17px 19px; display:flex; align-items:center; gap:13px; transition:transform .22s,box-shadow .22s,border-color .22s; cursor:pointer; }
    .school-card:hover { transform:translateY(-3px); box-shadow:0 10px 30px rgba(15,32,68,.1); border-color:var(--blue); }
    .school-badge { width:46px; height:46px; border-radius:10px; background:linear-gradient(135deg,var(--navy),var(--navy2)); display:flex; align-items:center; justify-content:center; flex-shrink:0; overflow:hidden; font-size:20px; }
    .school-badge img { width:100%; height:100%; object-fit:cover; }
    .school-info h4 { font-size:13px; font-weight:700; color:var(--navy); margin-bottom:3px; }
    .school-info span { font-size:12px; color:var(--g3); }
    .school-info span i { font-size:10px; margin-right:3px; }
    .school-arrow { margin-left:auto; color:var(--blue); font-size:12px; opacity:0; transition:opacity .2s; flex-shrink:0; }
    .school-card:hover .school-arrow { opacity:1; }
    .empty-state { grid-column:1/-1; text-align:center; padding:60px 20px; color:var(--g3); }
    .empty-state i { font-size:44px; color:var(--g2); display:block; margin-bottom:14px; }
    .empty-state p { font-size:14px; }
    .no-results { display:none; grid-column:1/-1; text-align:center; padding:36px 0; font-size:14px; color:var(--g3); }
    .no-results.show { display:block; }

    /* ABOUT */
    .about { padding:100px 0; }
    .about-inner { display:grid; grid-template-columns:1fr 1fr; gap:60px; align-items:center; }
    .about-text p { font-size:15px; color:var(--g3); line-height:1.8; margin-top:14px; }
    .about-facts { display:grid; grid-template-columns:1fr 1fr; gap:14px; }
    .fact-card { background:var(--g1); border-radius:12px; padding:22px 20px; border:1px solid var(--g2); }
    .fact-num { font-size:28px; font-weight:800; color:var(--navy); line-height:1; }
    .fact-num em { color:var(--blue); font-style:normal; }
    .fact-lbl { font-size:12px; color:var(--g3); margin-top:4px; }

    /* CONTACT */
    .contact { padding:100px 0; background:var(--g1); }
    .contact-inner { display:grid; grid-template-columns:1fr 1fr; gap:60px; align-items:start; }
    .contact-info p { font-size:15px; color:var(--g3); line-height:1.8; margin:14px 0 24px; }
    .cdetail { display:flex; align-items:center; gap:12px; font-size:14px; margin-bottom:13px; color:var(--text); }
    .cdetail i { width:36px; height:36px; border-radius:8px; background:var(--bluelt); color:var(--blue); display:flex; align-items:center; justify-content:center; font-size:14px; flex-shrink:0; }
    .cform { background:var(--white); border:1px solid var(--g2); border-radius:16px; padding:30px; }
    .fg { margin-bottom:15px; }
    .fg label { display:block; font-size:12px; font-weight:700; text-transform:uppercase; letter-spacing:.05em; color:var(--navy); margin-bottom:6px; }
    .fg input, .fg textarea { width:100%; padding:11px 14px; border:1.5px solid var(--g2); border-radius:var(--rad); font-family:'Manrope',sans-serif; font-size:14px; color:var(--text); background:var(--g1); outline:none; transition:border-color .2s,box-shadow .2s; }
    .fg input:focus, .fg textarea:focus { border-color:var(--blue); box-shadow:0 0 0 3px rgba(26,86,219,.1); background:var(--white); }
    .fg textarea { resize:vertical; min-height:110px; }

    /* FOOTER */
    footer { background:var(--navy); color:rgba(255,255,255,.55); padding:28px 0; }
    .footer-inner { max-width:700px; margin:0 auto; padding:0 24px; display:flex; flex-direction:column; align-items:center; gap:14px; text-align:center; }
    .footer-brand-name { font-size:18px; font-weight:800; color:var(--white); letter-spacing:-.02em; }
    .footer-brand-name em { color:var(--accent); font-style:normal; }
    .footer-nav { display:flex; flex-wrap:wrap; justify-content:center; gap:4px 16px; list-style:none; }
    .footer-nav li a { font-size:13px; color:rgba(255,255,255,.5); transition:color .2s; }
    .footer-nav li a:hover { color:var(--white); }
    .footer-copy { font-size:12px; color:rgba(255,255,255,.35); }
    .footer-copy img { height:15px; vertical-align:middle; margin:0 3px; }

    /* RESPONSIVE */
    @media(max-width:900px){
      .hero-inner { grid-template-columns:1fr; }
      .hero-right { display:none; }
      .steps { grid-template-columns:repeat(2,1fr); }
      .about-inner,.contact-inner { grid-template-columns:1fr; }
      .feature-grid { grid-template-columns:1fr; }
    }
    @media(max-width:640px){
      nav ul { display:none; }
      .menu-toggle { display:flex; }
      nav ul.active { display:flex; flex-direction:column; position:absolute; top:70px; right:16px; background:var(--white); border:1px solid var(--g2); border-radius:12px; padding:12px; box-shadow:0 8px 30px rgba(0,0,0,.12); min-width:180px; }
      .steps { grid-template-columns:1fr 1fr; }
    }
  </style>
</head>
<body>

<!-- HEADER -->
<header>
  <div class="container hdr">
    <div class="brand">
      <video autoplay muted loop id="logoVideo">
        <source src="assets/videos/dschools-logo-intro.mp4" type="video/mp4">
      </video>
      <div class="brand-text">d<em>Schools</em></div>
    </div>
    <nav>
      <button class="menu-toggle" id="menuToggle"><span></span><span></span><span></span></button>
      <ul id="navMenu">
        <li><a href="#home">Home</a></li>
        <li><a href="#features">Features</a></li>
        <li><a href="#how-it-works">How It Works</a></li>
        <li><a href="#select-school">Schools</a></li>
        <li><a href="#about">About</a></li>
        <li><a href="#contact">Contact</a></li>
        <li><a href="#select-school" class="nav-cta">Sign In →</a></li>
      </ul>
    </nav>
  </div>
</header>

<!-- HERO -->
<section id="home" class="hero">
  <div class="container hero-inner">
    <div>
      <div class="hero-badge"><i class="fas fa-shield-alt"></i> Secure · Multi-tenant · Uganda</div>
      <h1>Smart Digital Management for <span>Modern Schools</span></h1>
      <p class="hero-desc">One platform. Every school. Private portals with secure logins and full academic management — built for Ugandan schools.</p>
      <div class="hero-btns">
        <a href="#select-school" class="btn-primary"><i class="fas fa-school"></i> Select Your School</a>
        <a href="#how-it-works" class="btn-outline"><i class="fas fa-play-circle"></i> How It Works</a>
      </div>
      <div class="hero-stats">
        <div><div class="stat-num"><?php echo count($schools); ?><span>+</span></div><div class="stat-label">Schools Registered</div></div>
        <div><div class="stat-num">100<span>%</span></div><div class="stat-label">Data Isolated</div></div>
        <div><div class="stat-num">3NF</div><div class="stat-label">Normalized DB</div></div>
      </div>
    </div>
    <div class="hero-right" style="display:flex;justify-content:center;">
      <div class="hero-visual">
        <div class="hero-visual-title">Registered Schools</div>
        <?php if(count($schools)>0): ?>
          <?php foreach(array_slice($schools,0,3) as $s): ?>
            <div class="vis-item">
              <div class="vis-icon">🏫</div>
              <div>
                <div class="vis-name"><?php echo htmlspecialchars($s['school_name']); ?></div>
                <div class="vis-loc"><?php echo htmlspecialchars($s['location'] ?? 'Uganda'); ?></div>
              </div>
              <div class="vis-dot"></div>
            </div>
          <?php endforeach; ?>
        <?php else: ?>
          <div class="vis-empty">No schools registered yet</div>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>

<!-- FEATURES -->
<section id="features" class="features">
  <div class="container">
    <div class="section-label">Platform Features</div>
    <h2 class="section-title">Everything Your School Needs</h2>
    <p class="section-sub">A complete suite for managing admissions, staff, results, and more — from one secure platform.</p>
    <div class="feature-grid">
      <div class="feature-card"><div class="feature-icon"><i class="fas fa-user-graduate"></i></div><h3>Student Management</h3><p>Admissions, attendance, and academic records organized by class and stream.</p></div>
      <div class="feature-card"><div class="feature-icon"><i class="fas fa-chalkboard-teacher"></i></div><h3>Teacher & Staff Management</h3><p>Staff assignments, subject allocation, and records — scoped securely per school.</p></div>
      <div class="feature-card"><div class="feature-icon"><i class="fas fa-calendar-alt"></i></div><h3>Classes & Timetables</h3><p>Organize subjects, classes, streams, and schedules with full level support.</p></div>
      <div class="feature-card"><div class="feature-icon"><i class="fas fa-lock"></i></div><h3>Secure Private System</h3><p>Each school gets a fully isolated, protected platform — data never mixes.</p></div>
    </div>
  </div>
</section>

<!-- HOW IT WORKS -->
<section id="how-it-works" class="how-it-works">
  <div class="container">
    <div class="section-label" style="text-align:center">Process</div>
    <h2 class="section-title" style="text-align:center">How dSchools Works</h2>
    <p class="section-sub" style="margin:0 auto 52px;text-align:center">Getting your school online is simple and fast.</p>
    <div class="steps">
      <div class="step"><div class="step-num">1</div><h3>School Registered</h3><p>Super admin registers the school on the platform.</p></div>
      <div class="step"><div class="step-num">2</div><h3>Platform Ready</h3><p>Secure system and custom domain created for the school.</p></div>
      <div class="step"><div class="step-num">3</div><h3>Admin Gets Access</h3><p>School admin receives login credentials.</p></div>
      <div class="step"><div class="step-num">4</div><h3>Start Managing</h3><p>Admins, teachers, and students manage all activities online.</p></div>
    </div>
  </div>
</section>

<!-- SELECT YOUR SCHOOL -->
<section id="select-school" class="select-school">
  <div class="container">
    <div class="section-label">School Portal</div>
    <h2 class="section-title">Select Your School</h2>
    <p class="section-sub">Find your school below and sign in to your private portal.</p>
    <?php if(count($schools)>0): ?>
      <div class="school-search-wrap">
        <i class="fas fa-search"></i>
        <input type="text" id="schoolSearch" placeholder="Search by name or location…" oninput="filterSchools()"/>
      </div>
      <p class="school-count"><strong><?php echo count($schools); ?></strong> school<?php echo count($schools)!==1?'s':''; ?> on the platform</p>
      <div class="school-grid" id="schoolGrid">
        <?php foreach($schools as $s):
          $id  = (int)$s['school_id'];
          $nm  = htmlspecialchars($s['school_name']);
          $loc = htmlspecialchars($s['location'] ?? 'Uganda');
          $bdg = !empty($s['badge']) ? htmlspecialchars($s['badge']) : '';
        ?>
        <a class="school-card" href="login.php?school_id=<?php echo $id; ?>"
           data-name="<?php echo strtolower($nm); ?>"
           data-location="<?php echo strtolower($loc); ?>">
          <div class="school-badge"><?php if($bdg): ?><img src="<?php echo $bdg; ?>" alt=""><?php else: ?>🏫<?php endif; ?></div>
          <div class="school-info"><h4><?php echo $nm; ?></h4><span><i class="fas fa-map-marker-alt"></i><?php echo $loc; ?></span></div>
          <i class="fas fa-chevron-right school-arrow"></i>
        </a>
        <?php endforeach; ?>
        <div class="no-results" id="noResults"><i class="fas fa-search"></i> No schools match your search.</div>
      </div>
    <?php else: ?>
      <div class="school-grid">
        <div class="empty-state"><i class="fas fa-school"></i><p>No schools registered yet.<br>Please check back later or contact the administrator.</p></div>
      </div>
    <?php endif; ?>
  </div>
</section>

<!-- ABOUT -->
<section id="about" class="about">
  <div class="container about-inner">
    <div class="about-text">
      <div class="section-label">About Us</div>
      <h2 class="section-title">Built for Ugandan Schools</h2>
      <p>dSchools is an education technology company helping schools manage operations digitally, securely, and efficiently. Every school gets its own private platform — fully isolated from others.</p>
    </div>
    <div class="about-facts">
      <div class="fact-card"><div class="fact-num"><?php echo count($schools); ?><em>+</em></div><div class="fact-lbl">Schools Registered</div></div>
      <div class="fact-card"><div class="fact-num">3<em>NF</em></div><div class="fact-lbl">Normalized Database</div></div>
      <div class="fact-card"><div class="fact-num">100<em>%</em></div><div class="fact-lbl">Data Isolated</div></div>
      <div class="fact-card"><div class="fact-num">24<em>/7</em></div><div class="fact-lbl">Always Online</div></div>
    </div>
  </div>
</section>

<!-- CONTACT -->
<section id="contact" class="contact">
  <div class="container contact-inner">
    <div class="contact-info">
      <div class="section-label">Get in Touch</div>
      <h2 class="section-title">Contact Us</h2>
      <p>Have questions about registering your school or need support? We're here to help.</p>
      <div class="cdetail"><i class="fas fa-envelope"></i> info@dschools.ug</div>
      <div class="cdetail"><i class="fas fa-phone"></i> +256 700 000000</div>
      <div class="cdetail"><i class="fas fa-map-marker-alt"></i> Kampala, Uganda</div>
    </div>
    <div class="cform">
      <form id="contactForm">
        <div class="fg"><label>Your Name</label><input type="text" name="name" placeholder="Enter your name" required/></div>
        <div class="fg"><label>Email Address</label><input type="email" name="email" placeholder="Enter your email" required/></div>
        <div class="fg"><label>Message</label><textarea name="message" placeholder="Your message…"></textarea></div>
        <button type="submit" class="btn-primary" style="width:100%;justify-content:center;"><i class="fas fa-paper-plane"></i> Send Message</button>
      </form>
    </div>
  </div>
</section>

<!-- FOOTER -->
<footer>
  <div class="footer-inner">
    <div class="footer-brand-name">d<em>Schools</em></div>
    <ul class="footer-nav">
      <li><a href="#home">Home</a></li>
      <li><a href="#features">Features</a></li>
      <li><a href="#how-it-works">How It Works</a></li>
      <li><a href="#select-school">Schools</a></li>
      <li><a href="#about">About</a></li>
      <li><a href="#contact">Contact</a></li>
      <li><a href="super_admin.php">Admin</a></li>
    </ul>
    <p class="footer-copy">© 2026 <img src="assets/images/logo/dlogoW.png" alt="dSchools"/>. All rights reserved · Built with ❤ for Ugandan Education</p>
  </div>
</footer>

<script>
  document.getElementById('menuToggle').addEventListener('click',()=>{
    document.getElementById('navMenu').classList.toggle('active');
  });

  const navLinks = document.querySelectorAll('nav ul li a');
  const sections = document.querySelectorAll('section[id]');
  navLinks.forEach(link=>{
    link.addEventListener('click',e=>{
      const href=link.getAttribute('href');
      if(!href.startsWith('#')) return;
      e.preventDefault();
      const t=document.getElementById(href.substring(1));
      if(t) window.scrollTo({top:t.offsetTop-70,behavior:'smooth'});
      document.getElementById('navMenu').classList.remove('active');
    });
  });

  function updateActive(){
    const pos=window.scrollY+80;
    sections.forEach(s=>{
      if(pos>=s.offsetTop&&pos<s.offsetTop+s.offsetHeight){
        navLinks.forEach(l=>l.classList.remove('active'));
        const a=document.querySelector(`nav ul li a[href="#${s.id}"]`);
        if(a) a.classList.add('active');
      }
    });
  }
  window.addEventListener('scroll',updateActive);

  const animEls=document.querySelectorAll('.feature-card,.step');
  function animScroll(){
    animEls.forEach(el=>{
      if(el.getBoundingClientRect().top<window.innerHeight-60){
        el.style.opacity='1'; el.style.transform='translateY(0)';
      }
    });
  }
  window.addEventListener('scroll',animScroll);
  window.addEventListener('load',animScroll);

  function filterSchools(){
    const q=document.getElementById('schoolSearch')?.value.toLowerCase().trim()||'';
    const cards=document.querySelectorAll('.school-card');
    const noRes=document.getElementById('noResults');
    let vis=0;
    cards.forEach(c=>{
      const m=c.dataset.name.includes(q)||c.dataset.location.includes(q);
      c.style.display=m?'flex':'none';
      if(m) vis++;
    });
    if(noRes) noRes.classList.toggle('show',vis===0);
  }

  document.getElementById('contactForm')?.addEventListener('submit',e=>{
    e.preventDefault();
    const n=e.target.name.value.trim(),em=e.target.email.value.trim();
    if(!n||!em){alert('Please fill in name and email.');return;}
    alert('Thank you! Your message has been sent.');
    e.target.reset();
  });

  const v=document.getElementById('logoVideo');
  if(v) v.addEventListener('ended',()=>v.pause());
</script>
</body>
</html>
