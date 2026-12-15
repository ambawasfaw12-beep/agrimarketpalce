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

$orderId = filter_var($input["order_id"] ?? null, FILTER_VALIDATE_INT);
$newStatus = strtolower(trim((string) ($input["order_status"] ?? "")));

$allowedStatuses = ["pending", "confirmed", "completed", "cancelled"];

if ($orderId === false || $orderId <= 0) {
    http_response_code(400);
    echo json_encode([
        "ok" => false,
        "error" => "Valid order_id is required."
    ]);
    exit;
}

if (!in_array($newStatus, $allowedStatuses, true)) {
    http_response_code(400);
    echo json_encode([
        "ok" => false,
        "error" => "order_status must be one of: pending, confirmed, completed, cancelled."
    ]);
    exit;
}

require_once __DIR__ . "/db.php";
$conn = getDbConnection();

// Check current order status first
$selectSql = "SELECT order_id, order_status FROM orders WHERE order_id = ?";
$selectStmt = sqlsrv_query($conn, $selectSql, [$orderId]);

if ($selectStmt === false) {
    error_log(print_r(sqlsrv_errors(), true));
    http_response_code(500);
    echo json_encode([
        "ok" => false,
        "error" => "Failed to look up order."
    ]);
    exit;
}

$currentOrder = sqlsrv_fetch_array($selectStmt, SQLSRV_FETCH_ASSOC);
sqlsrv_free_stmt($selectStmt);

if (!$currentOrder) {
    http_response_code(404);
    echo json_encode([
        "ok" => false,
        "error" => "Order not found."
    ]);
    exit;
}

$currentStatus = (string) $currentOrder["order_status"];

if (in_array($currentStatus, ["completed", "cancelled"], true) && $currentStatus !== $newStatus) {
    http_response_code(409);
    echo json_encode([
        "ok" => false,
        "error" => "Cannot change order_status once an order is " . $currentStatus . "."
    ]);
    exit;
}

$updateSql = "UPDATE orders
              SET order_status = ?
              WHERE order_id = ?";

$updateStmt = sqlsrv_query($conn, $updateSql, [$newStatus, $orderId]);

if ($updateStmt === false) {
    error_log(print_r(sqlsrv_errors(), true));
    http_response_code(500);
    echo json_encode([
        "ok" => false,
        "error" => "Failed to update order status."
    ]);
    exit;
}

sqlsrv_free_stmt($updateStmt);

echo json_encode([
    "ok" => true,
    "message" => "Order status updated.",
    "data" => [
        "order_id" => $orderId,
        "previous_status" => $currentStatus,
        "order_status" => $newStatus
    ]
]);
