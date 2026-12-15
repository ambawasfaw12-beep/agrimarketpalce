<?php
declare(strict_types=1);

function getDbConnection(): mixed
{
    static $conn = null;

    if ($conn !== null) {
        return $conn;
    }

    $serverName = ".\\SQLEXPRESS01";
    $connectionInfo = [
        "Database" => "Kegeberew",
        "CharacterSet" => "UTF-8",
        "TrustServerCertificate" => true
    ];

    $conn = sqlsrv_connect($serverName, $connectionInfo);

    if ($conn === false) {
        error_log(print_r(sqlsrv_errors(), true));
        http_response_code(500);
        header("Content-Type: application/json; charset=UTF-8");
        echo json_encode([
            "ok" => false,
            "error" => "Database connection failed."
        ]);
        exit;
    }

    return $conn;
}