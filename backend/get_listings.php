<?php
declare(strict_types=1);

header("Content-Type: application/json; charset=UTF-8");

if ($_SERVER["REQUEST_METHOD"] !== "GET") {
    http_response_code(405);
    echo json_encode([
        "ok" => false,
        "error" => "Only GET requests are allowed."
    ]);
    exit;
}

require_once __DIR__ . "/db.php";
$conn = getDbConnection();

$category = isset($_GET["category"]) ? trim((string) $_GET["category"]) : "";
$status = isset($_GET["status"]) ? trim((string) $_GET["status"]) : "available";

$sql = "SELECT
            p.listing_id,
            p.farmer_id,
            u.full_name AS farmer_name,
            u.region AS farmer_region,
            p.crop_name,
            p.category,
            p.quantity_kg,
            p.price_per_kg,
            p.location_note,
            p.status,
            p.created_at
        FROM produce_listings p
        INNER JOIN users u ON p.farmer_id = u.user_id
        WHERE 1 = 1";

$params = [];

if ($status !== "" && $status !== "all") {
    $sql .= " AND p.status = ?";
    $params[] = $status;
}

if ($category !== "" && $category !== "all") {
    $sql .= " AND p.category = ?";
    $params[] = $category;
}

$sql .= " ORDER BY p.created_at DESC";

$stmt = sqlsrv_query($conn, $sql, $params);

if ($stmt === false) {
    error_log(print_r(sqlsrv_errors(), true));
    http_response_code(500);
    echo json_encode([
        "ok" => false,
        "error" => "Failed to fetch produce listings."
    ]);
    exit;
}

$listings = [];

while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {

    $row["listing_id"] = (int) $row["listing_id"];
    $row["farmer_id"] = (int) $row["farmer_id"];
    $row["quantity_kg"] = (float) $row["quantity_kg"];
    $row["price_per_kg"] = (float) $row["price_per_kg"];

    if ($row["created_at"] instanceof DateTimeInterface) {
        $row["created_at"] = $row["created_at"]->format(DATE_ATOM);
    }

    $listings[] = $row;
}

sqlsrv_free_stmt($stmt);

echo json_encode([
    "ok" => true,
    "count" => count($listings),
    "data" => $listings
]);
