<?php
session_start();
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('HTTP/1.1 401 Unauthorized');
    echo json_encode(['success' => false, 'message' => 'Unauthorized access. Please log in as admin.']);
    exit;
}

if (!isset($_SESSION['admin_role']) || $_SESSION['admin_role'] !== 'admin') {
    header('HTTP/1.1 403 Forbidden');
    echo json_encode(['success' => false, 'message' => 'Forbidden: Administrator privileges required.']);
    exit;
}

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['filename'])) {
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
    exit;
}

$filename = $_POST['filename'];
$filepath = 'exams/' . basename($filename);

// Verify file exists
if (!file_exists($filepath)) {
    echo json_encode(['success' => false, 'message' => 'Exam file not found']);
    exit;
}

// Delete the file
if (unlink($filepath)) {
    echo json_encode(['success' => true, 'message' => 'Exam deleted successfully']);
} else {
    echo json_encode(['success' => false, 'message' => 'Failed to delete exam file']);
}
?>
