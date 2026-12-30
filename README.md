#  Online Dershane — Akıllı Dershane Yönetim ve Deneme Analiz Sistemi

**Online Dershane**, öğrenci ve öğretmen rollerine sahip, ilişkisel veritabanı tasarımı ve veritabanı katmanında otomasyon (Trigger, View, Referential Integrity) odaklı geliştirilmiş web tabanlı bir dershane yönetim sistemidir.

---

##  Öne Çıkan Özellikler

###  Öğrenci Modülü
* **Öğrenci Paneli (`student_dashboard.php`):** Genel net ortalaması takibi, müfredata bağlı ders videolarını izleme ve müsait saatlerden birebir etüt talep etme.
* **Ders ve Deneme Takvimi (`student_schedule.php`):** Haftalık ders programı ve Cumartesi planlı deneme sınavı takvimi.
* **Deneme Analizi ve Çalışma Programı (`student_exams.php`):** Deneme sonuçları ekleme/güncelleme/silme (CRUD), **Chart.js** ile net gelişim grafiği ve zayıf derslere göre otomatik haftalık çalışma programı üreten kural tabanlı karar destek modülü (`ai_study_plans`).

###  Öğretmen Modülü
* **Öğretmen Paneli (`teacher_dashboard.php`):** Gelen etüt taleplerini onaylama/reddetme, haftalık ders ve etüt saatlerini yönetme, müfredat ilerleme takibi ve konulara ders videosu ekleme.

###  Canlı SQL Sorgu Merkezi
* **Sorgu Merkezi (`queries.php`):** 2 Dinamik (`Prepared Statement`), 2 Aggregate (`GROUP BY` / `HAVING`), 2 Karmaşık `JOIN` (`4+ tablo` ve `NOT EXISTS`) ve 2 `VIEW` sorgusunu doğrudan arayüz üzerinden parametre vererek çalıştırma ve hem SQL kodunu hem sonuç tablosunu anlık görüntüleme.

---

##  Veritabanı Mimarisi (`dershane_db`)

Veritabanı, ilişkisel bütünlüğü (`Foreign Key` ve `CASCADE / RESTRICT` kuralları) veritabanı seviyesinde garanti altına almak için **MySQL InnoDB** motoru ile tasarlanmıştır.

* **11 İlişkisel Tablo & 16 Foreign Key:** `students`, `teachers`, `courses`, `curriculum_topics`, `lesson_videos`, `teacher_schedule`, `etut_requests`, `exam_results`, `exam_calendar`, `ai_study_plans`, `class_schedule`
* **6 Trigger (Tetikleyici):**
  * Deneme sonucu eklendiğinde/güncellendiğinde `net_score` değerinin otomatik hesaplanması.
  * Her deneme değişikliğinde `students.avg_net` (türetilmiş nitelik) alanının otomatik güncellenmesi.
  * Öğretmen bir etüt talebini onayladığında `teacher_schedule` tablosundaki ilgili saatin otomatik kilitlenmesi (`trg_etut_slot_lock`).
* **2 View (Görünüm):**
  * `v_student_course_stats`: Öğrenci ve ders bazlı performans istatistikleri.
  * `v_teacher_etut_panel`: Öğretmen etüt onay ekranı için çok tablolu birleşik görünüm.
* **Domain & İş Kuralları (Constraints):**
  * **Haftalık Deneme Kuralı:** Kayıtlı bir deneme tarihinden sonraki 1–6 gün aralığında mükerrer hafta içi deneme girişinin engellenmesi.
  * **Veri Doğrulama & Güvenlik:** Benzersiz e-posta (`UNIQUE`), isim/soyisim doğrulama kontrolleri ve SQL Injection koruması için tüm sorgularda **PHP Prepared Statements (`?`)**.

---

##  Kullanılan Teknolojiler

| Katman | Teknolojiler |
| :--- | :--- |
| **Backend** | PHP (Prepared Statements) |
| **Veritabanı** | MySQL (InnoDB), phpMyAdmin |
| **Frontend** | HTML5, CSS3, Bootstrap 5, JavaScript |
| **Görselleştirme** | Chart.js |
| **Modelleme & Ortam** | Dia (ER Diyagramı), XAMPP |

---

##  Kurulum (XAMPP)

1. Projeyi bilgisayarınıza klonlayın veya ZIP olarak indirin:
   ```bash
   git clone [https://github.com/KULLANICI-ADIN/online-dershane.git](https://github.com/KULLANICI-ADIN/online-dershane.git)
