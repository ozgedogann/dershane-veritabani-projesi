<?php
require_once "db.php";

// Kullanıcı zaten giriş yapmışsa kendi paneline yönlendir
if (isset($_SESSION['role'])) {
    if ($_SESSION['role'] === 'student') {
        header("Location: student_dashboard.php");
        exit();
    } elseif ($_SESSION['role'] === 'teacher') {
        header("Location: teacher_dashboard.php");
        exit();
    }
}

$error = "";

// Giriş butonuna basıldığında çalışacak PHP bloğu
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $role = $_POST['role'] ?? 'student';
    $email = trim($_POST['email'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if (empty($email) || empty($password)) {
        $error = "Lütfen e-posta ve şifre alanlarını doldurun.";
    } else {
        if ($role === 'student') {
            $stmt = $conn->prepare("SELECT student_id AS id, name, sname, email, password FROM students WHERE email = ?");
        } else {
            $stmt = $conn->prepare("SELECT teacher_id AS id, name, sname, email, password FROM teachers WHERE email = ?");
        }

        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($result->num_rows === 0) {
            $error = "Hatalı e-posta! Bu rol için kayıtlı kullanıcı bulunamadı.";
        } else {
            $user = $result->fetch_assoc();
            if ($password !== $user['password']) {
                $error = "Girdiğiniz şifre hatalı!";
            } else {
                // Giriş başarılı: bilgileri oturuma kaydet
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['role'] = $role;
                $_SESSION['fullname'] = $user['name'] . " " . $user['sname'];
                $_SESSION['email'] = $user['email'];

                if ($role === 'student') {
                    header("Location: student_dashboard.php");
                } else {
                    header("Location: teacher_dashboard.php");
                }
                exit();
            }
        }
        $stmt->close();
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dershane Portalı - Giriş</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: linear-gradient(135deg, #1e3c72, #2a5298); min-height: 100vh; display: flex; align-items: center; }
        .login-card { border-radius: 16px; box-shadow: 0 10px 30px rgba(0,0,0,0.25); }
    </style>
</head>
<body>
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-5">
            <div class="card login-card p-4 bg-white">
                <div class="text-center mb-4">
                    <h3 class="fw-bold text-primary">Akıllı Dershane Sistemi</h3>
                    <p class="text-muted mb-0">Öğrenci ve Öğretmen Giriş Portalı</p>
                </div>

                <?php if (!empty($error)): ?>
                    <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>

                <form method="POST" action="">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Giriş Türü</label>
                        <div class="d-flex gap-3">
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="role" id="roleStudent" value="student" checked>
                                <label class="form-check-label" for="roleStudent">Öğrenci Girişi</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="role" id="roleTeacher" value="teacher">
                                <label class="form-check-label" for="roleTeacher">Öğretmen Girişi</label>
                            </div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">E-posta Adresi</label>
                        <input type="email" name="email" class="form-control" placeholder="ornek@ogrenci.com" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Şifre</label>
                        <input type="password" name="password" class="form-control" placeholder="******" required>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">Giriş Yap</button>
                </form>

                <div class="text-center mt-3">
                    <span>Hesabın yok mu?</span> <a href="register.php" class="text-decoration-none fw-semibold">Kayıt Ol</a>
                </div>

                <hr>
                <div class="small text-muted">
                    <strong>Test Hesapları (Şifre: 123456):</strong><br>
                    Öğrenci: <code>ali@ogrenci.com</code><br>
                    Öğretmen: <code>ahmet@dershane.com</code>
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>