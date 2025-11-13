<?php
// Setup database script
$host = 'localhost';
$dbname = 'sgdi';
$username = 'root';
$password = '';

try {
    $pdo = new PDO("mysql:host=$host;charset=utf8", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    // Create database
    $pdo->exec('CREATE DATABASE IF NOT EXISTS sgdi CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $pdo->exec('USE sgdi');

    // Create tables
    $sql = file_get_contents('database_schema.sql');
    $statements = array_filter(array_map('trim', explode(';', $sql)));

    foreach ($statements as $statement) {
        if (!empty($statement) && !preg_match('/^--/', $statement)) {
            $pdo->exec($statement);
        }
    }

    echo 'Database schema created successfully!';
} catch(PDOException $e) {
    echo 'Error: ' . $e->getMessage();
}
?>
