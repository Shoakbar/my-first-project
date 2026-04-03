<?php
/**
 * PHP Application - Log va Metrik generatsiya qiluvchi ilova
 *
 * Bu ilova har bir so'rovda log yozadi va metrikalar yaratadi.
 * Loglar /var/log/app/ papkasiga yoziladi, Promtail ularni o'qib Lokiga yuboradi.
 */

// ========== LOG SOZLAMALARI ==========
$logDir = '/var/log/app';
if (!is_dir($logDir)) {
    mkdir($logDir, 0777, true);
}

$logFile = $logDir . '/app.log';

/**
 * Log yozish funksiyasi
 * JSON formatda yozadi - Loki uchun qulay
 */
function writeLog(string $level, string $message, array $context = []): void
{
    global $logFile;

    $logEntry = json_encode([
        'timestamp' => date('c'),              // ISO 8601 format: 2026-04-03T12:00:00+00:00
        'level'     => $level,                  // INFO, WARNING, ERROR, CRITICAL
        'message'   => $message,                // Log xabari
        'context'   => $context,                // Qo'shimcha ma'lumotlar
        'request'   => [
            'method' => $_SERVER['REQUEST_METHOD'] ?? 'CLI',
            'uri'    => $_SERVER['REQUEST_URI'] ?? '/',
            'ip'     => $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1',
        ],
    ]) . "\n";

    file_put_contents($logFile, $logEntry, FILE_APPEND | LOCK_EX);
}

// ========== METRIKALAR (Prometheus formati) ==========
$metricsFile = $logDir . '/metrics.prom';

/**
 * Metrika yozish funksiyasi
 * Prometheus text format - Grafana to'g'ridan-to'g'ri o'qiy oladi
 */
function updateMetrics(string $endpoint, float $duration): void
{
    global $metricsFile;

    // Har bir so'rovni hisoblash
    $counterFile = '/var/log/app/request_count.dat';
    $errorFile = '/var/log/app/error_count.dat';

    // So'rovlar sonini oshirish
    $count = 0;
    if (file_exists($counterFile)) {
        $count = (int)file_get_contents($counterFile);
    }
    $count++;
    file_put_contents($counterFile, $count);

    // Xatolar sonini o'qish
    $errors = 0;
    if (file_exists($errorFile)) {
        $errors = (int)file_get_contents($errorFile);
    }

    // Prometheus formatda metrikalar yozish
    $metrics = "";
    $metrics .= "# HELP http_requests_total Jami HTTP so'rovlar soni\n";
    $metrics .= "# TYPE http_requests_total counter\n";
    $metrics .= "http_requests_total{endpoint=\"{$endpoint}\"} {$count}\n";
    $metrics .= "# HELP http_request_duration_seconds So'rov davomiyligi (sekundlarda)\n";
    $metrics .= "# TYPE http_request_duration_seconds gauge\n";
    $metrics .= "http_request_duration_seconds{endpoint=\"{$endpoint}\"} {$duration}\n";
    $metrics .= "# HELP http_errors_total Jami xatolar soni\n";
    $metrics .= "# TYPE http_errors_total counter\n";
    $metrics .= "http_errors_total {$errors}\n";

    file_put_contents($metricsFile, $metrics);
}

function incrementErrors(): void
{
    $errorFile = '/var/log/app/error_count.dat';
    $errors = 0;
    if (file_exists($errorFile)) {
        $errors = (int)file_get_contents($errorFile);
    }
    $errors++;
    file_put_contents($errorFile, $errors);
}

// ========== ASOSIY ILOVA ==========
$startTime = microtime(true);
$uri = $_SERVER['REQUEST_URI'] ?? '/';

// Routing - URL bo'yicha sahifalarni ajratish
switch (true) {
    // Bosh sahifa
    case $uri === '/' || $uri === '/index.php':
        writeLog('INFO', 'Bosh sahifa ochildi', ['page' => 'home']);
        $page = 'home';
        $title = 'Bosh Sahifa';
        $content = '<h2>PHP Monitoring Demo</h2>
            <p>Bu ilova loglar va metrikalar generatsiya qiladi.</p>
            <ul>
                <li><a href="/">Bosh sahifa</a> - INFO log</li>
                <li><a href="/products">Mahsulotlar</a> - INFO log</li>
                <li><a href="/error">Xato sahifa</a> - ERROR log</li>
                <li><a href="/slow">Sekin sahifa</a> - WARNING log (3 soniya)</li>
                <li><a href="/critical">Kritik xato</a> - CRITICAL log</li>
                <li><a href="/metrics">Metrikalar</a> - Prometheus format</li>
            </ul>';
        break;

    // Mahsulotlar sahifasi - oddiy INFO log
    case $uri === '/products':
        writeLog('INFO', 'Mahsulotlar sahifasi ochildi', [
            'page' => 'products',
            'count' => 42,
        ]);
        $page = 'products';
        $title = 'Mahsulotlar';
        $content = '<h2>Mahsulotlar ro\'yxati</h2>
            <p>42 ta mahsulot topildi. (INFO log yozildi)</p>';
        break;

    // Ataylab xato generatsiya qilish - ERROR log
    case $uri === '/error':
        incrementErrors();
        writeLog('ERROR', 'Database ulanish xatosi!', [
            'page' => 'error',
            'error_code' => 500,
            'db_host' => 'mysql:3306',
        ]);
        $page = 'error';
        $title = 'Xato!';
        http_response_code(500);
        $content = '<h2 style="color:red;">500 - Database xatosi!</h2>
            <p>ERROR log yozildi. Grafanada alert kelishi kerak!</p>';
        break;

    // Sekin sahifa - WARNING log
    case $uri === '/slow':
        writeLog('WARNING', 'Sahifa juda sekin yuklanmoqda', [
            'page' => 'slow',
            'delay_seconds' => 3,
        ]);
        sleep(3); // 3 soniya kutish
        $page = 'slow';
        $title = 'Sekin sahifa';
        $content = '<h2 style="color:orange;">Sekin sahifa</h2>
            <p>Bu sahifa 3 soniyada yuklandi. WARNING log yozildi.</p>';
        break;

    // Kritik xato - CRITICAL log (Telegram alert kelishi kerak)
    case $uri === '/critical':
        incrementErrors();
        writeLog('CRITICAL', 'SERVER DOWN! Kritik xato yuz berdi!', [
            'page' => 'critical',
            'error_code' => 503,
            'service' => 'payment-gateway',
        ]);
        $page = 'critical';
        $title = 'CRITICAL!';
        http_response_code(503);
        $content = '<h2 style="color:darkred;">503 - CRITICAL XATO!</h2>
            <p>CRITICAL log yozildi. Telegramga alert yuborilishi kerak!</p>';
        break;

    // Metrikalar endpointi - Prometheus format
    case $uri === '/metrics':
        header('Content-Type: text/plain');
        if (file_exists($metricsFile)) {
            echo file_get_contents($metricsFile);
        } else {
            echo "# No metrics yet\n";
        }
        exit;

    // 404 - sahifa topilmadi
    default:
        writeLog('WARNING', 'Sahifa topilmadi', ['uri' => $uri]);
        $page = '404';
        $title = '404';
        http_response_code(404);
        $content = '<h2>404 - Sahifa topilmadi</h2>';
        break;
}

// So'rov davomiyligini hisoblash
$duration = round(microtime(true) - $startTime, 4);
updateMetrics($uri, $duration);

// ========== HTML SHABLON ==========
?>
<!DOCTYPE html>
<html lang="uz">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($title) ?> - PHP Monitoring</title>
    <style>
        body { font-family: Arial, sans-serif; max-width: 800px; margin: 50px auto; padding: 20px; background: #1a1a2e; color: #eee; }
        a { color: #00d4ff; }
        h1 { color: #00d4ff; }
        .nav { background: #16213e; padding: 15px; border-radius: 8px; margin-bottom: 20px; }
        .nav a { margin-right: 15px; text-decoration: none; }
        .card { background: #16213e; padding: 20px; border-radius: 8px; margin-top: 20px; }
        .footer { margin-top: 40px; color: #666; font-size: 12px; }
    </style>
</head>
<body>
    <h1>PHP Monitoring Demo</h1>
    <div class="nav">
        <a href="/">Bosh sahifa</a>
        <a href="/products">Mahsulotlar</a>
        <a href="/error">Error</a>
        <a href="/slow">Slow</a>
        <a href="/critical">Critical</a>
        <a href="/metrics">Metrics</a>
    </div>
    <div class="card">
        <?= $content ?>
    </div>
    <div class="card">
        <h3>So'rov ma'lumotlari:</h3>
        <p>Davomiylik: <?= $duration ?> soniya</p>
        <p>Vaqt: <?= date('Y-m-d H:i:s') ?></p>
        <p>Sahifa: <?= htmlspecialchars($page) ?></p>
    </div>
    <div class="footer">
        <p>Loglar: /var/log/app/app.log | Metrikalar: /metrics</p>
        <p>Grafana: <a href="http://localhost:3000">http://localhost:3000</a></p>
    </div>
</body>
</html>
