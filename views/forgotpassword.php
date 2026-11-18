<?php
require_once __DIR__ . '/../includes/functions.php';

// Already signed in? Change the password from the profile page instead
if ($loggedIn = current_user()) {
    header('Location: ' . url('views/common/profile.php'));
    exit;
}

// Result sent back by controller/forgotPassword.php
$flash = $_SESSION['reset_flash'] ?? null;
unset($_SESSION['reset_flash']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Paraflow – Reset password</title>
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
 
     
    </section>
 
    <!-- Right: sign-in form -->
    <section class="form-side">
      <div class="form-wrap">
        
        <p class="back"> <a href="login.php">&lt; Back to sign in</a></p>
 
        <h2>Reset your password</h2>
        <p class="subtitle">Enter the email address of your ParaFlow account.</p>
 
        <form method="POST" action="/paraflow/controller/forgotPassword.php">
          <?php if ($flash): ?>
            <div class="form-error" role="<?= $flash['ok'] ? 'status' : 'alert' ?>"<?= $flash['ok'] ? ' style="background:#e9f8ef;border-color:#9fd8b4;color:#14653a"' : '' ?>><?= htmlspecialchars($flash['message']) ?></div>
          <?php endif; ?>
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrf_token()) ?>">
          <div class="field">
            <label class="field-label" for="email">Email</label>
            <input class="input" id="email" name="email" type="email" placeholder="Email" autocomplete="email" maxlength="150" required>
          </div>

          <button class="btn" type="submit">Request password reset</button>

          <p class="help">ParaFlow does not send email. Your request goes to the Administrator, who will set a temporary password and give it to you in person.</p>
        </form>
      </div>
    </section>
 
  </main>
</body>
</html>
 
