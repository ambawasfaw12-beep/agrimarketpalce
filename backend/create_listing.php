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

$farmerId = filter_var($input["farmer_id"] ?? null, FILTER_VALIDATE_INT);
$cropName = trim((string) ($input["crop_name"] ?? ""));
$category = trim((string) ($input["category"] ?? ""));
$quantityKg = filter_var($input["quantity_kg"] ?? null, FILTER_VALIDATE_FLOAT);
$pricePerKg = filter_var($input["price_per_kg"] ?? null, FILTER_VALIDATE_FLOAT);
$locationNote = trim((string) ($input["location_note"] ?? ""));

if ($farmerId === false || $farmerId <= 0) {
    http_response_code(400);
    echo json_encode(["ok" => false, "error" => "Valid farmer_id is required."]);
    exit;
}

if ($cropName === "" || $category === "") {
    http_response_code(400);
    echo json_encode(["ok" => false, "error" => "crop_name and category are required."]);
    exit;
}

if ($quantityKg === false || $quantityKg < 0) {
    http_response_code(400);
    echo json_encode(["ok" => false, "error" => "quantity_kg must be 0 or greater."]);
    exit;
}

if ($pricePerKg === false || $pricePerKg <= 0) {
    http_response_code(400);
    echo json_encode(["ok" => false, "error" => "price_per_kg must be greater than 0."]);
    exit;
}

require_once __DIR__ . "/db.php";
$conn = getDbConnection();

// Confirm the referenced farmer exists before inserting
$checkSql = "SELECT user_id, role FROM users WHERE user_id = ?";
$checkStmt = sqlsrv_query($conn, $checkSql, [$farmerId]);

if ($checkStmt === false) {
    error_log(print_r(sqlsrv_errors(), true));
    http_response_code(500);
    echo json_encode(["ok" => false, "error" => "Failed to verify farmer account."]);
    exit;
}

$farmerRow = sqlsrv_fetch_array($checkStmt, SQLSRV_FETCH_ASSOC);
sqlsrv_free_stmt($checkStmt);

if (!$farmerRow) {
    http_response_code(404);
    echo json_encode(["ok" => false, "error" => "Farmer user not found."]);
    exit;
}

if ($farmerRow["role"] !== "farmer") {
    http_response_code(403);
    echo json_encode(["ok" => false, "error" => "Only users with the farmer role can post listings."]);
    exit;
}

$insertSql = "INSERT INTO produce_listings (
                  farmer_id,
                  crop_name,
                  category,
                  quantity_kg,
                  price_per_kg,
                  location_note,
                  status
              )
              OUTPUT INSERTED.listing_id, INSERTED.status, INSERTED.created_at
              VALUES (?, ?, ?, ?, ?, ?, 'available')";

$params = [
    $farmerId,
    $cropName,
    $category,
    $quantityKg,
    $pricePerKg,
    $locationNote !== "" ? $locationNote : null
];

$stmt = sqlsrv_query($conn, $insertSql, $params);

if ($stmt === false) {
    error_log(print_r(sqlsrv_errors(), true));
    http_response_code(500);
    echo json_encode(["ok" => false, "error" => "Failed to create produce listing."]);
    exit;
}

$inserted = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC);
sqlsrv_free_stmt($stmt);

$listingId = isset($inserted["listing_id"]) ? (int) $inserted["listing_id"] : null;
$createdAt = ($inserted["created_at"] ?? null) instanceof DateTimeInterface
    ? $inserted["created_at"]->format(DATE_ATOM)
    : null;

http_response_code(201);
echo json_encode([
    "ok" => true,
    "message" => "Produce listing created.",
    "data" => [
        "listing_id" => $listingId,
        "farmer_id" => $farmerId,
        "crop_name" => $cropName,
        "category" => $category,
        "quantity_kg" => (float) $quantityKg,
        "price_per_kg" => (float) $pricePerKg,
        "location_note" => $locationNote !== "" ? $locationNote : null,
        "status" => $inserted["status"] ?? "available",
        "created_at" => $createdAt
    ]
]);
