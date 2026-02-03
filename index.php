<?php
// API modunda hataları gizle ama debug verisini JSON'a ekle
error_reporting(0);
ini_set('display_errors', 0);

header('Content-Type: application/json; charset=utf-8');

$user  = $_GET['user'] ?? null;
$pass  = $_GET['pass'] ?? null;
$proxy = $_GET['proxy'] ?? null;

if (!$user || !$pass) {
    echo json_encode(["status" => "error", "message" => "Eksik parametre."], JSON_UNESCAPED_UNICODE);
    exit;
}

$cookieFile = tempnam(sys_get_temp_dir(), 'ct_proxy_cookie');

function request($url, $method = 'GET', $data = null, $cookieFile, $proxy = null) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 35);
    curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
    curl_setopt($ch, CURLOPT_HTTP_VERSION, CURL_HTTP_VERSION_2_0);

    $headers = [
        'upgrade-insecure-requests: 1',
        'user-agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36',
        'accept: text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,image/apng,*/*;q=0.8',
        'accept-language: tr-TR,tr;q=0.9,en-US;q=0.8,en;q=0.7',
        'sec-fetch-site: none',
        'sec-fetch-mode: navigate',
        'sec-fetch-dest: document'
    ];
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

    // Proxy Parçalama (ip:port:user:pass)
    if ($proxy) {
        $p = explode(':', $proxy);
        curl_setopt($ch, CURLOPT_PROXY, $p[0] . ':' . $p[1]);
        if (isset($p[2]) && isset($p[3])) {
            curl_setopt($ch, CURLOPT_PROXYUSERPWD, $p[2] . ':' . $p[3]);
        }
    }

    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    }

    $res = curl_exec($ch);
    $info = curl_getinfo($ch);
    curl_close($ch);
    
    return ['body' => $res, 'code' => $info['http_code'], 'url' => $info['url']];
}

// 1. ADIM
$step1 = request('https://crackturkey.xyz/login/', 'GET', null, $cookieFile, $proxy);

// Debug Bilgisi Hazırlama
$debug = [
    "step1_code" => $step1['code'],
    "step1_url" => $step1['url'],
    "step1_body_preview" => htmlspecialchars(substr($step1['body'], 0, 1500)) // İlk 1500 karakter
];

preg_match('/name="_xfToken" value="(.*?)"/', $step1['body'], $token);
$xfToken = $token[1] ?? null;

if (!$xfToken) {
    @unlink($cookieFile);
    echo json_encode([
        "status" => "RETRY", 
        "message" => "Token Bulunamadı", 
        "debug" => $debug // Hatayı anlamak için burayı oku
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

// 2. ADIM (Login) - Token bulunursa burası çalışır
$loginData = [
    '_xfToken' => $xfToken,
    'login' => $user,
    'password' => $pass,
    'remember' => 1
];

$step2 = request('https://crackturkey.xyz/login/login', 'POST', $loginData, $cookieFile, $proxy);

$output = [
    "status" => "FINISH",
    "token" => $xfToken,
    "login_url" => $step2['url'],
    "body_preview" => htmlspecialchars(substr($step2['body'], 0, 1000)),
    "debug" => $debug
];

@unlink($cookieFile);
echo json_encode($output, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
