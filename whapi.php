<?php
declare(strict_types=1);

/**
 * Normalize phone number digits (e.g. convert leading 08... to 628...).
 */
function normalizeWhapiPhone(string $phone): string
{
    $digits = preg_replace('/[^0-9]/', '', trim($phone));
    if ($digits === '') {
        return '';
    }
    if (str_starts_with($digits, '0')) {
        return '62' . substr($digits, 1);
    }
    return $digits;
}

/**
 * Build WHAPI GET endpoint URL according to docs.whapi.id/api/send-message-get:
 * GET {base_url}/api/sendMessage?apiKey=...&phone=...&message=...
 */
function buildWhapiGetUrl(string $rawUrl, string $apiKey, string $phone, string $message): string
{
    $base = rtrim(trim($rawUrl), '/');
    if ($base === '') {
        return '';
    }

    // Strip any existing query string if user pasted a full sample URL
    $qPos = strpos($base, '?');
    if ($qPos !== false) {
        $base = substr($base, 0, $qPos);
    }

    // Append /api/sendMessage if user only entered the server base URL
    if (!preg_match('#/api/sendMessage$#i', $base)) {
        $base .= '/api/sendMessage';
    }

    $query = http_build_query([
        'apiKey' => $apiKey,
        'phone' => $phone,
        'message' => $message,
    ]);

    return $base . '?' . $query;
}

/**
 * Send a WhatsApp message to 1 recipient via WHAPI GET API and log the result.
 */
function sendWhapiMessage(PDO $pdo, string $message, ?array $settingsOverride = null): array
{
    $settings = $settingsOverride ?? getSettings($pdo);
    $rawUrl = trim($settings['whapi_url'] ?? '');
    $apiKey = trim($settings['whapi_api_key'] ?? '');
    $phone = normalizeWhapiPhone($settings['whapi_phone'] ?? '');

    if ($rawUrl === '' || $apiKey === '' || $phone === '') {
        return [
            'ok' => false,
            'http_code' => 0,
            'error' => 'Konfigurasi WHAPI belum lengkap (URL, API Key, atau Nomor tujuan kosong).',
            'response' => '',
        ];
    }

    $requestUrl = buildWhapiGetUrl($rawUrl, $apiKey, $phone, $message);

    $ch = curl_init($requestUrl);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_HTTPGET => true,
    ]);

    $responseBody = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $ok = ($responseBody !== false && $httpCode >= 200 && $httpCode < 300);
    $logResponse = $responseBody !== false ? (string) $responseBody : $curlErr;

    // Check JSON response status/error if WHAPI returns HTTP 200 with error payload
    if ($ok && $logResponse !== '') {
        $decoded = json_decode($logResponse, true);
        if (is_array($decoded)) {
            if ((isset($decoded['status']) && $decoded['status'] === false) || (isset($decoded['success']) && $decoded['success'] === false)) {
                $ok = false;
            }
        }
    }

    $stmt = $pdo->prepare("INSERT INTO notification_logs (phone, message, status, response, created_at) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([
        $phone,
        $message,
        $ok ? 'success' : 'error',
        mb_substr($logResponse, 0, 500),
        date('Y-m-d H:i:s'),
    ]);

    return [
        'ok' => $ok,
        'http_code' => $httpCode,
        'error' => $ok ? '' : ($curlErr !== '' ? $curlErr : "HTTP {$httpCode}: {$logResponse}"),
        'response' => $logResponse,
    ];
}

/**
 * Check remaining filled gallon stock against warning threshold and send alert if needed.
 */
function checkAndSendLowStockAlert(PDO $pdo, int $filledCount, int $emptyCount, string $groupName, string $personName): ?array
{
    $settings = getSettings($pdo);
    if (($settings['whapi_enabled'] ?? '0') !== '1') {
        return null;
    }

    $threshold = max(0, (int) ($settings['warning_threshold'] ?? 1));
    if ($filledCount > $threshold) {
        return null;
    }

    $message = "⚠️ *PERINGATAN STOK GALON KANTOR*\n\n"
        . "Stok galon tersisa: *{$filledCount} galon*\n"
        . "Jumlah galon kosong: *{$emptyCount} galon*\n"
        . "Penggantian terakhir: *{$groupName}* oleh *{$personName}*\n"
        . "Waktu: " . date('d M Y, H:i') . "\n\n"
        . "Mohon segera lakukan restock galon.";

    return sendWhapiMessage($pdo, $message, $settings);
}
