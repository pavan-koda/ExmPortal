<?php
session_start();

// Initialize violations array if not exists
if (!isset($_SESSION['violations'])) {
    $_SESSION['violations'] = [];
}

// Get violation data
$type = $_POST['type'] ?? '';
$count = intval($_POST['count'] ?? 0);

// Add violation to session
$_SESSION['violations'][] = [
    'type' => $type,
    'count' => $count,
    'timestamp' => date('Y-m-d H:i:s')
];

// Update total violation count
$_SESSION['total_violations'] = $count;

// Return success
echo json_encode(['success' => true, 'count' => $count]);
?>
