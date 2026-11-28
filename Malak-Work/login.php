
<?php
session_start();
require_once __DIR__ . '/database.php';

if (isset($_SESSION['admin_id'])) {
    header('Location: index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = $pdo->prepare(
        "SELECT * FROM admins WHERE username = ?"
    );
    $stmt->execute([$username]);
    $admin = $stmt->fetch();

    if ($admin && password_verify($password, $admin['password_hash'])) {
        session_regenerate_id(true);

        $_SESSION['admin_id'] = $admin['id'];
        $_SESSION['admin_username'] = $admin['username'];
        $_SESSION['admin_full_name'] = $admin['full_name'];

        header('Location: index.php');
        exit;
    } else {
        $error = 'Incorrect username or password.';
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Admin Login | Specialization DSS</title>

<style>
* {
    margin: 0;
    padding: 0;
    box-sizing: border-box;
    font-family: 'Segoe UI', Arial, sans-serif;
}

body {
    min-height: 100vh;
    display: flex;
    align-items: center;
    justify-content: center;
    background: linear-gradient(135deg, #0f172a, #1e3a8a);
    padding: 20px;
}

.login-container {
    width: 420px;
    max-width: 100%;
    background: #ffffff;
    padding: 42px 38px;
    border-radius: 18px;
    box-shadow: 0 20px 60px rgba(0,0,0,0.25);
}

.logo {
    text-align: center;
    margin-bottom: 30px;
}

.logo-icon {
    width: 65px;
    height: 65px;
    background: #2563eb;
    color: white;
    border-radius: 16px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 27px;
    font-weight: bold;
    margin: 0 auto 15px;
}

.logo h1 {
    color: #172554;
    font-size: 24px;
    font-weight: 700;
}

.logo h1 span {
    color: #2563eb;
}

.logo p {
    color: #64748b;
    font-size: 13px;
    margin-top: 7px;
}

.welcome {
    margin-bottom: 25px;
}

.welcome h2 {
    color: #1e293b;
    font-size: 21px;
    margin-bottom: 7px;
}

.welcome p {
    color: #64748b;
    font-size: 14px;
}

.form-group {
    margin-bottom: 20px;
}

.form-group label {
    display: block;
    color: #334155;
    font-size: 14px;
    font-weight: 600;
    margin-bottom: 9px;
}

.input-box {
    position: relative;
}

.input-box input {
    width: 100%;
    height: 49px;
    padding: 0 15px;
    border: 1px solid #cbd5e1;
    border-radius: 9px;
    outline: none;
    font-size: 14px;
    color: #1e293b;
    transition: 0.3s;
}

.input-box input:focus {
    border-color: #2563eb;
    box-shadow: 0 0 0 3px rgba(37,99,235,0.12);
}

.password-input {
    padding-right: 48px !important;
}

.toggle-password {
    position: absolute;
    right: 13px;
    top: 50%;
    transform: translateY(-50%);
    border: none;
    background: transparent;
    color: #64748b;
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 5px;
}

.toggle-password:hover {
    color: #2563eb;
}

.toggle-password svg {
    width: 21px;
    height: 21px;
}

.error {
    background: #fef2f2;
    border: 1px solid #fecaca;
    color: #b91c1c;
    padding: 12px;
    border-radius: 8px;
    font-size: 13px;
    margin-bottom: 20px;
}

.login-button {
    width: 100%;
    height: 50px;
    background: #2563eb;
    color: white;
    border: none;
    border-radius: 9px;
    font-size: 15px;
    font-weight: 600;
    cursor: pointer;
    transition: 0.3s;
    margin-top: 5px;
}

.login-button:hover {
    background: #1d4ed8;
    transform: translateY(-1px);
    box-shadow: 0 6px 15px rgba(37,99,235,0.25);
}

.footer {
    text-align: center;
    border-top: 1px solid #e2e8f0;
    margin-top: 28px;
    padding-top: 18px;
    color: #94a3b8;
    font-size: 12px;
}
</style>
</head>

<body>

<div class="login-container">

    <div class="logo">
        <div class="logo-icon">DSS</div>
        <h1>Specialization <span>DSS</span></h1>
        <p>Decision Support System</p>
    </div>

    <div class="welcome">
        <h2>Welcome Back!</h2>
        <p>Please sign in to access the administrator dashboard.</p>
    </div>

    <?php if ($error): ?>
        <div class="error">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <form method="POST">

        <div class="form-group">
            <label for="username">Username</label>
            <div class="input-box">
                <input
                    type="text"
                    id="username"
                    name="username"
                    placeholder="Enter your username"
                    autocomplete="username"
                    required
                >
            </div>
        </div>

        <div class="form-group">
            <label for="password">Password</label>

            <div class="input-box">
                <input
                    type="password"
                    id="password"
                    name="password"
                    class="password-input"
                    placeholder="Enter your password"
                    autocomplete="current-password"
                    required
                >

                <button
                    type="button"
                    class="toggle-password"
                    id="togglePassword"
                    aria-label="Show password"
                    aria-pressed="false"
                >
                    <svg id="eyeIcon"
                         viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="2"
                         stroke-linecap="round"
                         stroke-linejoin="round">
                        <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7z"/>
                        <circle cx="12" cy="12" r="3"/>
                    </svg>
                </button>
            </div>
        </div>

        <button type="submit" class="login-button">
            Sign In
        </button>

    </form>

    <div class="footer">
        © 2026 Specialization DSS | Admin Panel
    </div>

</div>

<script>
const passwordInput = document.getElementById('password');
const toggleButton = document.getElementById('togglePassword');
const eyeIcon = document.getElementById('eyeIcon');

toggleButton.addEventListener('click', function () {
    const isHidden = passwordInput.type === 'password';

    passwordInput.type = isHidden ? 'text' : 'password';

    toggleButton.setAttribute(
        'aria-label',
        isHidden ? 'Hide password' : 'Show password'
    );

    toggleButton.setAttribute('aria-pressed', String(isHidden));

    if (isHidden) {
        eyeIcon.innerHTML = `
            <path d="M3 3l18 18"/>
            <path d="M10.6 10.6a2 2 0 0 0 2.8 2.8"/>
            <path d="M9.9 5.2A10.8 10.8 0 0 1 12 5c6.4 0 10 7 10 7a15.8 15.8 0 0 1-3 3.8"/>
            <path d="M6.2 6.2C3.5 8 2 12 2 12s3.6 7 10 7c1.3 0 2.5-.3 3.6-.8"/>
        `;
    } else {
        eyeIcon.innerHTML = `
            <path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7z"/>
            <circle cx="12" cy="12" r="3"/>
        `;
    }
});
</script>

</body>
</html>
