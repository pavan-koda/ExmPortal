<?php
session_start();

// Get student info from POST
$studentName = $_POST['studentName'] ?? '';
$studentEmail = $_POST['studentEmail'] ?? '';

// Validate inputs
if (empty($studentName) || empty($studentEmail)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Missing student information']);
    exit;
}

// Store in session
$_SESSION['student_name'] = htmlspecialchars($studentName);
$_SESSION['student_email'] = htmlspecialchars($studentEmail);

// Generate a unique attempt ID and start time for database tracking
$_SESSION['attempt_id'] = bin2hex(random_bytes(16));
$_SESSION['started_at'] = date('Y-m-d H:i:s');

// Return success
echo json_encode(['success' => true]);
?>
