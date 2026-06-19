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
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
    exit;
}

// Check if it's new dynamic config format
if (isset($_POST['config'])) {
    // New format: dynamic sections
    $config = json_decode($_POST['config'], true);

    if (!$config || !isset($config['sections'])) {
        echo json_encode(['success' => false, 'message' => 'Invalid configuration data']);
        exit;
    }

    $sections = $config['sections'];
    $sectionCount = $config['sectionCount'];

    // Verify all section files exist
    foreach ($sections as $sectionKey => $section) {
        $sourceFile = 'exams/' . basename($section['filename']);
        if (!file_exists($sourceFile)) {
            echo json_encode(['success' => false, 'message' => "File not found for {$section['examName']}"]);
            exit;
        }
    }

    // Save configuration to JSON file
    $configFile = 'exam_config.json';
    $configToSave = [
        'type' => $config['type'],
        'sectionCount' => $sectionCount
    ];

    // Add all sections to config
    foreach ($sections as $sectionKey => $section) {
        $configToSave[$sectionKey] = $section;
    }

    if (file_put_contents($configFile, json_encode($configToSave, JSON_PRETTY_PRINT))) {
        // Copy first section to active exam file
        $firstSection = $sections['section1'];
        $firstSourceFile = 'exams/' . basename($firstSection['filename']);
        copy($firstSourceFile, 'QuestionsWithAnswers_MCQ_Final.csv');

        $message = $sectionCount === 1
            ? 'Exam activated successfully'
            : "Multi-section exam with {$sectionCount} sections activated successfully";

        echo json_encode(['success' => true, 'message' => $message]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to save exam configuration']);
    }

} elseif (isset($_POST['sections'])) {
    // Old format (backward compatibility): fixed 2 sections
    $sectionsData = json_decode($_POST['sections'], true);

    if (!$sectionsData || !isset($sectionsData['section1']) || !isset($sectionsData['section2'])) {
        echo json_encode(['success' => false, 'message' => 'Invalid sections data']);
        exit;
    }

    $section1 = $sectionsData['section1'];
    $section2 = $sectionsData['section2'];

    // Verify both source files exist
    $sourceFile1 = 'exams/' . basename($section1['filename']);
    $sourceFile2 = 'exams/' . basename($section2['filename']);

    if (!file_exists($sourceFile1) || !file_exists($sourceFile2)) {
        echo json_encode(['success' => false, 'message' => 'One or more exam files not found']);
        exit;
    }

    // Save multi-section configuration to JSON file
    $configFile = 'exam_config.json';
    $config = [
        'type' => 'multi-section',
        'sectionCount' => 2,
        'section1' => $section1,
        'section2' => $section2
    ];

    if (file_put_contents($configFile, json_encode($config, JSON_PRETTY_PRINT))) {
        // Copy section 1 to active exam file (to start with section 1)
        copy($sourceFile1, 'QuestionsWithAnswers_MCQ_Final.csv');
        echo json_encode(['success' => true, 'message' => 'Multi-section exam activated successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to save exam configuration']);
    }

} elseif (isset($_POST['filename'])) {
    // Single exam (backward compatibility)
    $filename = $_POST['filename'];
    $mode = $_POST['mode'] ?? 'random';
    $sourceFile = 'exams/' . basename($filename);
    $targetFile = 'QuestionsWithAnswers_MCQ_Final.csv';
    $modeFile = 'exam_mode.txt';

    if (!file_exists($sourceFile)) {
        echo json_encode(['success' => false, 'message' => 'Source exam file not found']);
        exit;
    }

    if (copy($sourceFile, $targetFile)) {
        file_put_contents($modeFile, $mode);

        // Save single exam config
        $configFile = 'exam_config.json';
        $config = [
            'type' => 'single',
            'filename' => $filename,
            'mode' => $mode
        ];
        file_put_contents($configFile, json_encode($config, JSON_PRETTY_PRINT));

        echo json_encode(['success' => true, 'message' => 'Active exam updated successfully', 'mode' => $mode]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to set active exam']);
    }
} else {
    echo json_encode(['success' => false, 'message' => 'Missing required parameters']);
}
?>
