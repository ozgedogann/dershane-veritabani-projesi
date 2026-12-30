<?php
// Oturum (Session) başlatıyoruz ki giriş yapan kullanıcıyı diğer sayfalarda hatırlayalım
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$host = "localhost";
$user = "root";       // XAMPP'ta varsayılan kullanıcı adı 'root'
$pass = "";           // XAMPP'ta varsayılan şifre boştur
$dbname = "dershane_db";

// MySQL bağlantısını kur
$conn = new mysqli($host, $user, $pass, $dbname);

// Bağlantı hatası varsa ekrana yaz ve durdur
if ($conn->connect_error) {
    die("Veritabanına bağlanılamadı: " . $conn->connect_error);
}

// Türkçe karakterlerin düzgün görünmesi için karakter seti
$conn->set_charset("utf8mb4");
?>