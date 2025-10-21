<?php
$msg = isset($_GET['msg']) ? $_GET['msg'] : "";
?>
<!DOCTYPE html>
<html lang="id">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk - Zephyr Botanica</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', system-ui, sans-serif;
            min-height: 100vh;
            display: flex;
        }

        .login-wrapper {
            display: flex;
            width: 100%;
            min-height: 100vh;
        }

        /* Left Side - Login Form */
        .login-container {
            background: white;
            width: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 40px;
        }

        .login-form {
            width: 100%;
            max-width: 400px;
        }

        .brand {
            text-align: center;
            margin-bottom: 40px;
        }

        .brand-logo {
            width: 150px;
            height: 100%;
            object-fit: cover;
            margin-bottom: -40px;
        }

        .brand h1 {
            font-size: 28px;
            font-weight: 700;
            color: #1a1a1a;
            margin-bottom: 8px;
        }

        .brand p {
            color: #666666;
            font-size: 16px;
            font-weight: 400;
        }

        .form-group {
            margin-bottom: 24px;
        }

        .form-label {
            display: block;
            font-size: 14px;
            font-weight: 500;
            color: #1a1a1a;
            margin-bottom: 8px;
        }

        .form-input {
            width: 100%;
            padding: 16px;
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            font-size: 16px;
            background: #fafafa;
            color: #1a1a1a;
            outline: none;
            transition: all 0.2s ease;
        }

        .form-input:focus {
            border-color: #1a1a1a;
            background: white;
        }

        .form-input::placeholder {
            color: #999999;
        }

        .login-button {
            width: 100%;
            padding: 16px;
            background: #1a1a1a;
            border: none;
            border-radius: 8px;
            color: white;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: background-color 0.2s ease;
            margin-bottom: 32px;
        }

        .login-button:hover {
            background: #333333;
        }

        .divider {
            text-align: center;
            position: relative;
        }

        .divider::before {
            content: '';
            position: absolute;
            top: 130%;
            left: 0;
            right: 0;
            height: 1px;
            background: #e0e0e0;
        }

        .divider span {
            background: white;
            padding: 0 16px;
            color: #666666;
            font-size: 14px;
        }

        .register-link {
            text-align: center;
            color: #666666;
            font-size: 14px;
        }

        .register-link a {
            color: #1a1a1a;
            text-decoration: none;
            font-weight: 600;
        }

        .register-link a:hover {
            text-decoration: underline;
        }

        .alert {
            padding: 16px;
            border-radius: 8px;
            margin-bottom: 24px;
            font-size: 14px;
        }

        .alert.error {
            background: #fff5f5;
            border: 1px solid #fed7d7;
            color: #c53030;
        }

        .alert.success {
            background: #f0fff4;
            border: 1px solid #9ae6b4;
            color: #22543d;
        }

        /* Right Side - Image */
        .image-container {
            width: 50%;
            position: relative;
            overflow: hidden;
        }

        .image-container::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: url('image/Rain.jpg') center/cover;
            opacity: 0.8;
        }

        .image-overlay {
            position: absolute;
            bottom: 40px;
            left: 40px;
            z-index: 1;
        }

        .image-overlay h2 {
            font-size: 36px;
            color: white;
            font-weight: 700;
            margin-bottom: 12px;
            line-height: 1.2;
            text-shadow: 2px 2px 0 rgba(0, 0, 0, 0.7);
        }

        .image-overlay p {
            font-size: 18px;
            opacity: 0.9;
            max-width: 400px;
            line-height: 1.4;
            color: white;
            text-shadow: 2px 2px 0 rgba(0, 0, 0, 0.7);
        }

        /* Mobile Responsive */
        @media (max-width: 768px) {
            .login-wrapper {
                flex-direction: column;
            }

            .login-container {
                width: 100%;
                padding: 32px 24px;
                min-height: auto;
            }

            .image-container {
                width: 100%;
                height: 200px;
                order: -1;
            }

            .image-overlay {
                bottom: 20px;
                left: 20px;
            }

            .image-overlay h2 {
                font-size: 24px;
            }

            .image-overlay p {
                font-size: 14px;
                max-width: 280px;
            }

            .brand h1 {
                font-size: 24px;
            }

            .brand p {
                font-size: 14px;
            }

            .brand-logo {
                width: 50px;
                height: 50px;
            }

            .form-input {
                padding: 14px;
                font-size: 16px;
            }

            .login-button {
                padding: 14px;
            }
        }

        /* Small Mobile */
        @media (max-width: 480px) {
            .login-container {
                padding: 24px 16px;
            }

            .brand {
                margin-bottom: 32px;
            }

            .form-group {
                margin-bottom: 20px;
            }

            .divider {
                margin: 24px 0;
            }

            .image-container {
                height: 160px;
            }

            .image-overlay {
                bottom: 16px;
                left: 16px;
            }

            .image-overlay h2 {
                font-size: 20px;
            }

            .image-overlay p {
                font-size: 13px;
            }
        }
    </style>
</head>

<body>
    <div class="login-wrapper">
        <!-- Left Side - Login Form -->
        <div class="login-container">
            <div class="login-form">
                <div class="brand">
                    <img src="image/logo Z.png" alt="Logo Zephyr Botanica" class="brand-logo">
                    <h1>Zephyr Botanica</h1>
                    <p>Selamat datang kembali</p>
                </div>

                <?php if ($msg != "") { 
                    $alertClass = (stripos($msg, 'berhasil') !== false) ? 'success' : 'error';
                ?>
                    <div id="alert" class="alert <?= $alertClass ?>" style="
                        position: fixed;
                        top: 20px;
                        right: 20px;
                        min-width: 250px;
                        z-index: 9999;
                        display: flex;
                        justify-content: space-between;
                        align-items: center;
                    ">
                        <span><?= htmlspecialchars($msg) ?></span>
                        <span id="countdown" style="margin-left: 12px; font-weight: bold;">3</span>
                    </div>
                <?php } ?>


                <form action="login_proses.php" method="POST">
                    <div class="form-group">
                        <label for="username" class="form-label">Email*</label>
                        <input type="text" id="username" name="username" class="form-input"
                            placeholder="Masukkan email Anda" required autocomplete="username">
                    </div>

                    <div class="form-group">
                        <label for="password" class="form-label">Kata Sandi</label>
                        <input type="password" id="password" name="password" class="form-input"
                            placeholder="Masukkan kata sandi Anda" required autocomplete="current-password">
                    </div>

                    <button type="submit" class="login-button">
                        Masuk
                    </button>
                </form>
                <div class="register-link">
                    Belum punya akun? <a href="register.php">Daftar</a>
                </div>
            </div>
        </div>

        <!-- Right Side - Image -->
        <div class="image-container">
            <div class="image-overlay">
                <h2>Zephyr Botanica</h2>
                <p>Terinspirasi dari bahasa latin Rain Lily, <br>
                    bunga yang mekar setelah hujan, <br>
                    menghadirkan kesegaran dan ketenangan alam.</p>
            </div>
        </div>
    </div>

<script>
// contoh: duration sudah dipakai untuk hitung mundur
let duration = 3;
let countdownEl = document.getElementById("countdown");
let alertEl = document.getElementById("alert");

if (countdownEl && alertEl) {
    let timer = setInterval(function() {
        duration--;
        countdownEl.textContent = duration;
        if (duration <= 0) {
            clearInterval(timer);
            alertEl.style.transition = "opacity 1s ease, transform 1s ease";
            alertEl.style.opacity = "0";
            alertEl.style.transform = "translateX(50px)";
            setTimeout(()=> alertEl.remove(), 500);
        }
    }, 1000);

    // Hapus param ?msg=... dari URL supaya saat refresh alert tidak muncul lagi
    if (window.history && window.history.replaceState) {
        const cleanUrl = window.location.pathname + window.location.hash;
        window.history.replaceState(null, '', cleanUrl);
    }
}
</script>
</body>

</html>