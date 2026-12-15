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

$buyerId = isset($_GET["buyer_id"]) ? filter_var($_GET["buyer_id"], FILTER_VALIDATE_INT) : null;
$farmerId = isset($_GET["farmer_id"]) ? filter_var($_GET["farmer_id"], FILTER_VALIDATE_INT) : null;
$status = isset($_GET["status"]) ? strtolower(trim((string) $_GET["status"])) : "all";

$allowedStatuses = ["pending", "confirmed", "completed", "cancelled"];

$sql = "SELECT
            o.order_id,
            o.listing_id,
            o.buyer_id,
            buyer.full_name AS buyer_name,
            buyer.phone_number AS buyer_phone,
            p.farmer_id,
            farmer.full_name AS farmer_name,
            p.crop_name,
            p.category,
            o.quantity_kg,
            o.total_price,
            o.order_status,
            o.created_at
        FROM orders o
        INNER JOIN produce_listings p ON o.listing_id = p.listing_id
        INNER JOIN users buyer ON o.buyer_id = buyer.user_id
        INNER JOIN users farmer ON p.farmer_id = farmer.user_id
        WHERE 1 = 1";

$params = [];

if ($buyerId !== null && $buyerId !== false && $buyerId > 0) {
    $sql .= " AND o.buyer_id = ?";
    $params[] = $buyerId;
}

if ($farmerId !== null && $farmerId !== false && $farmerId > 0) {
    $sql .= " AND p.farmer_id = ?";
    $params[] = $farmerId;
}

if ($status !== "" && $status !== "all") {
    if (!in_array($status, $allowedStatuses, true)) {
        http_response_code(400);
        echo json_encode([
            "ok" => false,
            "error" => "Invalid status filter."
        ]);
        exit;
    }
    $sql .= " AND o.order_status = ?";
    $params[] = $status;
}

$sql .= " ORDER BY o.created_at DESC";

$stmt = sqlsrv_query($conn, $sql, $params);

if ($stmt === false) {
    error_log(print_r(sqlsrv_errors(), true));
    http_response_code(500);
    echo json_encode([
        "ok" => false,
        "error" => "Failed to fetch orders."
    ]);
    exit;
}

$orders = [];

while ($row = sqlsrv_fetch_array($stmt, SQLSRV_FETCH_ASSOC)) {
    $row["order_id"] = (int) $row["order_id"];
    $row["listing_id"] = (int) $row["listing_id"];
    $row["buyer_id"] = (int) $row["buyer_id"];
    $row["farmer_id"] = (int) $row["farmer_id"];
    $row["quantity_kg"] = (float) $row["quantity_kg"];
    $row["total_price"] = (float) $row["total_price"];

    if ($row["created_at"] instanceof DateTimeInterface) {
        $row["created_at"] = $row["created_at"]->format(DATE_ATOM);
    }

    $orders[] = $row;
}

sqlsrv_free_stmt($stmt);

echo json_encode([
    "ok" => true,
    "count" => count($orders),
    "data" => $orders
]);
