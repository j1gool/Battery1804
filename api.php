<?php
// api.php - Helper functions for Peik API

// =================================================================
// ============== SECTION 1: PEIK CUSTOMER CLUB API ==============
// =================================================================

/**
 * A function to communicate with the Peik Customer Club API.
 * Handles GET requests and simple parameters.
 */
function callPeikApi($endpoint, $params = []) {
    // API URL is now read from the config file
    $baseUrl = PEIK_API_URL;
    $url = rtrim($baseUrl, '/') . '/' . ltrim($endpoint, '/');

    if (!empty($params)) {
        $url .= '?' . http_build_query($params);
    }

    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Accept: application/json',
        'Content-Type: application/json',
        'User-Agent: Customer-Management-System/1.0'
    ]);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_MAXREDIRS, 3);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($error) {
        Utils::logSystem("Peik API cURL Error for endpoint {$endpoint}: " . $error, 'error');
        return ['success' => false, 'message' => 'خطا در اتصال به API باشگاه مشتریان.'];
    }
    
    if ($httpCode !== 200) {
        Utils::logSystem("Peik API HTTP Error. Endpoint: {$endpoint}, HTTP Code: {$httpCode}, Response: " . $response, 'error');
        return ['success' => false, 'message' => 'API باشگاه مشتریان پاسخ ناموفق برگرداند.'];
    }

    $decodedResponse = json_decode($response, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        Utils::logSystem("Peik API JSON Decode Error for endpoint {$endpoint}. Raw Response: " . $response, 'error');
        return ['success' => false, 'message' => 'پاسخ دریافت شده از API باشگاه مشتریان معتبر نیست.'];
    }

    return $decodedResponse;
}

/**
 * Call Peik API with POST method (for cache clearing)
 */
function callPeikApiPost($endpoint, $data = []) {
    $baseUrl = PEIK_API_URL;
    $url = rtrim($baseUrl, '/') . '/' . ltrim($endpoint, '/');
    
    // Get API key from config
    $apiConfig = require_once dirname(__FILE__) . '/config_api.php';
    $apiKey = $apiConfig['api_keys'][0] ?? 'BaT1804_PeiK_SecReT_KeY_9K7mN2pQ4rT8vX1zA';
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'POST'); // Explicitly set POST method
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Accept: application/json',
        'Content-Type: application/json',
        'X-API-Key: ' . $apiKey,
        'User-Agent: Customer-Management-System/1.0'
    ]);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    // Disable FOLLOWLOCATION for POST to prevent method change to GET on redirect
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
    curl_setopt($ch, CURLOPT_MAXREDIRS, 0);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $requestMethod = curl_getinfo($ch, CURLINFO_EFFECTIVE_METHOD); // Get actual method used
    $error = curl_error($ch);
    curl_close($ch);
    
    // Log request details for debugging
    Utils::logSystem("Peik API POST Request. URL: {$url}, Method: {$requestMethod}, HTTP Code: {$httpCode}", 'info');
    
    if ($error) {
        Utils::logSystem("Peik API POST cURL Error for endpoint {$endpoint}: " . $error, 'error');
        return ['success' => false, 'message' => 'خطا در اتصال به API پیک.'];
    }
    
    if ($httpCode !== 200) {
        Utils::logSystem("Peik API POST HTTP Error. URL: {$url}, Method: {$requestMethod}, Endpoint: {$endpoint}, HTTP Code: {$httpCode}, Response: " . substr($response, 0, 500), 'warning');
        return ['success' => false, 'message' => 'API پیک پاسخ ناموفق برگرداند.', 'http_code' => $httpCode, 'response' => $response];
    }
    
    $decodedResponse = json_decode($response, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        Utils::logSystem("Peik API POST JSON Decode Error for endpoint {$endpoint}. Raw Response: " . $response, 'warning');
        return ['success' => false, 'message' => 'پاسخ دریافت شده از API پیک معتبر نیست.'];
    }
    
    return $decodedResponse;
}

