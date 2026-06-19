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

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

// Check if file was uploaded
if (!isset($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
    $error = isset($_FILES['csv_file']) ? $_FILES['csv_file']['error'] : 'No file uploaded';
    echo json_encode(['success' => false, 'message' => 'File upload failed: ' . $error]);
    exit;
}

$uploadedFile = $_FILES['csv_file'];
$fileName = $uploadedFile['tmp_name'];

// Verify it's a CSV file
$fileExtension = strtolower(pathinfo($uploadedFile['name'], PATHINFO_EXTENSION));
if ($fileExtension !== 'csv') {
    echo json_encode(['success' => false, 'message' => 'Only CSV files are allowed']);
    exit;
}

// Read and verify CSV headers
if (($handle = fopen($fileName, "r")) !== FALSE) {
    $header = fgetcsv($handle);

    // Expected headers
    $expectedHeaders = [
        'A - Question',
        'B - Correct Answer',
        'C - Wrong Option',
        'D - Wrong Option',
        'E - Wrong Option',
        'No. of Questions to Show',
        'Pass Percentage',
        'Exam Name'
    ];

    // Verify headers match
    $headerMismatch = [];
    for ($i = 0; $i < count($expectedHeaders); $i++) {
        if (!isset($header[$i]) || trim($header[$i]) !== $expectedHeaders[$i]) {
            $headerMismatch[] = "Column " . chr(65 + $i) . ": Expected '{$expectedHeaders[$i]}', found '" . ($header[$i] ?? 'MISSING') . "'";
        }
    }

    if (!empty($headerMismatch)) {
        fclose($handle);
        echo json_encode([
            'success' => false,
            'message' => 'CSV header validation failed',
            'errors' => $headerMismatch
        ]);
        exit;
    }

    // Read first data row to get exam name
    $firstRow = fgetcsv($handle);
    if (!$firstRow || empty($firstRow[7])) {
        fclose($handle);
        echo json_encode(['success' => false, 'message' => 'Exam Name is missing in the first data row (Column H)']);
        exit;
    }

    $examName = trim($firstRow[7]);

    // Validate exam name (alphanumeric, spaces, and basic punctuation only)
    if (!preg_match('/^[a-zA-Z0-9\s\-_]+$/', $examName)) {
        fclose($handle);
        echo json_encode(['success' => false, 'message' => 'Exam Name contains invalid characters. Use only letters, numbers, spaces, hyphens, and underscores.']);
        exit;
    }

    // Count questions
    $questionCount = 1; // First row already read
    while (($data = fgetcsv($handle)) !== FALSE) {
        if (!empty($data[0])) {
            $questionCount++;
        }
    }
    fclose($handle);

    // Create exams directory if it doesn't exist
    $examsDir = 'exams';
    if (!file_exists($examsDir)) {
        mkdir($examsDir, 0755, true);
    }

    // Generate safe filename
    $safeExamName = preg_replace('/[^a-zA-Z0-9\-_]/', '_', $examName);
    $targetFile = $examsDir . '/' . $safeExamName . '.csv';

    // Move uploaded file
    if (move_uploaded_file($uploadedFile['tmp_name'], $targetFile)) {
        echo json_encode([
            'success' => true,
            'message' => 'Questions uploaded successfully',
            'exam_name' => $examName,
            'question_count' => $questionCount,
            'file_path' => $targetFile
        ]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to save the file']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Could not read the CSV file']);
}
?>
