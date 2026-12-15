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

$listingId = filter_var($input["listing_id"] ?? null, FILTER_VALIDATE_INT);
$buyerId = filter_var($input["buyer_id"] ?? null, FILTER_VALIDATE_INT);
$quantityKg = filter_var($input["quantity_kg"] ?? null, FILTER_VALIDATE_FLOAT);

if ($listingId === false || $listingId <= 0) {
    http_response_code(400);
    echo json_encode(["ok" => false, "error" => "Valid listing_id is required."]);
    exit;
}

if ($buyerId === false || $buyerId <= 0) {
    http_response_code(400);
    echo json_encode(["ok" => false, "error" => "Valid buyer_id is required."]);
    exit;
}

if ($quantityKg === false || $quantityKg <= 0) {
    http_response_code(400);
    echo json_encode(["ok" => false, "error" => "quantity_kg must be greater than 0."]);
    exit;
}

require_once __DIR__ . "/db.php";
$conn = getDbConnection();

// 1. Confirm buyer exists
$buyerSql = "SELECT user_id, role FROM users WHERE user_id = ?";
$buyerStmt = sqlsrv_query($conn, $buyerSql, [$buyerId]);

if ($buyerStmt === false) {
    error_log(print_r(sqlsrv_errors(), true));
    http_response_code(500);
    echo json_encode(["ok" => false, "error" => "Failed to verify buyer account."]);
    exit;
}

$buyerRow = sqlsrv_fetch_array($buyerStmt, SQLSRV_FETCH_ASSOC);
sqlsrv_free_stmt($buyerStmt);

if (!$buyerRow) {
    http_response_code(404);
    echo json_encode(["ok" => false, "error" => "Buyer user not found."]);
    exit;
}

// 2. Start transaction before reading/locking listing stock and writing rows
if (sqlsrv_begin_transaction($conn) === false) {
    error_log(print_r(sqlsrv_errors(), true));
    http_response_code(500);
    echo json_encode(["ok" => false, "error" => "Could not start database transaction."]);
    exit;
}

// Lock the target listing row with UPDLOCK, ROWLOCK inside the transaction
$lockSql = "SELECT
                listing_id,
                farmer_id,
                quantity_kg,
                price_per_kg,
                status
            FROM produce_listings WITH (UPDLOCK, ROWLOCK)
            WHERE listing_id = ?";

$lockStmt = sqlsrv_query($conn, $lockSql, [$listingId]);

if ($lockStmt === false) {
    error_log(print_r(sqlsrv_errors(), true));
    sqlsrv_rollback($conn);
    http_response_code(500);
    echo json_encode(["ok" => false, "error" => "Failed to check listing availability."]);
    exit;
}

$listingRow = sqlsrv_fetch_array($lockStmt, SQLSRV_FETCH_ASSOC);
sqlsrv_free_stmt($lockStmt);

if (!$listingRow) {
    sqlsrv_rollback($conn);
    http_response_code(404);
    echo json_encode(["ok" => false, "error" => "Produce listing not found."]);
    exit;
}

if ((int) $listingRow["farmer_id"] === $buyerId) {
    sqlsrv_rollback($conn);
    http_response_code(400);
    echo json_encode(["ok" => false, "error" => "Farmers cannot order their own listing."]);
    exit;
}

if ($listingRow["status"] !== "available") {
    sqlsrv_rollback($conn);
    http_response_code(409);
    echo json_encode(["ok" => false, "error" => "Listing is not available for ordering."]);
    exit;
}

$availableQty = (float) $listingRow["quantity_kg"];
$pricePerKg = (float) $listingRow["price_per_kg"];
$orderQty = (float) $quantityKg;

if ($orderQty > $availableQty) {
    sqlsrv_rollback($conn);
    http_response_code(409);
    echo json_encode([
        "ok" => false,
        "error" => "Requested quantity exceeds available stock (" . $availableQty . " kg)."
    ]);
    exit;
}

$remainingQty = round($availableQty - $orderQty, 2);
$newStatus = ($remainingQty <= 0.0) ? "sold" : "available";
$totalPrice = round($orderQty * $pricePerKg, 2);

// 3. Insert order record
$insertOrderSql = "INSERT INTO orders (
                       listing_id,
                       buyer_id,
                       quantity_kg,
                       total_price,
                       order_status
                   )
                   OUTPUT INSERTED.order_id, INSERTED.order_status, INSERTED.created_at
                   VALUES (?, ?, ?, ?, 'pending')";

$orderParams = [$listingId, $buyerId, $orderQty, $totalPrice];
$orderStmt = sqlsrv_query($conn, $insertOrderSql, $orderParams);

if ($orderStmt === false) {
    error_log(print_r(sqlsrv_errors(), true));
    sqlsrv_rollback($conn);
    http_response_code(500);
    echo json_encode(["ok" => false, "error" => "Failed to create order."]);
    exit;
}

$insertedOrder = sqlsrv_fetch_array($orderStmt, SQLSRV_FETCH_ASSOC);
sqlsrv_free_stmt($orderStmt);

// 4. Update listing remaining quantity and status
$updateListingSql = "UPDATE produce_listings
                     SET quantity_kg = ?,
                         status = ?
                     WHERE listing_id = ?";

$updateParams = [$remainingQty, $newStatus, $listingId];
$updateStmt = sqlsrv_query($conn, $updateListingSql, $updateParams);

if ($updateStmt === false) {
    error_log(print_r(sqlsrv_errors(), true));
    sqlsrv_rollback($conn);
    http_response_code(500);
    echo json_encode(["ok" => false, "error" => "Failed to update listing stock."]);
    exit;
}

sqlsrv_free_stmt($updateStmt);

// 5. Commit both changes together
if (sqlsrv_commit($conn) === false) {
    error_log(print_r(sqlsrv_errors(), true));
    sqlsrv_rollback($conn);
    http_response_code(500);
    echo json_encode(["ok" => false, "error" => "Failed to commit order transaction."]);
    exit;
}

$orderId = isset($insertedOrder["order_id"]) ? (int) $insertedOrder["order_id"] : null;
$createdAt = ($insertedOrder["created_at"] ?? null) instanceof DateTimeInterface
    ? $insertedOrder["created_at"]->format(DATE_ATOM)
    : null;

http_response_code(201);
echo json_encode([
    "ok" => true,
    "message" => "Order placed successfully.",
    "data" => [
        "order_id" => $orderId,
        "listing_id" => $listingId,
        "buyer_id" => $buyerId,
        "quantity_kg" => $orderQty,
        "price_per_kg" => $pricePerKg,
        "total_price" => $totalPrice,
        "order_status" => $insertedOrder["order_status"] ?? "pending",
        "remaining_listing_kg" => $remainingQty,
        "listing_status" => $newStatus,
        "created_at" => $createdAt
    ]
]);
