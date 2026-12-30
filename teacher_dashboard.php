<?php
require_once "db.php";

// Sadece giriş yapmış öğretmenler bu sayfayı görebilir
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'teacher') {
    header("Location: index.php");
    exit();
}

$teacher_id = $_SESSION['user_id'];
$msg = "";
$msg_type = "success";

// Öğretmenin bilgilerini ve branşını çek
$t_stmt = $conn->prepare("
    SELECT t.teacher_id, t.name, t.sname, t.email, t.phone, t.course_id, c.course_name
    FROM teachers t
    JOIN courses c ON t.course_id = c.course_id
    WHERE t.teacher_id = ?
");
$t_stmt->bind_param("i", $teacher_id);
$t_stmt->execute();
$teacher = $t_stmt->get_result()->fetch_assoc();
$t_stmt->close();

$course_id = $teacher['course_id'];

// 1) ETÜT TALEBİNİ ONAYLA / REDDET (UPDATE -> Trigger ilgili saati otomatik kilitler/açar)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['update_etut_status'])) {
    $etut_id = intval($_POST['etut_id'] ?? 0);
    $new_status = $_POST['new_status'] ?? '';

    if (in_array($new_status, ['Onaylandı', 'Reddedildi', 'Bekliyor'])) {
        $upd = $conn->prepare("UPDATE etut_requests SET status = ? WHERE etut_id = ? AND teacher_id = ?");
        $upd->bind_param("sii", $new_status, $etut_id, $teacher_id);
        if ($upd->execute()) {
            if ($new_status === 'Onaylandı') {
                $msg = "Etüt talebi onaylandı! İlgili saat Trigger ile otomatik 'Dolu' olarak işaretlendi.";
                $msg_type = "success";
            } else {
                $msg = "Etüt talebi durumu '$new_status' olarak güncellendi.";
                $msg_type = "info";
            }
        } else {
            $msg = "İşlem sırasında hata oluştu: " . $conn->error;
            $msg_type = "danger";
        }
        $upd->close();
    }
}

// 2) YENİ ETÜT SAATİ EKLE (INSERT INTO teacher_schedule)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['add_slot'])) {
    $day = $_POST['day_of_week'] ?? '';
    $start = $_POST['start_time'] ?? '';
    $end = $_POST['end_time'] ?? '';

    if (empty($day) || empty($start) || empty($end)) {
        $msg = "Lütfen gün, başlangıç ve bitiş saatini doldurun.";
        $msg_type = "danger";
    } elseif ($start >= $end) {
        $msg = "Domain Kısıtı Hatası: Bitiş saati, başlangıç saatinden sonra olmalıdır!";
        $msg_type = "danger";
    } else {
        $ins = $conn->prepare("INSERT INTO teacher_schedule (teacher_id, day_of_week, start_time, end_time, is_available) VALUES (?, ?, ?, ?, 'YES')");
        $ins->bind_param("isss", $teacher_id, $day, $start, $end);
        if ($ins->execute()) {
            $msg = "Yeni müsait etüt saati eklendi! Öğrenciler artık bu saati seçebilir.";
            $msg_type = "success";
        } else {
            $msg = "Saat eklenirken hata: " . $conn->error;
            $msg_type = "danger";
        }
        $ins->close();
    }
}

// 3) ETÜT SAATİ SİL (DELETE FROM teacher_schedule)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['delete_slot'])) {
    $slot_id = intval($_POST['slot_id'] ?? 0);
    $del = $conn->prepare("DELETE FROM teacher_schedule WHERE slot_id = ? AND teacher_id = ?");
    $del->bind_param("ii", $slot_id, $teacher_id);
    if ($del->execute() && $del->affected_rows > 0) {
        $msg = "Etüt saati programınızdan silindi.";
        $msg_type = "warning";
    }
    $del->close();
}

// 4) MÜFREDAT KONUSU EKLE (INSERT INTO curriculum_topics)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['add_topic'])) {
    $topic_name = trim($_POST['topic_name'] ?? '');
    $week_no = intval($_POST['week_no'] ?? 1);
    $status = $_POST['status'] ?? 'Bekliyor';

    if (empty($topic_name) || $week_no < 1 || $week_no > 52) {
        $msg = "Lütfen geçerli bir konu adı ve 1-52 arası hafta numarası girin.";
        $msg_type = "danger";
    } else {
        $ins = $conn->prepare("INSERT INTO curriculum_topics (course_id, teacher_id, topic_name, week_no, status) VALUES (?, ?, ?, ?, ?)");
        $ins->bind_param("iisis", $course_id, $teacher_id, $topic_name, $week_no, $status);
        if ($ins->execute()) {
            $msg = "Yeni müfredat konusu eklendi.";
            $msg_type = "success";
        } else {
            $msg = "Konu ekleme hatası: " . $conn->error;
            $msg_type = "danger";
        }
        $ins->close();
    }
}

// 5) MÜFREDAT KONU DURUMU GÜNCELLE (UPDATE curriculum_topics)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['update_topic_status'])) {
    $topic_id = intval($_POST['topic_id'] ?? 0);
    $status = $_POST['status'] ?? 'Bekliyor';

    if (in_array($status, ['Bekliyor', 'Devam Ediyor', 'Tamamlandı'])) {
        $upd = $conn->prepare("UPDATE curriculum_topics SET status = ? WHERE topic_id = ? AND teacher_id = ?");
        $upd->bind_param("sii", $status, $topic_id, $teacher_id);
        if ($upd->execute()) {
            $msg = "Müfredat ilerleyişi güncellendi!";
            $msg_type = "info";
        }
        $upd->close();
    }
}

// 6) MÜFREDAT KONUSU SİL (DELETE FROM curriculum_topics)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['delete_topic'])) {
    $topic_id = intval($_POST['topic_id'] ?? 0);
    $del = $conn->prepare("DELETE FROM curriculum_topics WHERE topic_id = ? AND teacher_id = ?");
    $del->bind_param("ii", $topic_id, $teacher_id);
    if ($del->execute() && $del->affected_rows > 0) {
        $msg = "Müfredat konusu silindi.";
        $msg_type = "warning";
    }
    $del->close();
}

// 7) YENİ DERS VİDEOSU EKLE (INSERT INTO lesson_videos)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['add_video'])) {
    $title = trim($_POST['title'] ?? '');
    $topic_id = intval($_POST['topic_id'] ?? 0);
    $video_url = trim($_POST['video_url'] ?? '');
    $duration_min = intval($_POST['duration_min'] ?? 0);

    if (empty($title) || $topic_id <= 0 || empty($video_url) || $duration_min <= 0) {
        $msg = "Lütfen video başlığı, konu, geçerli URL ve süre (dakika) girin.";
        $msg_type = "danger";
    } else {
        $ins = $conn->prepare("INSERT INTO lesson_videos (course_id, topic_id, teacher_id, title, video_url, duration_min) VALUES (?, ?, ?, ?, ?, ?)");
        $ins->bind_param("iiissi", $course_id, $topic_id, $teacher_id, $title, $video_url, $duration_min);
        if ($ins->execute()) {
            $msg = "Yeni ders videosu yayınlandı! Öğrenciler hemen izleyebilir.";
            $msg_type = "success";
        } else {
            $msg = "Video ekleme hatası: " . $conn->error;
            $msg_type = "danger";
        }
        $ins->close();
    }
}

// --- VERİLERİ ÇEK ---

// A) Öğretmenin normal haftalık ders programı (class_schedule)
$class_stmt = $conn->prepare("
    SELECT * FROM class_schedule
    WHERE teacher_id = ?
    ORDER BY FIELD(day_of_week, 'Pazartesi','Salı','Çarşamba','Perşembe','Cuma','Cumartesi','Pazar'), start_time ASC
");
$class_stmt->bind_param("i", $teacher_id);
$class_stmt->execute();
$class_res = $class_stmt->get_result();

// B) Öğretmene gelen etüt talepleri (Hazır VIEW 2: v_teacher_etut_panel)
$etut_stmt = $conn->prepare("
    SELECT * FROM v_teacher_etut_panel
    WHERE teacher_id = ?
    ORDER BY FIELD(status, 'Bekliyor', 'Onaylandı', 'Reddedildi'), request_date DESC
");
$etut_stmt->bind_param("i", $teacher_id);
$etut_stmt->execute();
$etut_res = $etut_stmt->get_result();

// C) Öğretmenin etüt müsaitlik saatleri
$slot_stmt = $conn->prepare("
    SELECT * FROM teacher_schedule
    WHERE teacher_id = ?
    ORDER BY FIELD(day_of_week, 'Pazartesi','Salı','Çarşamba','Perşembe','Cuma','Cumartesi','Pazar'), start_time ASC
");
$slot_stmt->bind_param("i", $teacher_id);
$slot_stmt->execute();
$slot_res = $slot_stmt->get_result();

// D) Öğretmenin müfredat konuları + ilerleyiş yüzdesi
$topic_stmt = $conn->prepare("
    SELECT * FROM curriculum_topics
    WHERE teacher_id = ?
    ORDER BY week_no ASC, topic_id ASC
");
$topic_stmt->bind_param("i", $teacher_id);
$topic_stmt->execute();
$topic_res = $topic_stmt->get_result();

$topics = [];
$completed_count = 0;
while ($row = $topic_res->fetch_assoc()) {
    $topics[] = $row;
    if ($row['status'] === 'Tamamlandı') {
        $completed_count++;
    }
}
$total_topics = count($topics);
$progress_pct = ($total_topics > 0) ? round(($completed_count / $total_topics) * 100) : 0;
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Öğretmen Paneli - Akıllı Dershane</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body { background-color: #f4f6f9; }
        .navbar { background: linear-gradient(90deg, #134e5e, #2c7744); }
        .card { border: none; border-radius: 12px; box-shadow: 0 3px 12px rgba(0,0,0,0.06); }
        .teacher-hero { background: linear-gradient(135deg, #134e5e, #2c7744); color: white; border-radius: 12px; }
    </style>
</head>
<body>

<!-- ÜST MENÜ -->
<nav class="navbar navbar-expand-lg navbar-dark mb-4">
    <div class="container">
        <a class="navbar-brand fw-bold" href="teacher_dashboard.php">Akıllı Dershane | Öğretmen</a>
        <div class="d-flex gap-2 align-items-center flex-wrap">
            <a href="teacher_dashboard.php" class="btn btn-light btn-sm fw-semibold">Öğretmen Paneli</a>
            <a href="queries.php" class="btn btn-outline-warning btn-sm">SQL Sorguları</a>
            <a href="logout.php" class="btn btn-danger btn-sm">Çıkış Yap</a>
        </div>
    </div>
</nav>

<div class="container pb-5">

    <!-- ÜST BİLGİ KARTI -->
    <div class="teacher-hero p-4 mb-4 d-flex flex-wrap justify-content-between align-items-center gap-3">
        <div>
            <h4 class="fw-bold mb-1">Hoş geldiniz, <?= htmlspecialchars($teacher['name'] . " " . $teacher['sname']) ?> Hocam</h4>
            <p class="mb-0 opacity-75">
                Branş: <strong><?= htmlspecialchars($teacher['course_name']) ?></strong> |
                E-posta: <?= htmlspecialchars($teacher['email']) ?>
            </p>
        </div>
        <div class="text-end">
            <div class="small opacity-75">Müfredat Tamamlanma</div>
            <h3 class="fw-bold mb-0">%<?= $progress_pct ?></h3>
            <div class="small opacity-75">(<?= $completed_count ?> / <?= $total_topics ?> Konu)</div>
        </div>
    </div>

    <?php if (!empty($msg)): ?>
        <div class="alert alert-<?= $msg_type ?> alert-dismissible fade show">
            <?= htmlspecialchars($msg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- BÖLÜM 1: ETÜT İSTEYEN ÖĞRENCİLER -->
    <div class="card p-4 mb-4">
        <h5 class="fw-bold text-success mb-3">📩 Etüt İsteyen Öğrenciler (Onay Paneli)</h5>
        <?php if ($etut_res->num_rows === 0): ?>
            <p class="text-muted mb-0">Şu an adınıza gelen bir etüt talebi bulunmuyor.</p>
        <?php else: ?>
            <div class="table-responsive">
                <table class="table table-hover align-middle small">
                    <thead class="table-light">
                        <tr>
                            <th>Öğrenci</th>
                            <th>Sınıf</th>
                            <th>Konu & Öğrenci Notu</th>
                            <th>İstenen Gün / Saat</th>
                            <th>Durum</th>
                            <th>Karar</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($e = $etut_res->fetch_assoc()): ?>
                            <?php
                                $badge = "bg-warning text-dark";
                                if ($e['status'] === 'Onaylandı') $badge = "bg-success";
                                elseif ($e['status'] === 'Reddedildi') $badge = "bg-danger";
                            ?>
                            <tr>
                                <td class="fw-bold"><?= htmlspecialchars($e['student_name']) ?></td>
                                <td><?= htmlspecialchars($e['grade_level']) ?></td>
                                <td>
                                    <strong><?= htmlspecialchars($e['topic_name']) ?></strong><br>
                                    <span class="text-muted"><?= htmlspecialchars($e['note']) ?></span>
                                </td>
                                <td>
                                    <?= htmlspecialchars($e['day_of_week']) ?><br>
                                    <?= substr($e['start_time'], 0, 5) . " - " . substr($e['end_time'], 0, 5) ?>
                                </td>
                                <td><span class="badge <?= $badge ?>"><?= htmlspecialchars($e['status']) ?></span></td>
                                <td>
                                    <form method="POST" class="d-flex gap-1">
                                        <input type="hidden" name="etut_id" value="<?= $e['etut_id'] ?>">
                                        <input type="hidden" name="update_etut_status" value="1">
                                        <?php if ($e['status'] !== 'Onaylandı'): ?>
                                            <button type="submit" name="new_status" value="Onaylandı" class="btn btn-success btn-sm">Onayla</button>
                                        <?php endif; ?>
                                        <?php if ($e['status'] !== 'Reddedildi'): ?>
                                            <button type="submit" name="new_status" value="Reddedildi" class="btn btn-outline-danger btn-sm">Reddet</button>
                                        <?php endif; ?>
                                    </form>
                                </td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
            <small class="text-muted">* Bir talebi onayladığınızda ilgili etüt saati veritabanı Trigger'ı ile otomatik 'Dolu' yapılır.</small>
        <?php endif; ?>
    </div>

    <!-- BÖLÜM 2: NORMAL DERS PROGRAMI & ETÜT MÜSAİTLİK SAATLERİ -->
    <div class="row g-4 mb-4">
        <!-- Sol: Normal Haftalık Ders Programı -->
        <div class="col-lg-6">
            <div class="card p-4 h-100">
                <h5 class="fw-bold text-primary mb-3">🗓️ Haftalık Normal Ders Programım</h5>
                <?php if ($class_res->num_rows === 0): ?>
                    <p class="text-muted">Tanımlı sınıf dersi bulunmuyor.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-striped align-middle small">
                            <thead class="table-light">
                                <tr>
                                    <th>Gün</th>
                                    <th>Saat</th>
                                    <th>Sınıf</th>
                                    <th>Derslik</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php while ($cs = $class_res->fetch_assoc()): ?>
                                    <tr>
                                        <td class="fw-bold"><?= htmlspecialchars($cs['day_of_week']) ?></td>
                                        <td><span class="badge bg-primary"><?= substr($cs['start_time'],0,5) . " - " . substr($cs['end_time'],0,5) ?></span></td>
                                        <td><?= htmlspecialchars($cs['grade_level']) ?></td>
                                        <td><?= htmlspecialchars($cs['classroom']) ?></td>
                                    </tr>
                                <?php endwhile; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Sağ: Etüt Saatleri Yönetimi -->
        <div class="col-lg-6">
            <div class="card p-4 h-100">
                <h5 class="fw-bold text-success mb-3">⏰ Birebir Etüt Saatlerim</h5>

                <form method="POST" class="row g-2 mb-3 bg-light p-2 rounded">
                    <div class="col-md-4">
                        <select name="day_of_week" class="form-select form-select-sm" required>
                            <option value="Pazartesi">Pazartesi</option>
                            <option value="Salı">Salı</option>
                            <option value="Çarşamba">Çarşamba</option>
                            <option value="Perşembe">Perşembe</option>
                            <option value="Cuma">Cuma</option>
                            <option value="Cumartesi">Cumartesi</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <input type="time" name="start_time" class="form-control form-control-sm" value="15:00" required>
                    </div>
                    <div class="col-md-3">
                        <input type="time" name="end_time" class="form-control form-control-sm" value="15:45" required>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" name="add_slot" class="btn btn-success btn-sm w-100">Ekle</button>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-hover align-middle small">
                        <thead class="table-light">
                            <tr>
                                <th>Gün</th>
                                <th>Saat Aralığı</th>
                                <th>Durum</th>
                                <th>İşlem</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($sl = $slot_res->fetch_assoc()): ?>
                                <tr>
                                    <td class="fw-bold"><?= htmlspecialchars($sl['day_of_week']) ?></td>
                                    <td><?= substr($sl['start_time'],0,5) . " - " . substr($sl['end_time'],0,5) ?></td>
                                    <td>
                                        <?php if ($sl['is_available'] === 'YES'): ?>
                                            <span class="badge bg-success">Müsait (YES)</span>
                                        <?php else: ?>
                                            <span class="badge bg-danger">Dolu (NO)</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <form method="POST" onsubmit="return confirm('Bu etüt saatini silmek istiyor musunuz?');">
                                            <input type="hidden" name="slot_id" value="<?= $sl['slot_id'] ?>">
                                            <button type="submit" name="delete_slot" class="btn btn-outline-danger btn-sm">Sil</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <!-- BÖLÜM 3: MÜFREDAT İLERLEYİŞİ & DERS VİDEOSU EKLEME -->
    <div class="row g-4">
        <!-- Sol: Müfredat İlerleyişi (CRUD) -->
        <div class="col-lg-8">
            <div class="card p-4 h-100">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h5 class="fw-bold text-dark mb-0">📚 Müfredat İlerleyiş Takibi (<?= htmlspecialchars($teacher['course_name']) ?>)</h5>
                    <span class="badge bg-success">%<?= $progress_pct ?> Tamamlandı</span>
                </div>

                <!-- İlerleme Çubuğu -->
                <div class="progress mb-3" style="height: 12px;">
                    <div class="progress-bar bg-success" role="progressbar" style="width: <?= $progress_pct ?>%;"></div>
                </div>

                <!-- Yeni Konu Ekleme Formu -->
                <form method="POST" class="row g-2 mb-3 bg-light p-2 rounded">
                    <div class="col-md-5">
                        <input type="text" name="topic_name" class="form-control form-control-sm" placeholder="Yeni konu adı (Örn: Olasılık)" required>
                    </div>
                    <div class="col-md-2">
                        <input type="number" name="week_no" class="form-control form-control-sm" min="1" max="52" value="<?= $total_topics + 1 ?>" placeholder="Hafta" required>
                    </div>
                    <div class="col-md-3">
                        <select name="status" class="form-select form-select-sm">
                            <option value="Bekliyor">Bekliyor</option>
                            <option value="Devam Ediyor">Devam Ediyor</option>
                            <option value="Tamamlandı">Tamamlandı</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <button type="submit" name="add_topic" class="btn btn-primary btn-sm w-100">Konu Ekle</button>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-hover align-middle small">
                        <thead class="table-light">
                            <tr>
                                <th>Hafta</th>
                                <th>Konu Adı</th>
                                <th>İlerleme Durumu</th>
                                <th>Sil</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($topics as $tp): ?>
                                <tr>
                                    <td><span class="badge bg-secondary"><?= intval($tp['week_no']) ?>. Hafta</span></td>
                                    <td class="fw-semibold"><?= htmlspecialchars($tp['topic_name']) ?></td>
                                    <td>
                                        <form method="POST" class="d-flex gap-1">
                                            <input type="hidden" name="topic_id" value="<?= $tp['topic_id'] ?>">
                                            <select name="status" class="form-select form-select-sm" style="width: 145px;">
                                                <option value="Bekliyor" <?= ($tp['status'] === 'Bekliyor') ? 'selected' : '' ?>>Bekliyor</option>
                                                <option value="Devam Ediyor" <?= ($tp['status'] === 'Devam Ediyor') ? 'selected' : '' ?>>Devam Ediyor</option>
                                                <option value="Tamamlandı" <?= ($tp['status'] === 'Tamamlandı') ? 'selected' : '' ?>>Tamamlandı</option>
                                            </select>
                                            <button type="submit" name="update_topic_status" class="btn btn-outline-primary btn-sm">Güncelle</button>
                                        </form>
                                    </td>
                                    <td>
                                        <form method="POST" onsubmit="return confirm('Bu konuyu silmek istiyor musunuz?');">
                                            <input type="hidden" name="topic_id" value="<?= $tp['topic_id'] ?>">
                                            <button type="submit" name="delete_topic" class="btn btn-outline-danger btn-sm">Sil</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Sağ: Yeni Ders Videosu Ekleme -->
        <div class="col-lg-4">
            <div class="card p-4 h-100">
                <h5 class="fw-bold text-primary mb-3">🎬 Yeni Ders Videosu Yayınla</h5>
                <form method="POST">
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Video Başlığı</label>
                        <input type="text" name="title" class="form-control" placeholder="Örn: İntegral Giriş Soru Çözümü" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Bağlı Olduğu Müfredat Konusu</label>
                        <select name="topic_id" class="form-select" required>
                            <?php foreach ($topics as $tp): ?>
                                <option value="<?= $tp['topic_id'] ?>"><?= intval($tp['week_no']) ?>. Hafta - <?= htmlspecialchars($tp['topic_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">YouTube Video Linki</label>
                        <input type="url" name="video_url" class="form-control" placeholder="https://www.youtube.com/watch?v=..." required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Süre (Dakika)</label>
                        <input type="number" name="duration_min" class="form-control" min="1" max="300" value="30" required>
                    </div>
                    <button type="submit" name="add_video" class="btn btn-primary w-100 fw-semibold">Videoyu Yayınla</button>
                </form>
            </div>
        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>