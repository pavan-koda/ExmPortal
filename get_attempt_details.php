<?php
session_start();
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('HTTP/1.1 401 Unauthorized');
    echo json_encode(['success' => false, 'message' => 'Unauthorized access. Please log in as admin.']);
    exit;
}

require_once 'db_config.php';
header('Content-Type: application/json');

$attemptId = $_GET['attempt_id'] ?? null;
if (!$attemptId) {
    echo json_encode(['success' => false, 'message' => 'Missing attempt ID']);
    exit;
}

$db = getDB();
if (!$db) {
    echo json_encode(['success' => false, 'message' => 'DB error']);
    exit;
}

$stmt = $db->prepare("SELECT section_number, question_number, question_text, student_answer, correct_answer, is_correct FROM exam_student_answers WHERE attempt_id = ? ORDER BY section_number ASC, question_number ASC");
$stmt->execute([$attemptId]);
$answers = $stmt->fetchAll();

echo json_encode(['success' => true, 'data' => $answers]);
?>