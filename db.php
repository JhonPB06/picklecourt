<?php
$serverName = "DESKTOP-0DTFSSU\SQLEXPRESS";
$connectionOptions = [
    "Database" => "WDDFINAL",
    "Uid" => "",
    "PWD" => "",
];

$conn = sqlsrv_connect($serverName, $connectionOptions);
if ($conn === false) {
    die("Database connection failed: " . print_r(sqlsrv_errors(), true));
}
?>