<?php
session_start();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $questionNum = $_POST['questionNum'] ?? null;
    $answer = $_POST['answer'] ?? '';

    if ($questionNum !== null) {
        if (!isset($_SESSION['user_answers'])) {
            $_SESSION['user_answers'] = [];
        }

        $_SESSION['user_answers'][$questionNum] = $answer;
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false]);
    }
}
?>
