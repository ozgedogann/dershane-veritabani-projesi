<?php
require_once "db.php";

$error = "";
$success = "";

// Öğretmen kaydı için ders listesini veritabanından çek
$courses_result = $conn->query("SELECT course_id, course_name FROM courses ORDER BY course_name ASC");

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $role = $_POST['role'] ?? 'student';
    $email = trim($_POST['email'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $name = trim($_POST['name'] ?? '');
    $sname = trim($_POST['sname'] ?? '');
    $grade_level = trim($_POST['grade_level'] ?? '');
    $course_id = intval($_POST['course_id'] ?? 0);
    $phone = trim($_POST['phone'] ?? '');

    // 1. Domain Constraint (Alan Kısıtı) Kontrolleri
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Geçerli bir e-posta adresi giriniz!";
    } elseif (!preg_match("/^[\p{L}\s]+$/u", $name) || !preg_match("/^[\p{L}\s]+$/u", $sname)) {
        $error = "Geçersiz ad veya soyad! Ad ve soyad yalnızca harflerden oluşmalıdır.";
    } elseif (strlen($password) < 6) {
        $error = "Şifre en az 6 karakter olmalıdır!";
    } else {
        if ($role === 'student') {
            if (empty($grade_level)) {
                $error = "Lütfen sınıf/alan bilgisini seçiniz.";
            } else {
                // 2. Key Constraint (Mükerrer E-posta) Kontrolü
                $check = $conn->prepare("SELECT student_id FROM students WHERE email = ?");
                $check->bind_param("s", $email);
                $check->execute();
                if ($check->get_result()->num_rows > 0) {
                    $error = "Bu e-posta adresi zaten kayıtlı!";
                } else {
                    $stmt = $conn->prepare("INSERT INTO students (email, password, name, sname, grade_level) VALUES (?, ?, ?, ?, ?)");
                    $stmt->bind_param("sssss", $email, $password, $name, $sname, $grade_level);
                    if ($stmt->execute()) {
                        $success = "Öğrenci kaydınız başarıyla oluşturuldu! Giriş yapabilirsiniz.";
                    } else {
                        $error = "Kayıt sırasında veritabanı hatası oluştu: " . $conn->error;
                    }
                    $stmt->close();
                }
                $check->close();
            }
        } else {
            if ($course_id <= 0) {
                $error = "Lütfen branş dersinizi seçiniz.";
            } else {
                $check = $conn->prepare("SELECT teacher_id FROM teachers WHERE email = ?");
                $check->bind_param("s", $email);
                $check->execute();
                if ($check->get_result()->num_rows > 0) {
                    $error = "Bu e-posta adresi zaten kayıtlı!";
                } else {
                    $stmt = $conn->prepare("INSERT INTO teachers (email, password, name, sname, course_id, phone) VALUES (?, ?, ?, ?, ?, ?)");
                    $stmt->bind_param("ssssis", $email, $password, $name, $sname, $course_id, $phone);
                    if ($stmt->execute()) {
                        $success = "Öğretmen kaydınız başarıyla oluşturuldu! Giriş yapabilirsiniz.";
                    } else {
                        $error = "Kayıt sırasında veritabanı hatası oluştu: " . $conn->error;
                    }
                    $stmt->close();
                }
                $check->close();
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kayıt Ol - Akıllı Dershane</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background: linear-gradient(135deg, #1e3c72, #2a5298); min-height: 100vh; display: flex; align-items: center; padding: 20px 0; }
        .register-card { border-radius: 16px; box-shadow: 0 10px 30px rgba(0,0,0,0.25); }
    </style>
</head>
<body>
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-6">
            <div class="card register-card p-4 bg-white">
                <h3 class="fw-bold text-primary text-center mb-3">Yeni Hesap Oluştur</h3>

                <?php if (!empty($error)): ?>
                    <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>

                <?php if (!empty($success)): ?>
                    <div class="alert alert-success">
                        <?= htmlspecialchars($success) ?>
                        <a href="index.php" class="alert-link">Giriş Sayfasına Git</a>
                    </div>
                <?php endif; ?>

                <form method="POST" action="">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Hesap Türü</label>
                        <select name="role" id="roleSelect" class="form-select" onchange="toggleFields()">
                            <option value="student">Öğrenci</option>
                            <option value="teacher">Öğretmen</option>
                        </select>
                    </div>

                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Ad</label>
                            <input type="text" name="name" class="form-control" required>
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Soyad</label>
                            <input type="text" name="sname" class="form-control" required>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">E-posta Adresi</label>
                        <input type="email" name="email" class="form-control" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label">Şifre (En az 6 karakter)</label>
                        <input type="password" name="password" class="form-control" required>
                    </div>

                    <!-- Sadece Öğrenci için görünen alan -->
                    <div id="studentFields" class="mb-3">
                        <label class="form-label">Sınıf / Alan</label>
                        <select name="grade_level" class="form-select">
                            <option value="12. Sınıf Sayısal">12. Sınıf Sayısal</option>
                            <option value="12. Sınıf EA">12. Sınıf Eşit Ağırlık</option>
                            <option value="12. Sınıf Sözel">12. Sınıf Sözel</option>
                            <option value="11. Sınıf">11. Sınıf</option>
                            <option value="Mezun">Mezun</option>
                        </select>
                    </div>

                    <!-- Sadece Öğretmen için görünen alanlar -->
                    <div id="teacherFields" style="display: none;">
                        <div class="mb-3">
                            <label class="form-label">Branş (Ders)</label>
                            <select name="course_id" class="form-select">
                                <?php while ($c = $courses_result->fetch_assoc()): ?>
                                    <option value="<?= $c['course_id'] ?>"><?= htmlspecialchars($c['course_name']) ?></option>
                                <?php endwhile; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Telefon Numarası</label>
                            <input type="text" name="phone" class="form-control" placeholder="05XX XXX XX XX">
                        </div>
                    </div>

                    <button type="submit" class="btn btn-success w-100 py-2 fw-semibold">Kayıt Ol</button>
                </form>

                <div class="text-center mt-3">
                    <a href="index.php" class="text-decoration-none">← Giriş Sayfasına Dön</a>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
function toggleFields() {
    const role = document.getElementById("roleSelect").value;
    document.getElementById("studentFields").style.display = (role === "student") ? "block" : "none";
    document.getElementById("teacherFields").style.display = (role === "teacher") ? "block" : "none";
}
</script>
</body>
</html>