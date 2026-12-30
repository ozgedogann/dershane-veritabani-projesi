<?php
require_once "db.php";

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header("Location: index.php");
    exit();
}

$student_id = $_SESSION['user_id'];

// Öğrencinin sınıf bilgisini çek
$stu_stmt = $conn->prepare("SELECT name, sname, grade_level FROM students WHERE student_id = ?");
$stu_stmt->bind_param("i", $student_id);
$stu_stmt->execute();
$student = $stu_stmt->get_result()->fetch_assoc();
$stu_stmt->close();

$grade_level = $student['grade_level'];

// Öğrencinin sınıfına ait normal ders programını çek
$sch_stmt = $conn->prepare("
    SELECT cs.*, c.course_name, CONCAT(t.name, ' ', t.sname) AS teacher_name
    FROM class_schedule cs
    JOIN courses c ON cs.course_id = c.course_id
    JOIN teachers t ON cs.teacher_id = t.teacher_id
    WHERE cs.grade_level = ?
    ORDER BY FIELD(cs.day_of_week, 'Pazartesi','Salı','Çarşamba','Perşembe','Cuma','Cumartesi','Pazar'), cs.start_time ASC
");
$sch_stmt->bind_param("s", $grade_level);
$sch_stmt->execute();
$sch_res = $sch_stmt->get_result();

$days = ['Pazartesi', 'Salı', 'Çarşamba', 'Perşembe', 'Cuma', 'Cumartesi'];
$schedule_by_day = [];
foreach ($days as $d) {
    $schedule_by_day[$d] = [];
}
while ($row = $sch_res->fetch_assoc()) {
    $schedule_by_day[$row['day_of_week']][] = $row;
}
$sch_stmt->close();

// Haftalık deneme sınavı takvimini çek
$cal_res = $conn->query("SELECT * FROM exam_calendar ORDER BY exam_date ASC");
$today = date('Y-m-d');
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ders Programı & Deneme Takvimi</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background-color: #f4f6f9; }
        .navbar { background: linear-gradient(90deg, #1e3c72, #2a5298); }
        .card { border: none; border-radius: 12px; box-shadow: 0 3px 12px rgba(0,0,0,0.06); }
        .day-card { border-top: 4px solid #0d6efd; }
        .exam-day-card { border-top: 4px solid #dc3545; background-color: #fff8f8; }
    </style>
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-dark mb-4">
    <div class="container">
        <a class="navbar-brand fw-bold" href="student_dashboard.php">Akıllı Dershane | Öğrenci</a>
        <div class="d-flex gap-2 align-items-center flex-wrap">
            <a href="student_dashboard.php" class="btn btn-outline-light btn-sm">Videolar & Etüt</a>
            <a href="student_schedule.php" class="btn btn-light btn-sm fw-semibold">Ders Programı & Takvim</a>
            <a href="student_exams.php" class="btn btn-outline-light btn-sm">Deneme Analizi & AI Program</a>
            <a href="queries.php" class="btn btn-outline-warning btn-sm">SQL Sorguları</a>
            <a href="logout.php" class="btn btn-danger btn-sm">Çıkış Yap</a>
        </div>
    </div>
</nav>

<div class="container pb-5">

    <!-- NORMAL HAFTALIK DERS PROGRAMI -->
    <div class="card p-4 mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
            <div>
                <h5 class="fw-bold text-primary mb-1">🗓️ Dershane Haftalık Ders Programı</h5>
                <p class="text-muted small mb-0">Sınıfın: <strong><?= htmlspecialchars($grade_level) ?></strong> — Haftalık düzenli sınıf derslerin</p>
            </div>
            <span class="badge bg-primary py-2 px-3">Hafta İçi: Ders | Cumartesi: Deneme</span>
        </div>

        <div class="row g-3">
            <?php foreach ($days as $day): ?>
                <div class="col-md-4">
                    <div class="card p-3 h-100 <?= ($day === 'Cumartesi') ? 'exam-day-card' : 'day-card' ?>">
                        <h6 class="fw-bold mb-3 <?= ($day === 'Cumartesi') ? 'text-danger' : 'text-primary' ?>">
                            <?= htmlspecialchars($day) ?>
                        </h6>

                        <?php if ($day === 'Cumartesi'): ?>
                            <div class="p-2 rounded bg-white border border-danger-subtle">
                                <span class="badge bg-danger mb-1">10:00 - 12:45</span>
                                <div class="fw-bold">Haftalık Genel Deneme Sınavı</div>
                                <small class="text-muted">Tüm Sınıflar | Ana Sınav Salonu</small>
                            </div>
                        <?php elseif (empty($schedule_by_day[$day])): ?>
                            <p class="text-muted small mb-0">Bu gün sınıf dersi yok (Bireysel çalışma / Etüt günü).</p>
                        <?php else: ?>
                            <?php foreach ($schedule_by_day[$day] as $item): ?>
                                <div class="p-2 mb-2 rounded bg-light border">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <span class="badge bg-primary">
                                            <?= substr($item['start_time'], 0, 5) . " - " . substr($item['end_time'], 0, 5) ?>
                                        </span>
                                        <small class="text-muted fw-semibold"><?= htmlspecialchars($item['classroom']) ?></small>
                                    </div>
                                    <div class="fw-bold"><?= htmlspecialchars($item['course_name']) ?></div>
                                    <small class="text-muted">Öğretmen: <?= htmlspecialchars($item['teacher_name']) ?></small>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- HAFTALIK DENEME SINAVI TAKVİMİ -->
    <div class="card p-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
            <div>
                <h5 class="fw-bold text-danger mb-1">📝 Haftalık Deneme Sınavı Takvimi</h5>
                <p class="text-muted small mb-0">Kurumumuzda deneme sınavları <strong>haftada 1 kez (her Cumartesi)</strong> uygulanır.</p>
            </div>
            <a href="student_exams.php" class="btn btn-outline-primary btn-sm">Deneme Sonucu Gir / Analiz Gör →</a>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Deneme Adı</th>
                        <th>Tür</th>
                        <th>Tarih (Haftalık)</th>
                        <th>Saat</th>
                        <th>Süre</th>
                        <th>Salon</th>
                        <th>Durum</th>
                    </tr>
                </thead>
                <tbody>
                    <?php while ($ex = $cal_res->fetch_assoc()): ?>
                        <?php
                            $is_past = ($ex['exam_date'] < $today);
                            $badge = $is_past ? "bg-secondary" : "bg-success";
                            $status_txt = $is_past ? "Uygulandı" : "Yaklaşan Deneme";
                        ?>
                        <tr>
                            <td class="fw-bold"><?= htmlspecialchars($ex['exam_name']) ?></td>
                            <td><span class="badge bg-info text-dark"><?= htmlspecialchars($ex['exam_type']) ?></span></td>
                            <td><?= date("d.m.Y", strtotime($ex['exam_date'])) ?> (Cumartesi)</td>
                            <td><?= substr($ex['start_time'], 0, 5) ?></td>
                            <td><?= intval($ex['duration_min']) ?> dk</td>
                            <td><?= htmlspecialchars($ex['classroom']) ?></td>
                            <td><span class="badge <?= $badge ?>"><?= $status_txt ?></span></td>
                        </tr>
                    <?php endwhile; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>