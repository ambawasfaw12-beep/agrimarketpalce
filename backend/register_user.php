<?php
declare(strict_types=1);

header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER["REQUEST_METHOD"] !== "POST") {
    http_response_code(405);
    echo json_encode([
        "ok" => false,
        "error" => "Only POST requests are allowed."
    ]);
    exit;
}

$rawInput = file_get_contents("php://input");
$input = json_decode($rawInput ?: "", true);

if (!is_array($input)) {
    $input = $_POST;
}

$fullName = trim((string) ($input["full_name"] ?? ""));
$phoneNumber = trim((string) ($input["phone_number"] ?? ""));
$role = strtolower(trim((string) ($input["role"] ?? "")));
$region = trim((string) ($input["region"] ?? ""));

if ($fullName === "" || mb_strlen($fullName) > 120) {
    http_response_code(400);
    echo json_encode([
        "ok" => false,
        "error" => "full_name is required and must be 120 characters or fewer."
    ]);
    exit;
}

if ($phoneNumber === "" || strlen($phoneNumber) > 25) {
    http_response_code(400);
    echo json_encode([
        "ok" => false,
        "error" => "phone_number is required and must be 25 characters or fewer."
    ]);
    exit;
}

if (!in_array($role, ["farmer", "buyer"], true)) {
    http_response_code(400);
    echo json_encode([
        "ok" => false,
        "error" => "role must be either 'farmer' or 'buyer'."
    ]);
    exit;
}

if (mb_strlen($region) > 80) {
    http_response_code(400);
    echo json_encode([
        "ok" => false,
        "error" => "region must be 80 characters or fewer."
    ]);
    exit;
}

require_once __DIR__ . "/db.php";
$conn = getDbConnection();

// Check whether phone_number already exists before inserting
$dupSql = "SELECT user_id FROM users WHERE phone_number = ?";
$dupStmt = sqlsrv_query($conn, $dupSql, [$phoneNumber]);

if ($dupStmt === false) {
    error_log(print_r(sqlsrv_errors(), true));
    http_response_code(500);
    echo json_encode([
        "ok" => false,
        "error" => "Failed to check existing phone number."
    ]);
    exit;
}

$existing = sqlsrv_fetch_array($dupStmt, SQLSRV_FETCH_ASSOC);
sqlsrv_free_stmt($dupStmt);

if ($existing) {
    http_response_code(409);
    echo json_encode([
        "ok" => false,
        "error" => "A user with this phone_number is already registered."
    ]);
    exit;
}

$insertSql = "INSERT INTO users (
                  full_name,
                  phone_number,
                  role,
                  region
              )
              OUTPUT INSERTED.user_id, INSERTED.created_at
              VALUES (?, ?, ?, ?)";

$params = [
    $fullName,
    $phoneNumber,
    $role,
    $region !== "" ? $region : null
];

$stmt = sqlsrv_query($conn, $insertSql, $params);

if ($stmt === false) {
    error_log(print_r(sqlsrv_errors(), true));
    http_response_code(500);
    echo json_encode([
        "ok" => false,
        "error" => "Failed to register user."
    ]);
    exit;
}

$inserted = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
sqlsrv_free_stmt($stmt);

$userId = isset($inserted["user_id"]) ? (int) $inserted["user_id"] : null;
$createdAt = ($inserted["created_at"] ?? null) instanceof DateTimeInterface
    ? $inserted["created_at"]->format(DATE_ATOM)
    : null;

http_response_code(201);
echo json_encode([
    "ok" => true,
    "message" => "User registered successfully.",
    "data" => [
        "user_id" => $userId,
        "full_name" => $fullName,
        "phone_number" => $phoneNumber,
        "role" => $role,
        "region" => $region !== "" ? $region : null,
        "created_at" => $createdAt
    ]
]);
