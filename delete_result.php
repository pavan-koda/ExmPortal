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
require_once 'db_config.php';

$attemptId  = $_POST['attempt_id']  ?? null;

// ── DB delete ────────────────────────────────────────────────────────────────
if ($attemptId) {
    $db = getDB();
    if (!$db) {
        echo json_encode(['success' => false, 'message' => 'DB unavailable']);
        exit;
    }
    try {
        // CASCADE deletes exam_section_results automatically
        $stmt = $db->prepare("DELETE FROM exam_attempts WHERE attempt_id = ?");
        $stmt->execute([$attemptId]);
        echo json_encode(['success' => true, 'message' => 'Attempt deleted from database']);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
    exit;
}

echo json_encode(['success' => false, 'message' => 'No attempt ID provided']);
?>
