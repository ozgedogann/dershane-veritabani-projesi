<?php
require_once "db.php";

// Sadece giriş yapmış öğrenciler bu sayfayı görebilir
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header("Location: index.php");
    exit();
}

$student_id = $_SESSION['user_id'];
$msg = "";
$msg_type = "success";

// YouTube linkini sayfa içinde oynatılabilir (embed) linke çeviren yardımcı fonksiyon
function youtubeEmbedUrl($url) {
    if (preg_match('/(?:youtube\.com\/watch\?v=|youtu\.be\/|youtube\.com\/embed\/)([a-zA-Z0-9_-]{11})/', $url, $matches)) {
        return "https://www.youtube.com/embed/" . $matches[1];
    }
    return $url;
}

// 1) ETÜT TALEBİ GÖNDERME (INSERT)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['request_etut'])) {
    $slot_id = intval($_POST['slot_id'] ?? 0);
    $topic_id = intval($_POST['topic_id'] ?? 0);
    $note = trim($_POST['note'] ?? '');

    if ($slot_id <= 0 || $topic_id <= 0) {
        $msg = "Lütfen bir etüt saati ve konu seçin.";
        $msg_type = "danger";
    } else {
        // Seçilen slot hala boş mu ve hangi hocaya ait kontrol et
        $slot_stmt = $conn->prepare("SELECT teacher_id FROM teacher_schedule WHERE slot_id = ? AND is_available = 'YES'");
        $slot_stmt->bind_param("i", $slot_id);
        $slot_stmt->execute();
        $slot_res = $slot_stmt->get_result();

        if ($slot_res->num_rows === 0) {
            $msg = "Seçtiğiniz saat artık dolu veya geçersiz.";
            $msg_type = "danger";
        } else {
            $teacher_id = $slot_res->fetch_assoc()['teacher_id'];

            // Öğrenci aynı saate zaten bekleyen bir talep göndermiş mi kontrol et
            $dup_stmt = $conn->prepare("SELECT etut_id FROM etut_requests WHERE student_id = ? AND slot_id = ? AND status = 'Bekliyor'");
            $dup_stmt->bind_param("ii", $student_id, $slot_id);
            $dup_stmt->execute();

            if ($dup_stmt->get_result()->num_rows > 0) {
                $msg = "Bu saat için zaten bekleyen bir etüt talebiniz var.";
                $msg_type = "warning";
            } else {
                $ins = $conn->prepare("INSERT INTO etut_requests (student_id, teacher_id, slot_id, topic_id, note) VALUES (?, ?, ?, ?, ?)");
                $ins->bind_param("iiiis", $student_id, $teacher_id, $slot_id, $topic_id, $note);
                if ($ins->execute()) {
                    $msg = "Etüt talebiniz hocaya iletildi! Onaylandığında buradan görebilirsiniz.";
                    $msg_type = "success";
                } else {
                    $msg = "Talep oluşturulurken hata oluştu: " . $conn->error;
                    $msg_type = "danger";
                }
                $ins->close();
            }
            $dup_stmt->close();
        }
        $slot_stmt->close();
    }
}

// 2) BEKLEYEN ETÜT TALEBİNİ İPTAL ETME (DELETE)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['cancel_etut'])) {
    $etut_id = intval($_POST['etut_id'] ?? 0);
    $del = $conn->prepare("DELETE FROM etut_requests WHERE etut_id = ? AND student_id = ? AND status = 'Bekliyor'");
    $del->bind_param("ii", $etut_id, $student_id);
    if ($del->execute() && $del->affected_rows > 0) {
        $msg = "Etüt talebiniz iptal edildi.";
        $msg_type = "info";
    } else {
        $msg = "Yalnızca 'Bekliyor' durumundaki kendi taleplerinizi iptal edebilirsiniz.";
        $msg_type = "warning";
    }
    $del->close();
}

// Öğrenci bilgilerini ve Trigger ile hesaplanan avg_net değerini çek
$stu_stmt = $conn->prepare("SELECT name, sname, grade_level, avg_net FROM students WHERE student_id = ?");
$stu_stmt->bind_param("i", $student_id);
$stu_stmt->execute();
$student = $stu_stmt->get_result()->fetch_assoc();
$stu_stmt->close();

// Ders listesi (Video filtresi için)
$courses_res = $conn->query("SELECT course_id, course_name FROM courses ORDER BY course_name ASC");
$courses = [];
while ($row = $courses_res->fetch_assoc()) {
    $courses[] = $row;
}

// Videoları çek (Eğer ders filtresi seçildiyse dinamik olarak filtrele)
$selected_course = intval($_GET['course_id'] ?? 0);
if ($selected_course > 0) {
    $vid_stmt = $conn->prepare("
        SELECT v.video_id, v.title, v.video_url, v.duration_min, c.course_name, ct.topic_name,
               CONCAT(t.name, ' ', t.sname) AS teacher_name
        FROM lesson_videos v
        JOIN courses c ON v.course_id = c.course_id
        JOIN curriculum_topics ct ON v.topic_id = ct.topic_id
        JOIN teachers t ON v.teacher_id = t.teacher_id
        WHERE v.course_id = ?
        ORDER BY v.upload_date DESC
    ");
    $vid_stmt->bind_param("i", $selected_course);
    $vid_stmt->execute();
    $videos_res = $vid_stmt->get_result();
} else {
    $videos_res = $conn->query("
        SELECT v.video_id, v.title, v.video_url, v.duration_min, c.course_name, ct.topic_name,
               CONCAT(t.name, ' ', t.sname) AS teacher_name
        FROM lesson_videos v
        JOIN courses c ON v.course_id = c.course_id
        JOIN curriculum_topics ct ON v.topic_id = ct.topic_id
        JOIN teachers t ON v.teacher_id = t.teacher_id
        ORDER BY v.upload_date DESC
    ");
}

// Müsait etüt saatlerini çek (is_available = 'YES')
$slots_res = $conn->query("
    SELECT ts.slot_id, ts.day_of_week, ts.start_time, ts.end_time,
           t.teacher_id, t.course_id, CONCAT(t.name, ' ', t.sname) AS teacher_name, c.course_name
    FROM teacher_schedule ts
    JOIN teachers t ON ts.teacher_id = t.teacher_id
    JOIN courses c ON t.course_id = c.course_id
    WHERE ts.is_available = 'YES'
    ORDER BY c.course_name, ts.slot_id
");

// Müfredat konularını çek (Etüt formunda ders seçimine göre filtreleyeceğiz)
$topics_res = $conn->query("
    SELECT ct.topic_id, ct.course_id, ct.topic_name, c.course_name
    FROM curriculum_topics ct
    JOIN courses c ON ct.course_id = c.course_id
    ORDER BY ct.week_no ASC
");
$topics = [];
while ($t = $topics_res->fetch_assoc()) {
    $topics[] = $t;
}

// Öğrencinin mevcut etüt taleplerini hazır VIEW (v_teacher_etut_panel) üzerinden çek
$my_etuts_stmt = $conn->prepare("
    SELECT * FROM v_teacher_etut_panel
    WHERE student_id = ?
    ORDER BY request_date DESC
");
$my_etuts_stmt->bind_param("i", $student_id);
$my_etuts_stmt->execute();
$my_etuts_res = $my_etuts_stmt->get_result();
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Öğrenci Paneli - Akıllı Dershane</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background-color: #f4f6f9; }
        .navbar { background: linear-gradient(90deg, #1e3c72, #2a5298); }
        .card { border: none; border-radius: 12px; box-shadow: 0 3px 12px rgba(0,0,0,0.06); }
        .stat-box { background: linear-gradient(135deg, #0d6efd, #4e95ff); color: white; border-radius: 12px; }
    </style>
</head>
<body>

<!-- ÜST MENÜ -->
<nav class="navbar navbar-expand-lg navbar-dark mb-4">
    <div class="container">
        <a class="navbar-brand fw-bold" href="student_dashboard.php">Akıllı Dershane | Öğrenci</a>
        <div class="d-flex gap-2 align-items-center">
            <a href="student_dashboard.php" class="btn btn-light btn-sm fw-semibold">Videolar & Etüt</a>
            <a href="student_schedule.php" class="btn btn-outline-light btn-sm">Ders Programı & Takvim</a>
            <a href="student_exams.php" class="btn btn-outline-light btn-sm">Deneme Analizi & AI Program</a>
            <a href="queries.php" class="btn btn-outline-warning btn-sm">SQL Sorguları</a>
            <a href="logout.php" class="btn btn-danger btn-sm">Çıkış Yap</a>
        </div>
    </div>
</nav>

<div class="container pb-5">

    <!-- HOŞ GELDİN VE OTOMATİK NET KARTI -->
    <div class="row mb-4">
        <div class="col-md-8">
            <div class="card p-4 h-100 d-flex justify-content-center">
                <h4 class="fw-bold mb-1">Hoş geldin, <?= htmlspecialchars($student['name'] . " " . $student['sname']) ?>!</h4>
                <p class="text-muted mb-0">Sınıf / Alan: <strong><?= htmlspecialchars($student['grade_level']) ?></strong> — Ders videolarını izleyebilir, hocalardan birebir etüt talep edebilirsin.</p>
            </div>
        </div>
        <div class="col-md-4 mt-3 mt-md-0">
            <div class="stat-box p-4 text-center h-100 d-flex flex-column justify-content-center">
                <span class="small text-uppercase opacity-75">Genel Deneme Ortalaman</span>
                <h2 class="fw-bold display-6 mb-0"><?= number_format($student['avg_net'], 2) ?> Net</h2>
                <span class="small opacity-75">(Veritabanı Trigger ile otomatik hesaplanır)</span>
            </div>
        </div>
    </div>

    <?php if (!empty($msg)): ?>
        <div class="alert alert-<?= $msg_type ?> alert-dismissible fade show">
            <?= htmlspecialchars($msg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- BÖLÜM 1: DERS VİDEOLARI -->
    <div class="card p-4 mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
            <h5 class="fw-bold mb-0 text-primary">📺 Ders Videoları</h5>
            <form method="GET" class="d-flex gap-2">
                <select name="course_id" class="form-select form-select-sm" style="width: 200px;" onchange="this.form.submit()">
                    <option value="0">Tüm Dersler</option>
                    <?php foreach ($courses as $c): ?>
                        <option value="<?= $c['course_id'] ?>" <?= ($selected_course == $c['course_id']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($c['course_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <noscript><button type="submit" class="btn btn-primary btn-sm">Filtrele</button></noscript>
            </form>
        </div>

        <div class="row g-3">
            <?php if ($videos_res->num_rows === 0): ?>
                <div class="col-12"><p class="text-muted mb-0">Bu ders için henüz video yüklenmemiş.</p></div>
            <?php else: ?>
                <?php while ($v = $videos_res->fetch_assoc()): ?>
                    <div class="col-md-6">
                        <div class="border rounded-3 p-3 bg-white h-100">
                            <div class="ratio ratio-16x9 mb-2">
                                <iframe src="<?= htmlspecialchars(youtubeEmbedUrl($v['video_url'])) ?>"
                                        title="<?= htmlspecialchars($v['title']) ?>"
                                        allowfullscreen class="rounded"></iframe>
                            </div>
                            <span class="badge bg-primary mb-1"><?= htmlspecialchars($v['course_name']) ?></span>
                            <span class="badge bg-secondary mb-1"><?= intval($v['duration_min']) ?> dk</span>
                            <h6 class="fw-bold mb-1"><?= htmlspecialchars($v['title']) ?></h6>
                            <small class="text-muted">
                                Konu: <?= htmlspecialchars($v['topic_name']) ?> | Öğretmen: <?= htmlspecialchars($v['teacher_name']) ?>
                            </small>
                        </div>
                    </div>
                <?php endwhile; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- BÖLÜM 2: BİREBİR ETÜT AL VE TALEPLERİM -->
    <div class="row g-4">
        <!-- Sol: Yeni Etüt Talebi Formu -->
        <div class="col-lg-5">
            <div class="card p-4 h-100">
                <h5 class="fw-bold text-success mb-3">📅 Hocadan Birebir Etüt Al</h5>
                <form method="POST" action="">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Müsait Hoca ve Saat Seç</label>
                        <select name="slot_id" id="slotSelect" class="form-select" required onchange="filterTopics()">
                            <option value="">-- Saat Seçiniz --</option>
                            <?php while ($s = $slots_res->fetch_assoc()): ?>
                                <option value="<?= $s['slot_id'] ?>" data-course="<?= $s['course_id'] ?>">
                                    <?= htmlspecialchars($s['course_name'] . " - " . $s['teacher_name'] . " (" . $s['day_of_week'] . " " . substr($s['start_time'],0,5) . "-" . substr($s['end_time'],0,5) . ")") ?>
                                </option>
                            <?php endwhile; ?>
                        </select>
                        <div class="form-text">Sadece müsait (dolu olmayan) saatler listelenir.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Çalışmak İstediğin Konu</label>
                        <select name="topic_id" id="topicSelect" class="form-select" required>
                            <option value="">-- Önce Hoca/Saat Seçiniz --</option>
                            <?php foreach ($topics as $t): ?>
                                <option value="<?= $t['topic_id'] ?>" data-course="<?= $t['course_id'] ?>">
                                    [<?= htmlspecialchars($t['course_name']) ?>] <?= htmlspecialchars($t['topic_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Hocaya Notun (Opsiyonel)</label>
                        <textarea name="note" class="form-control" rows="2" placeholder="Örn: Çıkmış soru çözümü yapmak istiyorum..."></textarea>
                    </div>

                    <button type="submit" name="request_etut" class="btn btn-success w-100 fw-semibold">Etüt Talebi Gönder</button>
                </form>
            </div>
        </div>

        <!-- Sağ: Mevcut Etüt Taleplerim -->
        <div class="col-lg-7">
            <div class="card p-4 h-100">
                <h5 class="fw-bold text-dark mb-3">📋 Etüt Taleplerim</h5>
                <?php if ($my_etuts_res->num_rows === 0): ?>
                    <p class="text-muted">Henüz etüt talebiniz bulunmuyor.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle small">
                            <thead class="table-light">
                                <tr>
                                    <th>Ders & Hoca</th>
                                    <th>Konu</th>
                                    <th>Gün / Saat</th>
                                    <th>Durum</th>
                                    <th>İşlem</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($e = $my_etuts_res->fetch_assoc()): ?>
                                    <?php
                                        $badge = "bg-warning text-dark";
                                        if ($e['status'] === 'Onaylandı') $badge = "bg-success";
                                        elseif ($e['status'] === 'Reddedildi') $badge = "bg-danger";
                                    ?>
                                    <tr>
                                        <td>
                                            <strong><?= htmlspecialchars($e['course_name']) ?></strong><br>
                                            <?= htmlspecialchars($e['teacher_name']) ?>
                                        </td>
                                        <td>
                                            <?= htmlspecialchars($e['topic_name']) ?><br>
                                            <span class="text-muted"><?= htmlspecialchars($e['note']) ?></span>
                                        </td>
                                        <td>
                                            <?= htmlspecialchars($e['day_of_week']) ?><br>
                                            <?= substr($e['start_time'],0,5) . " - " . substr($e['end_time'],0,5) ?>
                                        </td>
                                        <td><span class="badge <?= $badge ?>"><?= htmlspecialchars($e['status']) ?></span></td>
                                        <td>
                                            <?php if ($e['status'] === 'Bekliyor'): ?>
                                                <form method="POST" onsubmit="return confirm('Bu etüt talebini iptal etmek istiyor musun?');">
                                                    <input type="hidden" name="etut_id" value="<?= $e['etut_id'] ?>">
                                                    <button type="submit" name="cancel_etut" class="btn btn-outline-danger btn-sm">İptal</button>
                                                </form>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Seçilen hocanın branşına göre sadece o dersin konularını göster
function filterTopics() {
    const slotSelect = document.getElementById("slotSelect");
    const topicSelect = document.getElementById("topicSelect");
    const selectedOption = slotSelect.options[slotSelect.selectedIndex];
    const courseId = selectedOption ? selectedOption.getAttribute("data-course") : "";

    let firstVisible = null;
    for (let i = 0; i < topicSelect.options.length; i++) {
        const opt = topicSelect.options[i];
        const optCourse = opt.getAttribute("data-course");
        if (!optCourse) {
            opt.hidden = false;
            continue;
        }
        if (courseId && optCourse === courseId) {
            opt.hidden = false;
            if (!firstVisible) firstVisible = opt;
        } else {
            opt.hidden = true;
        }
    }
    topicSelect.value = firstVisible ? firstVisible.value : "";
}
window.addEventListener("DOMContentLoaded", filterTopics);
</script>
</body>
</html>