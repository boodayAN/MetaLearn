<?php
session_start();
require_once 'dbconnect.php';
require_once 'certificate_utils.php';

// Проверяем авторизацию
if (!isset($_SESSION['user_id'])) {
    echo "<p>Пожалуйста, войдите в систему.</p>";
    exit;
}

$userId = $_SESSION['user_id'];
$certId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($certId <= 0) {
    echo "<p>Неверный идентификатор сертификата.</p>";
    exit;
}

// Получаем данные сертификата, предмета и пользователя
$sql = "SELECT c.certificate_number, c.issued_at, s.name AS subject_name, u.display_name, u.username, u.surname
        FROM certificates c
        JOIN subjects s ON c.subject_id = s.subject_id
        JOIN users u ON c.user_id = u.user_id
        WHERE c.certificate_id = ? AND c.user_id = ?";
$stmt = $conn->prepare($sql);
if (!$stmt) {
    echo "<p>Ошибка загрузки сертификата.</p>";
    exit;
}
$stmt->bind_param("ii", $certId, $userId);
$stmt->execute();
$result = $stmt->get_result();
if ($result->num_rows === 0) {
    echo "<p>Сертификат не найден.</p>";
    exit;
}
$cert = $result->fetch_assoc();
$stmt->close();
$conn->close();

$siteName = 'MetaLearn'; // При необходимости возьмите из настроек
$logoPath = 'images/logo.png';
$issueDate = date('d.m.Y', strtotime($cert['issued_at']));
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Сертификат | <?php echo htmlspecialchars($siteName); ?></title>
    <link rel="stylesheet" href="css/style.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Montserrat:wght@400;600;700&family=Playfair+Display:wght@600;700&display=swap');
        body {background:#f2f5f8;font-family:'Montserrat', 'Segoe UI', Tahoma, sans-serif;}
        .cert-container {max-width: 1000px;margin:40px auto;padding:160px 80px 100px 80px;background:#fff;border:8px solid #17B198;position:relative;overflow:hidden;border-radius:16px;box-shadow:0 8px 25px rgba(0,0,0,0.12);} 
        /* Верхний конверт-треугольник и нижняя полоса */
        .cert-container::before, .cert-container::after {content:"";position:absolute;left:0;width:100%;height:135px;background:linear-gradient(90deg,#019a88 0%,#17B198 50%,#8dd8cc 100%);z-index:0;}
        .cert-container::before {top:0;clip-path:polygon(0 0,100% 0,100% 70%,50% 100%,0 70%);} /* треугольный низ */
        .cert-container::after {bottom:0;height:70px;} /* ровная полоса */
        /* Поверх баннера контент */
        .cert-content {position:relative;z-index:2;}
        .cert-header {display:flex;align-items:center;justify-content:center;gap:10px;text-align:center;flex-direction:column;margin-bottom:30px;}
        .cert-title {font-family:'Playfair Display',serif;font-size:42px;font-weight:700;color:#17B198;margin:0;line-height:1;}
        .cert-site-name {font-size:18px;font-weight:600;color:#17B198;margin-top:6px;letter-spacing:1px;}
        .cert-body {text-align:center;margin-top:20px;line-height:1.6;color:#333;}
        .recipient {font-size:32px;font-weight:700;margin:10px 0;color:#000;font-family:'Playfair Display',serif;}
        .subject {font-size:24px;font-weight:600;color:#555;margin:20px 0;}
        .login { font-size:15px;color:#666;margin:4px 0 15px 0; }
        .cert-footer {display:flex;justify-content:space-between;align-items:center;margin-top:60px;}
        .cert-number {font-size:14px;color:#888;}
        .date {font-size:16px;color:#333;}
        .download-btn {display:inline-block;margin-top:25px;padding:12px 24px;background:#17B198;color:#fff;border:none;border-radius:4px;cursor:pointer;text-decoration:none;font-size:16px;}
        .download-btn:hover {background:#138c7b;}
        .signature {font-family:cursive;font-size:22px;color:#000;}
        .medal {width:160px;height:160px;border-radius:50%;background:#ffffff;display:flex;align-items:center;justify-content:center;margin:-120px auto 10px auto;position:relative;z-index:3;box-shadow:0 6px 20px rgba(0,0,0,0.15);}  
        .medal img {width:125px;height:auto;}
        .medal-inner{display:none;}
        @media print {
            .download-btn {display:none;}
            body {background:#fff;}
        }
    </style>
</head>
<body>
<div class="cert-container" id="certArea">
  <div class="cert-content">
     <div class="medal"><img src="<?php echo $logoPath; ?>" alt="MetaLearn" /></div>
     <div class="cert-header">
        <div class="cert-header-text">
            <h1 class="cert-title">СЕРТИФИКАТ</h1>
            <p class="cert-site-name"><?php echo htmlspecialchars($siteName); ?></p>
        </div>
    </div>
    <div class="cert-body">
        <p>Настоящим подтверждается, что</p>
        <p class="recipient"><?php echo htmlspecialchars($cert['display_name'] . ' ' . $cert['surname']); ?></p>
        <p class="login">@<?php echo htmlspecialchars($cert['username']); ?></p>
        <p>успешно завершил(а) курс</p>
        <p class="subject">«<?php echo htmlspecialchars($cert['subject_name']); ?>»</p>
        <p>и получил(а) максимальный балл на итоговом тесте.</p>
    </div>
    <div class="cert-footer">
        <div class="signature">
            <?php echo htmlspecialchars($siteName); ?>
        </div>
        <div class="date">
            Дата: <?php echo $issueDate; ?>
        </div>
    </div>
    <div class="cert-number">Номер сертификата: <?php echo htmlspecialchars($cert['certificate_number']); ?></div>
  </div><!-- /.cert-content -->
</div>

<div style="text-align:center;">
    <button class="download-btn" id="downloadPDF">Скачать PDF</button>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
<script>
    document.getElementById('downloadPDF').addEventListener('click', function () {
        const element = document.getElementById('certArea');
        // Сохраняем текущий радиус рамки и убираем скругления для чистого PDF
        const originalRadius = element.style.borderRadius;
        element.style.borderRadius = '0';
        const fileName = 'certificate_<?php echo $certId; ?>.pdf';

        html2canvas(element, { scale: 3, useCORS: true, backgroundColor: null }).then(canvas => {
            const imgData = canvas.toDataURL('image/jpeg', 1.0);
            const pdf = new jspdf.jsPDF({ orientation: 'portrait', unit: 'mm', format: 'a4' });
            const pageW = pdf.internal.pageSize.getWidth();
            const pageH = pdf.internal.pageSize.getHeight();

            // Масштабируем изображение так, чтобы высота заняла всю страницу
            const imgHeight = pageH;
            const imgWidth = (canvas.width / canvas.height) * imgHeight;
            const marginX = (pageW - imgWidth) / 2;

            pdf.addImage(imgData, 'JPEG', marginX, 0, imgWidth, imgHeight, undefined, 'FAST');
            pdf.save(fileName);
            // Возвращаем исходное значение радиуса после сохранения
            element.style.borderRadius = originalRadius;
        });
    });
</script>
</body>
</html> 