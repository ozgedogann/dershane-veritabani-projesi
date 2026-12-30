<?php
require_once "db.php";

// Hem öğrenci hem öğretmen giriş yapmışsa bu sayfayı kullanabilir
if (!isset($_SESSION['role'])) {
    header("Location: index.php");
    exit();
}

$role = $_SESSION['role'];
$back_url = ($role === 'teacher') ? 'teacher_dashboard.php' : 'student_dashboard.php';
$nav_bg = ($role === 'teacher') ? 'linear-gradient(90deg, #134e5e, #2c7744)' : 'linear-gradient(90deg, #1e3c72, #2a5298)';

// Dinamik sorgu için ders listesini çek
$courses_res = $conn->query("SELECT course_name FROM courses ORDER BY course_name ASC");
$course_names = [];
while ($c = $courses_res->fetch_assoc()) {
    $course_names[] = $c['course_name'];
}

$selected_query = $_POST['query_type'] ?? 'agg1';
$min_net = isset($_POST['min_net']) ? floatval($_POST['min_net']) : 20.0;
$selected_course = $_POST['course_name'] ?? 'Matematik';
$min_duration = isset($_POST['min_duration']) ? intval($_POST['min_duration']) : 20;

$query_title = "";
$displayed_sql = "";
$result_rows = [];
$columns = [];
$error = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    switch ($selected_query) {
        // 1. AGGREGATE QUERY 1
        case 'agg1':
            $query_title = "Aggregate Sorgu 1: Derslere Göre Toplam Video Sayısı ve Süresi (COUNT + SUM + GROUP BY)";
            $sql = "SELECT c.course_name AS Ders, COUNT(v.video_id) AS Video_Sayisi, SUM(v.duration_min) AS Toplam_Sure_Dk
FROM courses c
JOIN lesson_videos v ON c.course_id = v.course_id
GROUP BY c.course_id, c.course_name
ORDER BY Toplam_Sure_Dk DESC";
            $displayed_sql = $sql;
            $res = $conn->query($sql);
            break;

        // 2. AGGREGATE QUERY 2
        case 'agg2':
            $query_title = "Aggregate Sorgu 2: En Az 2 Deneme Kaydı Olan Öğrencilerin Ders Ortalamaları (AVG + HAVING)";
            $sql = "SELECT CONCAT(s.name, ' ', s.sname) AS Ogrenci, c.course_name AS Ders,
       COUNT(e.result_id) AS Deneme_Sayisi, ROUND(AVG(e.net_score), 2) AS Ortalama_Net
FROM exam_results e
JOIN students s ON e.student_id = s.student_id
JOIN courses c ON e.course_id = c.course_id
GROUP BY s.student_id, s.name, s.sname, c.course_id, c.course_name
HAVING COUNT(e.result_id) >= 2
ORDER BY Ortalama_Net DESC";
            $displayed_sql = $sql;
            $res = $conn->query($sql);
            break;

        // 3. COMPLEX JOIN QUERY 1 (NOT EXISTS)
        case 'join1':
            $query_title = "Complex Join Sorgu 1: Hiç Fizik Denemesine Girmemiş Öğrenciler (NOT EXISTS + Alt Sorgu)";
            $sql = "SELECT s.name AS Ad, s.sname AS Soyad, s.grade_level AS Sinif, s.email AS Eposta
FROM students s
WHERE NOT EXISTS (
    SELECT *
    FROM exam_results e
    JOIN courses c ON e.course_id = c.course_id
    WHERE e.student_id = s.student_id AND c.course_name = 'Fizik'
)";
            $displayed_sql = $sql;
            $res = $conn->query($sql);
            break;

        // 4. COMPLEX JOIN QUERY 2 (4 Tablolu Birleştirme)
        case 'join2':
            $query_title = "Complex Join Sorgu 2: Müfredatta 'Tamamlandı' İşaretli Konuların Videoları (4 Tablo JOIN)";
            $sql = "SELECT c.course_name AS Ders, ct.topic_name AS Tamamlanan_Konu, v.title AS Video_Basligi,
       CONCAT(t.name, ' ', t.sname) AS Ogretmen, v.duration_min AS Sure_Dk
FROM lesson_videos v
JOIN curriculum_topics ct ON v.topic_id = ct.topic_id
JOIN courses c ON v.course_id = c.course_id
JOIN teachers t ON v.teacher_id = t.teacher_id
WHERE ct.status = 'Tamamlandı'
ORDER BY c.course_name";
            $displayed_sql = $sql;
            $res = $conn->query($sql);
            break;

        // 5. DYNAMIC QUERY 1
        case 'dyn1':
            $query_title = "Dinamik Sorgu 1: Genel Ortalaması {$min_net} Net ve Üzerinde Olan Öğrenciler";
            $stmt = $conn->prepare("SELECT CONCAT(name, ' ', sname) AS Ogrenci, grade_level AS Sinif, email AS Eposta, avg_net AS Genel_Ortalama_Net
FROM students
WHERE avg_net >= ?
ORDER BY avg_net DESC");
            $stmt->bind_param("d", $min_net);
            $stmt->execute();
            $res = $stmt->get_result();
            $displayed_sql = "SELECT CONCAT(name, ' ', sname) AS Ogrenci, grade_level AS Sinif, email AS Eposta, avg_net AS Genel_Ortalama_Net\nFROM students\nWHERE avg_net >= " . $min_net . "\nORDER BY avg_net DESC";
            break;

        // 6. DYNAMIC QUERY 2
        case 'dyn2':
            $query_title = "Dinamik Sorgu 2: '{$selected_course}' Dersinde En Az {$min_duration} Dakika Olan Videolar";
            $stmt = $conn->prepare("SELECT c.course_name AS Ders, v.title AS Video_Basligi, CONCAT(t.name, ' ', t.sname) AS Ogretmen,
       v.duration_min AS Sure_Dk, v.upload_date AS Yukleme_Tarihi
FROM lesson_videos v
JOIN courses c ON v.course_id = c.course_id
JOIN teachers t ON v.teacher_id = t.teacher_id
WHERE c.course_name = ? AND v.duration_min >= ?
ORDER BY v.duration_min DESC");
            $stmt->bind_param("si", $selected_course, $min_duration);
            $stmt->execute();
            $res = $stmt->get_result();
            $displayed_sql = "SELECT c.course_name AS Ders, v.title AS Video_Basligi, CONCAT(t.name, ' ', t.sname) AS Ogretmen,\n       v.duration_min AS Sure_Dk, v.upload_date AS Yukleme_Tarihi\nFROM lesson_videos v\nJOIN courses c ON v.course_id = c.course_id\nJOIN teachers t ON v.teacher_id = t.teacher_id\nWHERE c.course_name = '" . htmlspecialchars($selected_course) . "' AND v.duration_min >= " . $min_duration . "\nORDER BY v.duration_min DESC";
            break;

        // 7. VIEW 1
        case 'view1':
            $query_title = "View 1 (v_student_course_stats): Öğrencilerin Ders Bazlı Net İstatistikleri";
            $sql = "SELECT student_fullname AS Ogrenci, course_name AS Ders, exam_count AS Deneme_Sayisi,
       avg_course_net AS Ortalama_Net, min_net AS En_Dusuk, max_net AS En_Yuksek
FROM v_student_course_stats
ORDER BY student_fullname, avg_course_net DESC";
            $displayed_sql = $sql;
            $res = $conn->query($sql);
            break;

        // 8. VIEW 2
        case 'view2':
            $query_title = "View 2 (v_teacher_etut_panel): Tüm Etüt Talepleri ve Öğretmen/Saat Eşleşmeleri";
            $sql = "SELECT student_name AS Ogrenci, teacher_name AS Ogretmen, course_name AS Ders,
       topic_name AS Konu, day_of_week AS Gun, start_time AS Baslangic, status AS Durum
FROM v_teacher_etut_panel
ORDER BY request_date DESC";
            $displayed_sql = $sql;
            $res = $conn->query($sql);
            break;

        default:
            $res = false;
            $error = "Geçersiz sorgu seçimi.";
    }

    if ($res) {
        $fields = $res->fetch_fields();
        foreach ($fields as $f) {
            $columns[] = $f->name;
        }
        while ($row = $res->fetch_assoc()) {
            $result_rows[] = $row;
        }
    } elseif (empty($error)) {
        $error = "Sorgu çalıştırılırken hata oluştu: " . $conn->error;
    }
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>SQL Sorguları & Veritabanı Analizleri</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background-color: #f4f6f9; }
        .navbar { background: <?= $nav_bg ?>; }
        .card { border: none; border-radius: 12px; box-shadow: 0 3px 12px rgba(0,0,0,0.06); }
        .sql-box { background: #1e1e1e; color: #dcdcdc; padding: 14px; border-radius: 8px; font-family: Consolas, monospace; font-size: 0.85rem; white-space: pre-wrap; }
    </style>
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-dark mb-4">
    <div class="container">
        <a class="navbar-brand fw-bold" href="<?= $back_url ?>">Akıllı Dershane | SQL Sorgu Merkezi</a>
        <div class="d-flex gap-2 align-items-center">
            <a href="<?= $back_url ?>" class="btn btn-outline-light btn-sm">← Panele Dön</a>
            <a href="logout.php" class="btn btn-danger btn-sm">Çıkış Yap</a>
        </div>
    </div>
</nav>

<div class="container pb-5">

    <div class="card p-4 mb-4">
        <h5 class="fw-bold text-primary mb-1">🔍 Veritabanı Sorgu Çalıştırma Ekranı</h5>
        <p class="text-muted small mb-3">Aşağıdaki 8 zorunlu SQL sorgusundan (Aggregate, Complex Join, Dynamic, View) birini seçip <strong>Sorguyu Çalıştır</strong> butonuna basın.</p>

        <form method="POST">
            <div class="table-responsive">
                <table class="table table-bordered align-middle small">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 60px;" class="text-center">Seç</th>
                            <th style="width: 170px;">Sorgu Türü</th>
                            <th>Açıklama & Parametreler</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="text-center"><input class="form-check-input" type="radio" name="query_type" value="agg1" <?= ($selected_query === 'agg1') ? 'checked' : '' ?>></td>
                            <td><span class="badge bg-primary">Aggregate 1</span></td>
                            <td>Derslere göre toplam video sayısı ve toplam video süresi (dakika).</td>
                        </tr>
                        <tr>
                            <td class="text-center"><input class="form-check-input" type="radio" name="query_type" value="agg2" <?= ($selected_query === 'agg2') ? 'checked' : '' ?>></td>
                            <td><span class="badge bg-primary">Aggregate 2</span></td>
                            <td>En az 2 deneme kaydı olan öğrencilerin ders bazlı ortalama netleri (<code>GROUP BY ... HAVING</code>).</td>
                        </tr>
                        <tr>
                            <td class="text-center"><input class="form-check-input" type="radio" name="query_type" value="join1" <?= ($selected_query === 'join1') ? 'checked' : '' ?>></td>
                            <td><span class="badge bg-success">Complex Join 1</span></td>
                            <td>Hiç <strong>Fizik</strong> deneme sınavına girmemiş öğrencileri bul (<code>NOT EXISTS</code> alt sorgusu).</td>
                        </tr>
                        <tr>
                            <td class="text-center"><input class="form-check-input" type="radio" name="query_type" value="join2" <?= ($selected_query === 'join2') ? 'checked' : '' ?>></td>
                            <td><span class="badge bg-success">Complex Join 2</span></td>
                            <td>Müfredatta <strong>Tamamlandı</strong> durumundaki konulara ait ders videoları ve öğretmenleri (4 tablo birleştirme).</td>
                        </tr>
                        <tr>
                            <td class="text-center"><input class="form-check-input" type="radio" name="query_type" value="dyn1" <?= ($selected_query === 'dyn1') ? 'checked' : '' ?>></td>
                            <td><span class="badge bg-warning text-dark">Dynamic 1</span></td>
                            <td class="d-flex flex-wrap align-items-center gap-2">
                                <span>Genel deneme ortalaması şu netin üzerinde olan öğrenciler:</span>
                                <input type="number" step="0.5" name="min_net" value="<?= htmlspecialchars($min_net) ?>" class="form-control form-control-sm" style="width: 90px;">
                                <span>Net</span>
                            </td>
                        </tr>
                        <tr>
                            <td class="text-center"><input class="form-check-input" type="radio" name="query_type" value="dyn2" <?= ($selected_query === 'dyn2') ? 'checked' : '' ?>></td>
                            <td><span class="badge bg-warning text-dark">Dynamic 2</span></td>
                            <td class="d-flex flex-wrap align-items-center gap-2">
                                <span>Ders:</span>
                                <select name="course_name" class="form-select form-select-sm" style="width: 140px;">
                                    <?php foreach ($course_names as $cn): ?>
                                        <option value="<?= htmlspecialchars($cn) ?>" <?= ($selected_course === $cn) ? 'selected' : '' ?>>
                                            <?= htmlspecialchars($cn) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <span>ve süresi en az</span>
                                <input type="number" name="min_duration" value="<?= intval($min_duration) ?>" class="form-control form-control-sm" style="width: 80px;">
                                <span>dk olan videolar.</span>
                            </td>
                        </tr>
                        <tr>
                            <td class="text-center"><input class="form-check-input" type="radio" name="query_type" value="view1" <?= ($selected_query === 'view1') ? 'checked' : '' ?>></td>
                            <td><span class="badge bg-dark">View 1</span></td>
                            <td><code>v_student_course_stats</code> görünümünden tüm öğrencilerin ders bazlı net istatistikleri.</td>
                        </tr>
                        <tr>
                            <td class="text-center"><input class="form-check-input" type="radio" name="query_type" value="view2" <?= ($selected_query === 'view2') ? 'checked' : '' ?>></td>
                            <td><span class="badge bg-dark">View 2</span></td>
                            <td><code>v_teacher_etut_panel</code> görünümünden tüm etüt talepleri ve onay durumları.</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <button type="submit" class="btn btn-primary fw-semibold px-4">▶ Sorguyu Çalıştır (Execute)</button>
        </form>
    </div>

    <?php if (!empty($error)): ?>
        <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <?php if ($_SERVER["REQUEST_METHOD"] === "POST" && empty($error)): ?>
        <div class="card p-4">
            <h6 class="fw-bold text-success mb-2"><?= htmlspecialchars($query_title) ?></h6>

            <div class="mb-3">
                <div class="small text-muted fw-semibold mb-1">Çalıştırılan SQL Kodu:</div>
                <div class="sql-box"><?= htmlspecialchars($displayed_sql) ?></div>
            </div>

            <div class="small text-muted fw-semibold mb-2">Sorgu Sonucu (<?= count($result_rows) ?> kayıt bulundu):</div>
            <?php if (empty($result_rows)): ?>
                <div class="alert alert-info mb-0">Bu kritere uygun kayıt bulunamadı. (Dinamik değerleri değiştirip tekrar deneyebilirsiniz.)</div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-striped table-hover align-middle small mb-0">
                        <thead class="table-dark">
                            <tr>
                                <?php foreach ($columns as $col): ?>
                                    <th><?= htmlspecialchars($col) ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($result_rows as $r): ?>
                                <tr>
                                    <?php foreach ($columns as $col): ?>
                                        <td><?= htmlspecialchars((string)$r[$col]) ?></td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>