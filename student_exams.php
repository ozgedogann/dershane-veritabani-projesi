<?php
require_once "db.php";

// Sadece giriş yapmış öğrenciler görebilir
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'student') {
    header("Location: index.php");
    exit();
}

$student_id = $_SESSION['user_id'];
$msg = "";
$msg_type = "success";

// Opsiyonel: İleride gerçek Gemini API bağlamak istersen buraya API anahtarını yazabilirsin.
// Boş bırakıldığında dahili Akıllı Analiz ve Planlama Motoru otomatik çalışır.
$GEMINI_API_KEY = "";

// 1) DENEME SONUCU EKLEME (INSERT) -> Net ve Ortalama Trigger ile hesaplanır
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['add_exam'])) {
    $exam_name = trim($_POST['exam_name'] ?? '');
    $exam_date = $_POST['exam_date'] ?? '';
    $course_id = intval($_POST['course_id'] ?? 0);
    $correct = intval($_POST['correct_cnt'] ?? -1);
    $wrong = intval($_POST['wrong_cnt'] ?? -1);
    $blank = intval($_POST['blank_cnt'] ?? -1);

    if (empty($exam_name) || empty($exam_date) || $course_id <= 0) {
        $msg = "Lütfen deneme adı, tarih ve ders seçiniz.";
        $msg_type = "danger";
    } elseif ($correct < 0 || $wrong < 0 || $blank < 0 || ($correct + $wrong + $blank) > 60) {
        $msg = "Domain Kısıtı Hatası: Doğru, yanlış ve boş sayıları 0'dan küçük olamaz ve toplamı 60'ı geçemez.";
        $msg_type = "danger";
    } else {
        // Haftada 1 deneme kontrolü (Aynı güne farklı ders eklenebilir ama 1-6 gün arayla yeni deneme eklenemez)
        $week_chk = $conn->prepare("
            SELECT exam_name, exam_date FROM exam_results
            WHERE student_id = ? AND ABS(DATEDIFF(exam_date, ?)) BETWEEN 1 AND 6
            LIMIT 1
        ");
        $week_chk->bind_param("is", $student_id, $exam_date);
        $week_chk->execute();
        $week_res = $week_chk->get_result();

        if ($week_res->num_rows > 0) {
            $conflict = $week_res->fetch_assoc();
            $msg = "Haftalık Deneme Kuralı: " . date("d.m.Y", strtotime($conflict['exam_date'])) . " tarihinde zaten '" . $conflict['exam_name'] . "' kaydın var. Deneme sınavları haftada 1 kez (en az 7 gün arayla) girilebilir!";
            $msg_type = "danger";
        } else {
            $stmt = $conn->prepare("INSERT INTO exam_results (student_id, exam_name, exam_date, course_id, correct_cnt, wrong_cnt, blank_cnt) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->bind_param("issiiii", $student_id, $exam_name, $exam_date, $course_id, $correct, $wrong, $blank);
            if ($stmt->execute()) {
                $msg = "Deneme sonucu eklendi! Net puanın ve genel ortalaman Trigger ile otomatik güncellendi.";
                $msg_type = "success";
            } else {
                $msg = "Ekleme hatası: " . $conn->error;
                $msg_type = "danger";
            }
            $stmt->close();
        }
        $week_chk->close();
       
    }
}

// 2) DENEME SONUCU GÜNCELLEME (UPDATE)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['update_exam'])) {
    $result_id = intval($_POST['result_id'] ?? 0);
    $correct = intval($_POST['correct_cnt'] ?? -1);
    $wrong = intval($_POST['wrong_cnt'] ?? -1);
    $blank = intval($_POST['blank_cnt'] ?? -1);

    if ($correct < 0 || $wrong < 0 || $blank < 0 || ($correct + $wrong + $blank) > 60) {
        $msg = "Geçersiz soru sayısı! Değerler negatif olamaz ve toplam 60'ı geçemez.";
        $msg_type = "danger";
    } else {
        $stmt = $conn->prepare("UPDATE exam_results SET correct_cnt = ?, wrong_cnt = ?, blank_cnt = ? WHERE result_id = ? AND student_id = ?");
        $stmt->bind_param("iiiii", $correct, $wrong, $blank, $result_id, $student_id);
        if ($stmt->execute()) {
            $msg = "Deneme sonucu güncellendi ve netler yeniden hesaplandı!";
            $msg_type = "info";
        } else {
            $msg = "Güncelleme hatası: " . $conn->error;
            $msg_type = "danger";
        }
        $stmt->close();
    }
}

// 3) DENEME SONUCU SİLME (DELETE)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['delete_exam'])) {
    $result_id = intval($_POST['result_id'] ?? 0);
    $stmt = $conn->prepare("DELETE FROM exam_results WHERE result_id = ? AND student_id = ?");
    $stmt->bind_param("ii", $result_id, $student_id);
    if ($stmt->execute() && $stmt->affected_rows > 0) {
        $msg = "Deneme kaydı silindi ve genel ortalaman otomatik güncellendi.";
        $msg_type = "warning";
    }
    $stmt->close();
}

// Ders listesini çek
$courses_res = $conn->query("SELECT course_id, course_name FROM courses ORDER BY course_name ASC");
$courses = [];
while ($c = $courses_res->fetch_assoc()) {
    $courses[] = $c;
}

// Öğrenci temel bilgisi
$stu_stmt = $conn->prepare("SELECT name, sname, grade_level, avg_net FROM students WHERE student_id = ?");
$stu_stmt->bind_param("i", $student_id);
$stu_stmt->execute();
$student = $stu_stmt->get_result()->fetch_assoc();
$stu_stmt->close();

// VIEW 1'den (v_student_course_stats) ders bazlı özet istatistikleri çek
$stats_stmt = $conn->prepare("SELECT * FROM v_student_course_stats WHERE student_id = ? ORDER BY avg_course_net ASC");
$stats_stmt->bind_param("i", $student_id);
$stats_stmt->execute();
$stats_res = $stats_stmt->get_result();
$course_stats = [];
while ($row = $stats_res->fetch_assoc()) {
    $course_stats[$row['course_id']] = $row;
}
$stats_stmt->close();

// Tüm deneme kayıtlarını tarih sırasıyla çek (Trend analizi ve grafik için)
$exams_stmt = $conn->prepare("
    SELECT e.*, c.course_name
    FROM exam_results e
    JOIN courses c ON e.course_id = c.course_id
    WHERE e.student_id = ?
    ORDER BY e.exam_date ASC, e.result_id ASC
");
$exams_stmt->bind_param("i", $student_id);
$exams_stmt->execute();
$exams_res = $exams_stmt->get_result();

$all_exams = [];
$by_course = [];
$chart_labels = [];
$chart_course_map = [];

while ($row = $exams_res->fetch_assoc()) {
    $all_exams[] = $row;
    $cid = $row['course_id'];
    $by_course[$cid][] = $row;

    $exam_key = $row['exam_name'] . " (" . date("d.m", strtotime($row['exam_date'])) . ")";
    if (!in_array($exam_key, $chart_labels)) {
        $chart_labels[] = $exam_key;
    }
    $chart_course_map[$row['course_name']][$exam_key] = floatval($row['net_score']);
}
$exams_stmt->close();

// Ders bazlı artış / düşüş trendini hesapla
$trend_analysis = [];
foreach ($course_stats as $cid => $st) {
    $history = $by_course[$cid] ?? [];
    $cnt = count($history);
    $last_net = $cnt > 0 ? floatval($history[$cnt - 1]['net_score']) : 0;
    $prev_net = $cnt > 1 ? floatval($history[$cnt - 2]['net_score']) : null;
    $diff = ($prev_net !== null) ? round($last_net - $prev_net, 2) : null;

    // Risk / Öncelik puanı (yüksek puan = daha acil çalışılması gereken ders)
    $priority = 0;
    if ($diff !== null && $diff < 0) $priority += 40 + abs($diff) * 5;
    if ($last_net < 10) $priority += 35;
    elseif ($last_net < 20) $priority += 15;

    $status_label = "İlk Veri";
    $status_badge = "bg-info text-dark";
    if ($diff !== null) {
        if ($diff > 0) {
            $status_label = "Artışta (+" . $diff . ")";
            $status_badge = "bg-success";
        } elseif ($diff < 0) {
            $status_label = "Düşüşte (" . $diff . ")";
            $status_badge = "bg-danger";
        } else {
            $status_label = "Sabit (0.00)";
            $status_badge = "bg-secondary";
        }
    }

    $trend_analysis[] = [
        'course_id' => $cid,
        'course_name' => $st['course_name'],
        'exam_count' => $st['exam_count'],
        'avg_net' => floatval($st['avg_course_net']),
        'max_net' => floatval($st['max_net']),
        'min_net' => floatval($st['min_net']),
        'last_net' => $last_net,
        'diff' => $diff,
        'status_label' => $status_label,
        'status_badge' => $status_badge,
        'priority' => $priority
    ];
}

// Önceliğe göre (en acil/eksik ders en üstte) sırala
usort($trend_analysis, function ($a, $b) {
    return $b['priority'] <=> $a['priority'];
});

// 4) YAPAY ZEKA DERS PROGRAMI OLUŞTURMA (INSERT INTO ai_study_plans)
if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_POST['generate_ai_plan'])) {
    if (empty($trend_analysis)) {
        $msg = "Yapay zeka programı oluşturmak için önce en az 1 deneme sonucu eklemelisin.";
        $msg_type = "warning";
    } else {
        $daily_hours = max(2, min(10, intval($_POST['daily_hours'] ?? 4)));

        // Eksik ve düşüşteki dersleri belirle
        $weak_list = [];
        $priority_courses = [];
        foreach ($trend_analysis as $ta) {
            if (($ta['diff'] !== null && $ta['diff'] < 0) || $ta['avg_net'] < 15) {
                $weak_list[] = $ta['course_name'] . " (" . $ta['status_label'] . ", Ort: " . $ta['avg_net'] . ")";
            }
            $priority_courses[] = $ta;
        }
        if (empty($weak_list)) {
            $weak_list[] = $priority_courses[0]['course_name'] . " (Gelişim Öncelikli)";
        }
        $weak_subjects_str = implode(", ", array_slice($weak_list, 0, 3));

        // Eksik derslerin müfredat konularını veritabanından çek
        $top_course_id = $priority_courses[0]['course_id'];
        $second_course_id = isset($priority_courses[1]) ? $priority_courses[1]['course_id'] : $top_course_id;
        $third_course_id = isset($priority_courses[2]) ? $priority_courses[2]['course_id'] : $top_course_id;

        $topic_map = [];
        $t_res = $conn->query("SELECT course_id, topic_name, status FROM curriculum_topics ORDER BY week_no ASC");
        while ($tr = $t_res->fetch_assoc()) {
            $topic_map[$tr['course_id']][] = $tr['topic_name'];
        }

        $c1_name = $priority_courses[0]['course_name'];
        $c2_name = isset($priority_courses[1]) ? $priority_courses[1]['course_name'] : $c1_name;
        $c3_name = isset($priority_courses[2]) ? $priority_courses[2]['course_name'] : $c2_name;

        $c1_topics = !empty($topic_map[$top_course_id]) ? implode(" / ", array_slice($topic_map[$top_course_id], 0, 2)) : "Temel Konu Tekrarı";
        $c2_topics = !empty($topic_map[$second_course_id]) ? implode(" / ", array_slice($topic_map[$second_course_id], 0, 2)) : "Soru Çözüm Tekrarı";
        $c3_topics = !empty($topic_map[$third_course_id]) ? implode(" / ", array_slice($topic_map[$third_course_id], 0, 2)) : "Hız ve Pratik";

        // Akıllı Analiz Özeti + Haftalık Plan Oluştur
        $plan_text = "=== AKILLI PERFORMANS ANALİZİ ===\n";
        $plan_text .= "Öğrenci: " . $student['name'] . " " . $student['sname'] . " (" . $student['grade_level'] . ")\n";
        $plan_text .= "Genel Ortalama: " . number_format($student['avg_net'], 2) . " Net | Günlük Hedef: " . $daily_hours . " Saat\n";
        $plan_text .= "Öncelikli Odak Dersleri: " . $weak_subjects_str . "\n\n";

        $plan_text .= "=== KİŞİSELLEŞTİRİLMİŞ HAFTALIK DERS PROGRAMI ===\n";
        $plan_text .= "• PAZARTESİ (" . $daily_hours . " sa): " . $c1_name . " Konu Anlatım Videosu (" . $c1_topics . ") + 40 Temel Soru + " . $c2_name . " Tekrarı\n";
        $plan_text .= "• SALI (" . $daily_hours . " sa): " . $c1_name . " Yanlış Soru Analizi + " . $c2_name . " (" . $c2_topics . ") Video & Test Çözümü\n";
        $plan_text .= "• ÇARŞAMBA (" . $daily_hours . " sa): " . $c1_name . " Hocadan Birebir Etüt Planla + " . $c3_name . " (" . $c3_topics . ") Süreli Soru Çözümü\n";
        $plan_text .= "• PERŞEMBE (" . $daily_hours . " sa): " . $c1_name . " Branş Denemesi (2 Adet) + " . $c2_name . " Orta-Zor Seviye Soru Bankası\n";
        $plan_text .= "• CUMA (" . $daily_hours . " sa): " . $c2_name . " Eksik Kapatma + " . $c3_name . " Hız Testi + Haftalık Yanlış Defteri Tekrarı\n";
        $plan_text .= "• CUMARTESİ (" . $daily_hours . " sa): Genel Deneme Sınavı (Süreli) + " . $c1_name . " Detaylı Çözüm Kontrolü\n";
        $plan_text .= "• PAZAR (2 sa): Haftalık Net Artış Kontrolü + " . $c1_name . " Kısa Özet Tekrar + Dinlenme\n\n";

        $plan_text .= "=== YAPAY ZEKA KOÇ TAVSİYESİ ===\n";
        if ($priority_courses[0]['diff'] !== null && $priority_courses[0]['diff'] < 0) {
            $plan_text .= "Son denemede " . $c1_name . " dersinde " . abs($priority_courses[0]['diff']) . " netlik bir düşüş tespit edildi. Haftanın %50'si bu dersteki temel eksikleri kapatmaya ayrıldı. Mutlaka '" . $c1_name . "' branşından 1 adet birebir etüt talep et!";
        } else {
            $plan_text .= "Genel ivmen olumlu! En hızlı net artışı yakalayabileceğin ders olan " . $c1_name . " için video + branş denemesi dengesi kuruldu.";
        }

        // Eğer Gemini API anahtarı tanımlandıysa gerçek API'den metin almayı dene
        if (!empty($GEMINI_API_KEY) && function_exists('curl_init')) {
            $prompt = "Bir YKS/LGS dershane rehber öğretmenisin. Öğrenci sınıfı: {$student['grade_level']}, günlük çalışma süresi: {$daily_hours} saat. Öncelikli eksik dersler: {$weak_subjects_str}. Türkçe, net, maddeler halinde 7 günlük (Pazartesi-Pazar) kısa bir ders programı hazırla.";
            $ch = curl_init("https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key=" . urlencode($GEMINI_API_KEY));
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode([
                "contents" => [["parts" => [["text" => $prompt]]]]
            ]));
            curl_setopt($ch, CURLOPT_TIMEOUT, 15);
            $resp = curl_exec($ch);
            curl_close($ch);
            if ($resp) {
                $json = json_decode($resp, true);
                if (!empty($json['candidates'][0]['content']['parts'][0]['text'])) {
                    $plan_text = $json['candidates'][0]['content']['parts'][0]['text'];
                }
            }
        }

        $ins_plan = $conn->prepare("INSERT INTO ai_study_plans (student_id, weak_subjects, schedule_content) VALUES (?, ?, ?)");
        $ins_plan->bind_param("iss", $student_id, $weak_subjects_str, $plan_text);
        if ($ins_plan->execute()) {
            $msg = "Yapay Zeka ders programın analiz sonuçlarına göre hazırlandı ve kaydedildi!";
            $msg_type = "success";
        }
        $ins_plan->close();
    }
}

// Kayıtlı AI ders programlarını çek
$plans_stmt = $conn->prepare("SELECT * FROM ai_study_plans WHERE student_id = ? ORDER BY created_at DESC LIMIT 3");
$plans_stmt->bind_param("i", $student_id);
$plans_stmt->execute();
$plans_res = $plans_stmt->get_result();

// Chart.js veri setlerini hazırla
$colors = ['#0d6efd', '#dc3545', '#198754', '#fd7e14', '#6f42c1'];
$datasets = [];
$color_idx = 0;
foreach ($chart_course_map as $course_name => $points) {
    $data = [];
    foreach ($chart_labels as $lbl) {
        $data[] = isset($points[$lbl]) ? $points[$lbl] : null;
    }
    $c = $colors[$color_idx % count($colors)];
    $datasets[] = [
        'label' => $course_name,
        'data' => $data,
        'borderColor' => $c,
        'backgroundColor' => $c,
        'tension' => 0.3,
        'spanGaps' => true
    ];
    $color_idx++;
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Deneme Analizi & AI Ders Programı</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        body { background-color: #f4f6f9; }
        .navbar { background: linear-gradient(90deg, #1e3c72, #2a5298); }
        .card { border: none; border-radius: 12px; box-shadow: 0 3px 12px rgba(0,0,0,0.06); }
        .ai-box { background: linear-gradient(135deg, #2b1055, #4b2b82); color: white; border-radius: 12px; }
        .plan-pre { white-space: pre-wrap; font-family: inherit; background: #f8f9fa; padding: 16px; border-radius: 10px; border-left: 4px solid #6f42c1; }
    </style>
</head>
<body>

<nav class="navbar navbar-expand-lg navbar-dark mb-4">
    <div class="container">
        <a class="navbar-brand fw-bold" href="student_dashboard.php">Akıllı Dershane | Öğrenci</a>
        <div class="d-flex gap-2 align-items-center">
            <a href="student_dashboard.php" class="btn btn-outline-light btn-sm">Videolar & Etüt</a>
            <a href="student_schedule.php" class="btn btn-outline-light btn-sm">Ders Programı & Takvim</a>
            <a href="student_exams.php" class="btn btn-light btn-sm fw-semibold">Deneme Analizi & AI Program</a>
            <a href="queries.php" class="btn btn-outline-warning btn-sm">SQL Sorguları</a>
            <a href="logout.php" class="btn btn-danger btn-sm">Çıkış Yap</a>
        </div>
    </div>
</nav>

<div class="container pb-5">

    <?php if (!empty($msg)): ?>
        <div class="alert alert-<?= $msg_type ?> alert-dismissible fade show">
            <?= htmlspecialchars($msg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- ÜST BÖLÜM: DERS BAZLI NET ARTİŞ/DÜŞÜŞ ANALİZİ VE GRAFİK -->
    <div class="row g-4 mb-4">
        <div class="col-lg-6">
            <div class="card p-4 h-100">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h5 class="fw-bold text-primary mb-0">📊 Ders Bazlı Net & Trend Analizi</h5>
                    <span class="badge bg-primary fs-6">Genel Ort: <?= number_format($student['avg_net'], 2) ?> Net</span>
                </div>
                <?php if (empty($trend_analysis)): ?>
                    <p class="text-muted">Analiz görmek için aşağıdan ilk deneme sonucunu ekle.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle small">
                            <thead class="table-light">
                                <tr>
                                    <th>Ders</th>
                                    <th>Ortalama</th>
                                    <th>Son Net</th>
                                    <th>En Düşük / Yüksek</th>
                                    <th>Trend Durumu</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($trend_analysis as $ta): ?>
                                    <tr>
                                        <td class="fw-bold"><?= htmlspecialchars($ta['course_name']) ?></td>
                                        <td><?= number_format($ta['avg_net'], 2) ?></td>
                                        <td class="fw-bold"><?= number_format($ta['last_net'], 2) ?></td>
                                        <td><?= $ta['min_net'] ?> / <?= $ta['max_net'] ?></td>
                                        <td><span class="badge <?= $ta['status_badge'] ?>"><?= htmlspecialchars($ta['status_label']) ?></span></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    <small class="text-muted">* Tablo en acil çalışılması gereken (düşüşteki / düşük netli) dersten başlayarak sıralanır.</small>
                <?php endif; ?>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card p-4 h-100">
                <h5 class="fw-bold text-primary mb-3">📈 Deneme Net Değişim Grafiği</h5>
                <?php if (empty($chart_labels)): ?>
                    <p class="text-muted">Grafik verisi henüz yok.</p>
                <?php else: ?>
                    <canvas id="netChart" height="160"></canvas>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- ORTA BÖLÜM: YAPAY ZEKA DERS PROGRAMI -->
    <div class="card p-4 mb-4">
        <div class="ai-box p-4 mb-3 d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div>
                <h5 class="fw-bold mb-1">🤖 Yapay Zeka Kişisel Ders Programı Oluşturucu</h5>
                <p class="mb-0 small opacity-75">Deneme netlerindeki düşüşleri, eksik derslerini ve müfredat konularını analiz ederek sana özel haftalık plan üretir.</p>
            </div>
            <form method="POST" class="d-flex gap-2 align-items-center">
                <select name="daily_hours" class="form-select form-select-sm" style="width: 150px;">
                    <option value="3">Günde 3 Saat</option>
                    <option value="4" selected>Günde 4 Saat</option>
                    <option value="5">Günde 5 Saat</option>
                    <option value="6">Günde 6 Saat</option>
                </select>
                <button type="submit" name="generate_ai_plan" class="btn btn-warning fw-bold btn-sm text-dark px-3">
                    ✨ Programı Oluştur
                </button>
            </form>
        </div>

        <?php if ($plans_res->num_rows === 0): ?>
            <p class="text-muted mb-0">Henüz yapay zeka ders programı oluşturmadın. Yukarıdaki sarı butona tıklayarak ilk programını üretebilirsin!</p>
        <?php else: ?>
            <?php while ($pl = $plans_res->fetch_assoc()): ?>
                <div class="mb-3">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="badge bg-dark">Odak Dersler: <?= htmlspecialchars($pl['weak_subjects']) ?></span>
                        <small class="text-muted">Oluşturulma: <?= date("d.m.Y H:i", strtotime($pl['created_at'])) ?></small>
                    </div>
                    <div class="plan-pre small"><?= htmlspecialchars($pl['schedule_content']) ?></div>
                </div>
            <?php endwhile; ?>
        <?php endif; ?>
    </div>

    <!-- ALT BÖLÜM: DENEME EKLEME VE TÜM DENEME KAYITLARI (CRUD) -->
    <div class="row g-4">
        <div class="col-lg-4">
            <div class="card p-4">
                <h5 class="fw-bold text-success mb-3">➕ Yeni Deneme Sonucu Ekle</h5>
                <form method="POST">
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Deneme Adı</label>
                        <input type="text" name="exam_name" class="form-control" placeholder="Örn: TYT Deneme 4" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Tarih</label>
                        <input type="date" name="exam_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Ders</label>
                        <select name="course_id" class="form-select" required>
                            <?php foreach ($courses as $c): ?>
                                <option value="<?= $c['course_id'] ?>"><?= htmlspecialchars($c['course_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-4">
                            <label class="form-label small fw-semibold">Doğru</label>
                            <input type="number" name="correct_cnt" class="form-control" min="0" max="60" value="0" required>
                        </div>
                        <div class="col-4">
                            <label class="form-label small fw-semibold">Yanlış</label>
                            <input type="number" name="wrong_cnt" class="form-control" min="0" max="60" value="0" required>
                        </div>
                        <div class="col-4">
                            <label class="form-label small fw-semibold">Boş</label>
                            <input type="number" name="blank_cnt" class="form-control" min="0" max="60" value="0" required>
                        </div>
                    </div>
                    <button type="submit" name="add_exam" class="btn btn-success w-100 fw-semibold">Sonucu Kaydet</button>
                    <div class="form-text text-center mt-2">Net puanın (D - Y/4) veritabanı tarafından otomatik hesaplanır.</div>
                </form>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card p-4">
                <h5 class="fw-bold text-dark mb-3">📝 Kayıtlı Deneme Sonuçlarım (Düzenle / Sil)</h5>
                <?php if (empty($all_exams)): ?>
                    <p class="text-muted">Kayıtlı deneme sonucun bulunmuyor.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-striped align-middle small">
                            <thead class="table-light">
                                <tr>
                                    <th>Deneme & Tarih</th>
                                    <th>Ders</th>
                                    <th>D / Y / B</th>
                                    <th>Net</th>
                                    <th>İşlem</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach (array_reverse($all_exams) as $ex): ?>
                                    <tr>
                                        <td>
                                            <strong><?= htmlspecialchars($ex['exam_name']) ?></strong><br>
                                            <span class="text-muted"><?= date("d.m.Y", strtotime($ex['exam_date'])) ?></span>
                                        </td>
                                        <td><?= htmlspecialchars($ex['course_name']) ?></td>
                                        <td><?= $ex['correct_cnt'] ?>D / <?= $ex['wrong_cnt'] ?>Y / <?= $ex['blank_cnt'] ?>B</td>
                                        <td><span class="badge bg-primary"><?= number_format($ex['net_score'], 2) ?></span></td>
                                        <td class="d-flex gap-1">
                                            <button type="button" class="btn btn-outline-primary btn-sm"
                                                onclick="openEditModal(<?= $ex['result_id'] ?>, '<?= htmlspecialchars($ex['exam_name'] . ' - ' . $ex['course_name'], ENT_QUOTES) ?>', <?= $ex['correct_cnt'] ?>, <?= $ex['wrong_cnt'] ?>, <?= $ex['blank_cnt'] ?>)">
                                                Düzenle
                                            </button>
                                            <form method="POST" onsubmit="return confirm('Bu deneme sonucunu silmek istiyor musun?');">
                                                <input type="hidden" name="result_id" value="<?= $ex['result_id'] ?>">
                                                <button type="submit" name="delete_exam" class="btn btn-outline-danger btn-sm">Sil</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

</div>

<!-- DÜZENLEME PENCERESİ (MODAL) -->
<div class="modal fade" id="editModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="editModalTitle">Deneme Güncelle</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" name="result_id" id="edit_result_id">
                <div class="row g-2">
                    <div class="col-4">
                        <label class="form-label">Doğru</label>
                        <input type="number" name="correct_cnt" id="edit_correct" class="form-control" min="0" max="60" required>
                    </div>
                    <div class="col-4">
                        <label class="form-label">Yanlış</label>
                        <input type="number" name="wrong_cnt" id="edit_wrong" class="form-control" min="0" max="60" required>
                    </div>
                    <div class="col-4">
                        <label class="form-label">Boş</label>
                        <input type="number" name="blank_cnt" id="edit_blank" class="form-control" min="0" max="60" required>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Vazgeç</button>
                <button type="submit" name="update_exam" class="btn btn-primary">Güncelle</button>
            </div>
        </form>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function openEditModal(id, title, c, w, b) {
    document.getElementById('edit_result_id').value = id;
    document.getElementById('editModalTitle').innerText = title + ' - Güncelle';
    document.getElementById('edit_correct').value = c;
    document.getElementById('edit_wrong').value = w;
    document.getElementById('edit_blank').value = b;
    new bootstrap.Modal(document.getElementById('editModal')).show();
}

<?php if (!empty($chart_labels)): ?>
const ctx = document.getElementById('netChart').getContext('2d');
new Chart(ctx, {
    type: 'line',
    data: {
        labels: <?= json_encode($chart_labels, JSON_UNESCAPED_UNICODE) ?>,
        datasets: <?= json_encode($datasets, JSON_UNESCAPED_UNICODE) ?>
    },
    options: {
        responsive: true,
        plugins: { legend: { position: 'bottom' } },
        scales: { y: { beginAtZero: true } }
    }
});
<?php endif; ?>
</script>
</body>
</html>