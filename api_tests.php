<?php
// api_tests.php
$base_url = 'http://localhost/Hcare%20php%20int/api';

function test($name, $result) {
    echo $result ? "[PASS] $name\n" : "[FAIL] $name\n";
    if (!$result) exit(1);
}

function req($method, $url, $data = null, $headers = []) {
    global $base_url;
    $ch = curl_init($base_url . $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true); // We need headers for cookies/CSRF if needed
    
    // Cookie handling
    $cookieFile = dirname(__FILE__) . '/cookie.txt';
    curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
    curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);

    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        if ($data) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    } elseif ($method === 'PUT') {
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "PUT");
        if ($data) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    } elseif ($method === 'DELETE') {
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, "DELETE");
    }

    $reqHeaders = ['Content-Type: application/json'];
    foreach ($headers as $k => $v) {
        $reqHeaders[] = "$k: $v";
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $reqHeaders);

    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $header_size = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $header = substr($response, 0, $header_size);
    $body = substr($response, $header_size);
    curl_close($ch);

    return ['code' => $httpCode, 'body' => $body, 'headers' => $header];
}

echo "Starting API Tests...\n";

// 1. GET CSRF Token
echo "1. Fetching CSRF Token...\n";
$res = req('GET', '/csrf-token');
$data = json_decode($res['body'], true);
$csrfToken = isset($data['csrfToken']) ? $data['csrfToken'] : null;
test("Get CSRF Token", $res['code'] === 200 && !empty($csrfToken));
echo "   Token: " . substr($csrfToken, 0, 10) . "...\n";

// 2. Login (This is our new endpoint)
echo "2. Logging in...\n";
// We need a user to login. 'admin@hospital.com' | 'admin123'
// The user password in DB is 123456? No, db.json showed "admin123".
// Wait, the client sends { user: ... } to /login. The client does the verification!
// So for this test, we just send a dummy user object to get a token signed.
$userPayload = [
    'id' => 1,
    'email' => 'admin@hospital.com',
    'role' => 'admin',
    'name' => 'Admin User'
];
$res = req('POST', '/login', ['user' => $userPayload]);
$data = json_decode($res['body'], true);
$jwtToken = isset($data['token']) ? $data['token'] : null;
test("Login (Get JWT)", $res['code'] === 200 && !empty($jwtToken));
echo "   JWT: " . substr($jwtToken, 0, 10) . "...\n";

// 3. Create Patient (Needs CSRF + JWT depending on implementation, 
//    but our PHP currently enforces CSRF for POST, and JWT is optional unless we enforced it,
//    but let's send both to be sure).
//    Wait, client.js encrypts data before sending!
//    The server blindly inserts the encrypted string.
//    So we must simulate encryption? 
//    Actually, the PHP code just takes `data` and inserts it.
//    So we can send PLAIN text 'data' in this test, and verify we get it back.
//    For the app to work, it must be encrypted, but for API connectivity test, any string works.

echo "3. Creating Patient...\n";
$dummyData = "U2FsdGVkX1+...SimulatedEncryptedString...";
$res = req('POST', '/patients', 
    ['data' => $dummyData], 
    ['X-CSRF-Token' => $csrfToken] // Authorization header not strictly enforced by index.php yet, but let's add if we did.
);
$data = json_decode($res['body'], true);
$newId = isset($data['id']) ? $data['id'] : null;
test("Create Patient (CSRF Protected)", $res['code'] === 200 && $newId > 0);
echo "   Created ID: $newId\n";

// 4. Read Patient
echo "4. Reading Patient...\n";
$res = req('GET', "/patients/$newId");
$data = json_decode($res['body'], true);
// db.json structure was {id, data}. API returns what it selected.
$retrievedData = isset($data['data']) ? $data['data'] : null;
test("Read Patient", $res['code'] === 200 && $retrievedData === $dummyData);

// 5. Update Patient
echo "5. Updating Patient...\n";
$updatedData = "U2FsdGVkX1+...UpdatedString...";
$res = req('PUT', "/patients/$newId", 
    ['data' => $updatedData],
    ['X-CSRF-Token' => $csrfToken]
);
test("Update Patient", $res['code'] === 200);

// Verify update
$res = req('GET', "/patients/$newId");
$data = json_decode($res['body'], true);
test("Verify Update", $data['data'] === $updatedData);

// 6. Delete Patient
echo "6. Deleting Patient...\n";
$res = req('DELETE', "/patients/$newId", 
    [],
    ['X-CSRF-Token' => $csrfToken]
);
test("Delete Patient", $res['code'] === 200);

// Verify delete
$res = req('GET', "/patients/$newId");
test("Verify Delete (Should be 404)", $res['code'] === 404);

echo "\nAll backend tests passed!\n";
if (file_exists($cookieFile)) unlink($cookieFile);
?>
