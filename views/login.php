<?php
require_once __DIR__ . '/../includes/functions.php';

no_cache_headers();

// Already logged in? Go straight to this role's dashboard
if ($loggedIn = current_user()) {
    header("Location: " . home_url($loggedIn['role_id']));
    exit;
}

// Error + typed email sent back by controller/login.php
$error    = $_SESSION['login_error'] ?? "";
$signedOut = isset($_GET['logged_out']) && $error === "";
$oldEmail = $_SESSION['old_email'] ?? "";
unset($_SESSION['login_error'], $_SESSION['old_email']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Paraflow – Sign in</title>
<link rel="stylesheet" href="../public/css/login.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">

</head>
<body>
  
  <main class="card">
 
    <!-- Left: hero -->
    <section class="hero">
      <h1>
        Streamlined<br>
        Approvals,<br>
        <span class="gradient">Accountability</span><br>
        at Every Step
      </h1>
 
      <p class="lead">
        Welcome to the Document Approval Workflow System — your central place for
        submitting, reviewing and tracking medical claims and purchase requests.
      </p>
 
      <div class="feature">
        <div class="icon">
          <svg width="22" height="16" viewBox="0 0 32 24" fill="none" stroke="#ff0000" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <polyline points="2,13 10,13 14,5 18,20 22,11 24,13 30,13"/>
          </svg>
        </div>
        <p><strong>Request tracking</strong> with a full audit trail across every <br>approval stage</p>
      </div>
 
      <!-- <div class="signup-pill">
        Don’t have an account ? <a href="#">Sign Up</a>
      </div> -->
    </section>
 
    <!-- Right: sign-in form -->
    <section class="form-side">
      <div class="form-wrap">
        <div class="brand">
          <div class="bar"></div>
          <span>PARAFLOW</span>
        </div>
 
        <h2>Welcome back</h2>
        <p class="subtitle">Sign in to your account to submit requests and review pending approvals.</p>
 
        <!-- <form onsubmit="event.preventDefault();"> -->
        <form method="POST" action="/paraflow/controller/login.php">
          <?php if ($error !== ""): ?>
            <div class="form-error" role="alert"><?= htmlspecialchars($error) ?></div>
          <?php elseif ($signedOut): ?>
            <div class="form-error" role="status" style="background:#e9f8ef;border-color:#9fd8b4;color:#14653a">You have been signed out.</div>
          <?php endif; ?>

          <div class="field">
            <label class="field-label" for="email">Email</label>
            <input class="input" id="email" name="email" type="email" placeholder="Email" autocomplete="email" required
                   value="<?= htmlspecialchars($oldEmail) ?>">
          </div>

          <div class="field">
            <label class="field-label" for="password">Password</label>
            <input class="input" id="password" name="password" type="password" placeholder="Password" autocomplete="current-password" required>
          </div>
 
          <label class="remember">
            <input type="checkbox" id="remember">
            Remember me
          </label>
 
          <button class="btn" type="submit" name="login" value="1">Get Started</button>
 
          <p class="help"> <a href="forgotpassword.php">Forgot your password?</a></p>
        </form>
      </div>
    </section>
 
  </main>
</body>
</html>
 
