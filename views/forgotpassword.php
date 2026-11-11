
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Paraflow – forgotpassword</title>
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
        
        <p class="back"> <a href="login.php"> < Back To Login </a></p>
 
        <h2>Reset your password</h2>
        <p class="subtitle">Enter the email that you used when you signed up to reset your password. </p>
 
        <form onsubmit="event.preventDefault();">
          <div class="field">
            <label class="field-label" for="username">Email</label>
            <input class="input" id="email" type="text" placeholder="Email" autocomplete="Email">
          </div>

 
          <button class="btn" type="submit">Send Reset OTP</button>
 
          
        </form>
      </div>
    </section>
 
  </main>
</body>
</html>
 
