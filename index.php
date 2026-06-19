<?php
session_start();
require_once 'db_config.php';

// Load exam configuration
$configFile = 'exam_config.json';
$examConfig = null;
if (file_exists($configFile)) {
    $examConfig = json_decode(file_get_contents($configFile), true);
}

// If student info is not set, it means a new exam session should start.
// We clear any previous session data to ensure a clean slate.
if (!isset($_SESSION['student_name'])) {
    session_destroy();
    session_start(); // Start a new session
}

// Initialize current section if multi-section exam
if (!isset($_SESSION['current_section']) && $examConfig && $examConfig['type'] === 'multi-section') {
    $_SESSION['current_section'] = 1;
    for ($s = 1; $s <= ($examConfig['sectionCount'] ?? 2); $s++) {
        $_SESSION['section' . $s . '_complete'] = false;
    }
    // Re-copy section 1's file so each new student always starts fresh from section 1
    // This logic is now handled when determining the CSV file to use.
}

// Read questions from CSV
if (!isset($_SESSION['questions_loaded'])) {
    $allQuestions = [];
    $numQuestionsToShow = 20;
    $passPercentage = 50;
    $examName = 'General Exam';
    $csvFile = "QuestionsWithAnswers_MCQ_Final.csv"; // Default fallback

    // Determine which CSV to load based on the exam configuration
    if ($examConfig) {
        $currentSection = $_SESSION['current_section'] ?? 1;
        $sectionKey = 'section' . $currentSection;

        if (isset($examConfig[$sectionKey]['filename'])) {
            $csvFile = 'exams/' . basename($examConfig[$sectionKey]['filename']);
        } elseif (isset($examConfig['filename'])) { // For single exam type
            $csvFile = 'exams/' . basename($examConfig['filename']);
        }
    }

    // Ensure the determined CSV file exists
    if (!file_exists($csvFile)) {
        ?>
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0">
            <title>No Active Exam - ExamPortal</title>
            <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;600;700&display=swap" rel="stylesheet">
            <style>
                * {
                    margin: 0; padding: 0; box-sizing: border-box;
                    font-family: 'Outfit', sans-serif;
                }
                body {
                    background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                    min-height: 100vh;
                    display: flex;
                    align-items: center;
                    justify-content: center;
                    color: white;
                    text-align: center;
                    padding: 20px;
                }
                .error-card {
                    background: rgba(255, 255, 255, 0.15);
                    backdrop-filter: blur(16px);
                    -webkit-backdrop-filter: blur(16px);
                    border: 1px solid rgba(255, 255, 255, 0.25);
                    border-radius: 24px;
                    padding: 50px 40px;
                    max-width: 500px;
                    box-shadow: 0 20px 40px rgba(0,0,0,0.25);
                    animation: scaleIn 0.5s ease-out;
                }
                @keyframes scaleIn {
                    from { transform: scale(0.9); opacity: 0; }
                    to { transform: scale(1); opacity: 1; }
                }
                .error-card svg {
                    background: rgba(255, 255, 255, 0.2);
                    padding: 15px;
                    border-radius: 50%;
                    margin-bottom: 25px;
                    box-shadow: 0 8px 16px rgba(0,0,0,0.1);
                }
                h1 { font-size: 2rem; margin-bottom: 15px; font-weight: 700; }
                p { font-size: 1rem; opacity: 0.9; line-height: 1.6; margin-bottom: 35px; }
                .admin-link {
                    display: inline-block;
                    background: white;
                    color: #764ba2;
                    text-decoration: none;
                    font-weight: 700;
                    padding: 14px 32px;
                    border-radius: 12px;
                    transition: all 0.3s;
                    box-shadow: 0 4px 15px rgba(0,0,0,0.15);
                }
                .admin-link:hover {
                    transform: translateY(-2px);
                    box-shadow: 0 6px 20px rgba(255,255,255,0.2);
                }
            </style>
        </head>
        <body>
            <div class="error-card">
                <svg width="40" height="40" viewBox="0 0 24 24" fill="none" stroke="white" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="10"></circle>
                    <line x1="12" y1="8" x2="12" y2="12"></line>
                    <line x1="12" y1="16" x2="12.01" y2="16"></line>
                </svg>
                <h1>No Active Exam</h1>
                <p>There is currently no exam active or scheduled. If you are a candidate, please contact your examination administrator or try again later.</p>
                <a href="admin_login.php" class="admin-link">Administrator Login</a>
            </div>
        </body>
        </html>
        <?php
        exit;
    }

    if (($handle = fopen($csvFile, "r")) !== FALSE) {
        $header = fgetcsv($handle); // Read header row
        $firstDataRow = fgetcsv($handle); // Read first data row to get configuration

        // Get configuration from first data row (columns F, G, and H)
        if (!empty($firstDataRow[5])) {
            $numQuestionsToShow = intval($firstDataRow[5]);
        }
        if (!empty($firstDataRow[6])) {
            $passPercentage = intval($firstDataRow[6]);
        }
        $examName = !empty($firstDataRow[7]) ? trim($firstDataRow[7]) : 'General Exam';

        // Store pass percentage and exam name in session
        $_SESSION['pass_percentage'] = $passPercentage;
        $_SESSION['exam_name'] = $examName;

        // Add first question if valid
        if (!empty($firstDataRow[0]) && !empty($firstDataRow[1])) {
            $allQuestions[] = [
                'question' => trim($firstDataRow[0]),
                'correct_answer' => trim($firstDataRow[1]),
                'options' => [
                    trim($firstDataRow[1]), // Column B - Correct answer
                    trim($firstDataRow[2]), // Column C - Wrong option 1
                    trim($firstDataRow[3]), // Column D - Wrong option 2
                    trim($firstDataRow[4])  // Column E - Wrong option 3
                ]
            ];
        }

        // Read remaining questions
        while (($data = fgetcsv($handle)) !== FALSE) {
            if (!empty($data[0]) && !empty($data[1])) {
                $allQuestions[] = [
                    'question' => trim($data[0]),      // Column A
                    'correct_answer' => trim($data[1]), // Column B
                    'options' => [
                        trim($data[1]), // Column B - Correct answer
                        trim($data[2]), // Column C - Wrong option 1
                        trim($data[3]), // Column D - Wrong option 2
                        trim($data[4])  // Column E - Wrong option 3
                    ]
                ];
            }
        }
        fclose($handle);
    }

    if (empty($allQuestions)) {
        die("Error: No questions found in CSV file.");
    }

    // Remove duplicate questions based on question text
    $uniqueQuestions = [];
    $seenQuestions = [];
    foreach ($allQuestions as $q) {
        $questionText = strtolower(trim($q['question']));
        if (!in_array($questionText, $seenQuestions)) {
            $uniqueQuestions[] = $q;
            $seenQuestions[] = $questionText;
        }
    }
    $allQuestions = $uniqueQuestions;

    // Determine question mode based on exam configuration
    $examMode = 'random'; // default

    if ($examConfig && $examConfig['type'] === 'multi-section') {
        // Multi-section exam: use section-specific mode
        $currentSection = $_SESSION['current_section'] ?? 1;
        $sectionKey = 'section' . $currentSection;
        $examMode = $examConfig[$sectionKey]['mode'] ?? 'random';
    } elseif ($examConfig) { // Single exam or legacy
        $examMode = $examConfig['mode'] ?? 'random';
    }

    // Select questions based on mode
    if ($examMode === 'all') {
        // Show all questions
        $selectedQuestions = $allQuestions;
    } else {
        // Randomly select questions based on CSV setting
        shuffle($allQuestions);
        $numToSelect = min($numQuestionsToShow, count($allQuestions));
        $selectedQuestions = array_slice($allQuestions, 0, $numToSelect);
    }

    // Re-index questions starting from 1
    $questions = [];
    $questionNumber = 1;
    foreach ($selectedQuestions as $q) {
        $questions[$questionNumber] = $q;
        $questionNumber++;
    }

    // Store in session
    $_SESSION['questions'] = $questions;
    $_SESSION['correct_answers'] = array_column($questions, 'correct_answer');
    $_SESSION['total_questions'] = count($questions);
    $_SESSION['questions_loaded'] = true;

    // Generate randomized options for each question
    $questionsWithOptions = [];

    foreach ($questions as $num => $q) {
        // Shuffle the options to randomize their order
        $allOptions = $q['options'];
        shuffle($allOptions);

        $questionsWithOptions[$num] = [
            'question' => $q['question'],
            'options' => $allOptions
        ];
    }

    $_SESSION['questions_with_options'] = $questionsWithOptions;
} else {
    $questions = $_SESSION['questions'];
    $questionsWithOptions = $_SESSION['questions_with_options'];
}

// Initialize user answers if not exists
if (!isset($_SESSION['user_answers'])) {
    $_SESSION['user_answers'] = [];
}

$totalQuestions = $_SESSION['total_questions'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=no">
    <title><?php echo htmlspecialchars($_SESSION['exam_name'] ?? 'MCQ Exam'); ?> - Online Exam Portal</title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .container {
            max-width: 800px;
            width: 100%;
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            overflow: hidden;
        }

        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 30px;
            text-align: center;
        }

        .header h1 {
            font-size: 2.5em;
            margin-bottom: 10px;
        }

        .header p {
            font-size: 1.1em;
            opacity: 0.9;
        }

        .content {
            padding: 40px;
        }

        /* Student Info Form */
        .student-info-form {
            display: block;
        }

        .student-info-form.hidden {
            display: none;
        }

        .form-group {
            margin-bottom: 25px;
        }

        .form-group label {
            display: block;
            font-weight: 600;
            color: #2d3748;
            margin-bottom: 10px;
            font-size: 1.1em;
        }

        .form-group input {
            width: 100%;
            padding: 15px;
            border: 2px solid #e9ecef;
            border-radius: 10px;
            font-size: 1em;
            transition: border-color 0.3s;
        }

        .form-group input:focus {
            outline: none;
            border-color: #667eea;
        }

        /* Exam Section */
        .exam-section {
            display: none;
        }

        .exam-section.active {
            display: block;
        }

        .progress-bar {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 10px;
            margin-bottom: 30px;
        }

        .progress-info {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }

        .question-counter {
            font-weight: 600;
            color: #667eea;
            font-size: 1.2em;
        }

        .progress-track {
            width: 100%;
            height: 10px;
            background: #e9ecef;
            border-radius: 5px;
            overflow: hidden;
        }

        .progress-fill {
            height: 100%;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            transition: width 0.3s;
        }

        .question-card {
            background: #f8f9fa;
            border-left: 4px solid #667eea;
            padding: 30px;
            border-radius: 10px;
            margin-bottom: 30px;
            min-height: 300px;
        }

        .question-text {
            font-size: 1.3em;
            font-weight: 600;
            color: #2d3748;
            margin-bottom: 30px;
            line-height: 1.6;
        }

        .options {
            display: grid;
            gap: 15px;
        }

        .option {
            display: flex;
            align-items: center;
            background: white;
            padding: 18px 20px;
            border-radius: 10px;
            border: 2px solid #e9ecef;
            cursor: pointer;
            transition: all 0.3s;
        }

        .option:hover {
            border-color: #667eea;
            background: #f7fafc;
            transform: translateX(5px);
        }

        .option input[type="radio"] {
            width: 22px;
            height: 22px;
            margin-right: 15px;
            cursor: pointer;
            accent-color: #667eea;
        }

        .option label {
            cursor: pointer;
            flex: 1;
            font-size: 1.1em;
            color: #4a5568;
        }

        .option:has(input:checked) {
            border-color: #667eea;
            background: #eef2ff;
        }

        .navigation-buttons {
            display: flex;
            justify-content: space-between;
            gap: 15px;
            margin-top: 30px;
        }

        .btn {
            padding: 15px 35px;
            border: none;
            border-radius: 50px;
            font-size: 1.1em;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
        }

        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            flex: 1;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px rgba(102, 126, 234, 0.4);
        }

        .btn-secondary {
            background: #e9ecef;
            color: #4a5568;
        }

        .btn-secondary:hover {
            background: #cbd5e0;
        }

        .btn-success {
            background: linear-gradient(135deg, #28a745 0%, #20c997 100%);
            color: white;
        }

        .btn-success:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px rgba(40, 167, 69, 0.4);
        }

        .btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .answered-indicator {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            margin-top: 15px;
        }

        .answer-dot {
            width: 12px;
            height: 12px;
            border-radius: 50%;
            background: #e9ecef;
        }

        .answer-dot.answered {
            background: #28a745;
        }

        .answer-dot.current {
            border: 2px solid #667eea;
            width: 16px;
            height: 16px;
        }

        /* Warning indicator */
        .warning-indicator {
            background: #fff3cd;
            border-left: 4px solid #ffc107;
            padding: 15px 20px;
            border-radius: 8px;
            margin-bottom: 20px;
            display: none;
        }

        .warning-indicator.show {
            display: block;
        }

        .warning-indicator .warning-title {
            font-weight: 700;
            color: #856404;
            margin-bottom: 5px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .warning-indicator .warning-text {
            color: #856404;
            font-size: 0.95em;
        }

        .violation-count {
            background: #dc3545;
            color: white;
            padding: 3px 10px;
            border-radius: 12px;
            font-size: 0.9em;
            font-weight: 600;
        }

        /* Fullscreen indicator */
        .fullscreen-indicator {
            position: fixed;
            top: 10px;
            right: 10px;
            background: rgba(102, 126, 234, 0.9);
            color: white;
            padding: 8px 15px;
            border-radius: 20px;
            font-size: 0.85em;
            font-weight: 600;
            z-index: 1000;
            display: none;
        }

        .fullscreen-indicator.active {
            display: block;
        }

        /* Fullscreen warning banner */
        .fullscreen-warning {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.95);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 10001; /* Higher than instructions */
        }

        .fullscreen-warning.show {
            display: flex;
        }

        .fullscreen-warning-content {
            background: white;
            padding: 40px;
            border-radius: 15px;
            max-width: 600px;
            text-align: center;
            box-shadow: 0 10px 50px rgba(0, 0, 0, 0.5);
            color: #2d3748;
        }

        .fullscreen-warning-content h2 {
            color: #dc3545;
            margin-bottom: 25px;
            font-size: 1.8em;
        }

        .fullscreen-warning-content p {
            font-size: 1.1em;
            line-height: 1.6;
            margin-bottom: 20px;
        }
        
        .fullscreen-warning-content button {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            padding: 15px 50px;
            border-radius: 50px;
            font-size: 1.2em;
            font-weight: 600;
            cursor: pointer;
            margin-top: 20px;
            transition: transform 0.3s;
        }
        
        .fullscreen-warning-content button:hover {
            transform: translateY(-2px);
        }

        /* Instructions overlay */
        .instructions-overlay {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.95);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 10000;
        }

        .instructions-overlay.show {
            display: flex;
        }

        .instructions-content {
            background: white;
            padding: 40px;
            border-radius: 15px;
            max-width: 600px;
            text-align: center;
            box-shadow: 0 10px 50px rgba(0, 0, 0, 0.5);
        }

        .instructions-content h2 {
            color: #667eea;
            margin-bottom: 25px;
            font-size: 1.8em;
        }

        .instructions-list {
            text-align: left;
            margin: 25px 0;
            padding: 0 20px;
        }

        .instructions-list li {
            margin: 15px 0;
            font-size: 1.1em;
            line-height: 1.6;
            color: #2d3748;
        }

        .instructions-list li strong {
            color: #dc3545;
        }

        .start-exam-btn {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            padding: 15px 50px;
            border-radius: 50px;
            font-size: 1.2em;
            font-weight: 600;
            cursor: pointer;
            margin-top: 20px;
            transition: transform 0.3s;
        }

        .start-exam-btn:hover {
            transform: translateY(-2px);
        }

        /* ── Custom Modal Popup ─────────────────────────────────────── */
        #customModalOverlay {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0,0,0,.55);
            z-index: 99999;
            align-items: center;
            justify-content: center;
        }
        #customModalOverlay.show { display: flex; }
        #customModalBox {
            background: #fff;
            border-radius: 16px;
            padding: 36px 32px 28px;
            max-width: 420px;
            width: 90%;
            box-shadow: 0 20px 60px rgba(0,0,0,.35);
            animation: modalPop .18s ease-out;
            text-align: center;
        }
        @keyframes modalPop {
            from { transform: scale(.88); opacity: 0; }
            to   { transform: scale(1);  opacity: 1; }
        }
        #customModalIcon { font-size: 2.4em; margin-bottom: 10px; }
        #customModalTitle {
            font-size: 1.25em;
            font-weight: 700;
            color: #2d3748;
            margin-bottom: 10px;
        }
        #customModalMessage {
            font-size: 1em;
            color: #555;
            line-height: 1.6;
            margin-bottom: 24px;
            white-space: pre-line;
        }
        .modal-btn-row { display: flex; gap: 12px; justify-content: center; }
        .modal-btn {
            padding: 11px 32px;
            border: none;
            border-radius: 50px;
            font-size: 1em;
            font-weight: 600;
            cursor: pointer;
            transition: transform .15s, box-shadow .15s;
        }
        .modal-btn:hover { transform: translateY(-2px); box-shadow: 0 6px 18px rgba(0,0,0,.15); }
        .modal-btn-ok  { background: linear-gradient(135deg,#667eea,#764ba2); color: #fff; }
        .modal-btn-cancel { background: #e2e8f0; color: #4a5568; }
        .modal-btn-danger  { background: linear-gradient(135deg,#e53e3e,#c53030); color: #fff; }
        
        .admin-login-btn {
            position: absolute;
            top: 20px;
            right: 20px;
            background: rgba(255, 255, 255, 0.15);
            color: white;
            border-radius: 50%;
            width: 48px;
            height: 48px;
            display: flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
            transition: all 0.3s ease;
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
            border: 1px solid rgba(255, 255, 255, 0.25);
            box-shadow: 0 8px 32px rgba(0, 0, 0, 0.15);
            z-index: 1000;
        }
        .admin-login-btn:hover {
            background: white;
            color: #764ba2;
            transform: scale(1.1) rotate(15deg);
            box-shadow: 0 8px 32px rgba(255, 255, 255, 0.2);
        }
    </style>
</head>
<body>
    <!-- Floating Admin Login Icon -->
    <a href="admin_login.php" class="admin-login-btn" title="Admin Control Panel">
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
            <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
        </svg>
    </a>
    <!-- Custom Modal -->
    <div id="customModalOverlay">
        <div id="customModalBox">
            <div id="customModalIcon"></div>
            <div id="customModalTitle"></div>
            <div id="customModalMessage"></div>
            <div class="modal-btn-row">
                <button id="customModalOK"     class="modal-btn modal-btn-ok">OK</button>
                <button id="customModalCancel" class="modal-btn modal-btn-cancel" style="display:none">Cancel</button>
            </div>
        </div>
    </div>
    <div class="container">
        <div class="header">
            <h1>
                <?php
                $displayTitle = htmlspecialchars($_SESSION['exam_name'] ?? 'MCQ Exam');
                if ($examConfig && $examConfig['type'] === 'multi-section' && isset($_SESSION['current_section'])) {
                    $displayTitle .= ' - Section ' . $_SESSION['current_section'];
                }
                echo $displayTitle;
                ?>
            </h1>
            <p>Welcome to the Online Examination Portal</p>
        </div>

        <div class="content">
            <!-- Student Info Form -->
            <div id="studentInfoForm" class="student-info-form">
                <h2 style="margin-bottom: 30px; color: #2d3748;">Enter Your Details</h2>
                <form id="infoForm" onsubmit="return false;">
                    <div class="form-group"> 
                        <label for="studentName">Full Name *</label>
                        <input type="text" id="studentName" name="studentName" required placeholder="Enter your full name">
                    </div>
                    <div class="form-group">
                        <label for="studentEmail">Email Address *</label>
                        <input type="email" id="studentEmail" name="studentEmail" required placeholder="Enter your email address">
                    </div>
                    <button type="submit" class="btn btn-primary" style="width: 100%;" onclick="startExamWithFullscreen()">Start Exam</button>
                </form>
            </div>

            <!-- Instructions Overlay -->
            <div id="instructionsOverlay" class="instructions-overlay">
                <div class="instructions-content">
                    <h2>⚠️ IMPORTANT: Exam Rules</h2>
                    <ul class="instructions-list">
                        <li>✓ Exam is now in <strong>fullscreen mode</strong></li>
                        <li>✓ <strong style="color: #dc3545;">Tab switching = IMMEDIATE TERMINATION</strong></li>
                        <li>✓ <strong style="color: #dc3545;">Window switching = IMMEDIATE TERMINATION</strong></li>
                        <li>✓ <strong style="color: #dc3545;">Alt+Tab = IMMEDIATE TERMINATION</strong></li>
                        <li>✓ Exiting fullscreen will force you back</li>
                        <li>✓ <strong style="color: #dc3545;">No warnings will be given - exam ends instantly</strong></li>
                    </ul>
                    <p style="font-size: 1.2em; color: #dc3545; margin: 20px 0; font-weight: 700;">
                        Do NOT switch tabs or windows during the exam!
                    </p>
                    <button class="start-exam-btn" onclick="closeInstructions()">I Understand - Start Exam</button>
                </div>
            </div>

            <!-- Exam Section -->
            <div id="examSection" class="exam-section">
                <!-- Fullscreen indicator -->
                <div id="fullscreenIndicator" class="fullscreen-indicator">
                    🔒 Fullscreen Mode Active
                </div>

                <!-- Warning indicator -->
                <div id="warningIndicator" class="warning-indicator">
                    <div class="warning-title">
                        ⚠️ EXAM TERMINATION IN PROGRESS
                        <span id="violationCount" class="violation-count">0</span>
                    </div>
                    <div class="warning-text">
                        Tab/window switching detected! Your exam is being terminated...
                    </div>
                </div>

                <div class="progress-bar">
                    <div class="progress-info">
                        <span class="question-counter">Question <span id="currentQ">1</span> of <?php echo $totalQuestions; ?></span>
                        <span id="answeredCount" style="color: #28a745; font-weight: 600;">0 Answered</span>
                    </div>
                    <div class="progress-track">
                        <div id="progressFill" class="progress-fill" style="width: 5%;"></div>
                    </div>
                    <div class="answered-indicator" id="answerDots"></div>
                </div>

                <div id="questionContainer" class="question-card">
                    <!-- Questions will be loaded here via JavaScript -->
                </div>

                <div class="navigation-buttons">
                    <button type="button" id="prevBtn" class="btn btn-secondary" onclick="previousQuestion()">Previous</button>
                    <button type="button" id="nextBtn" class="btn btn-primary" onclick="nextQuestion()">Next</button>
                    <button type="button" id="submitBtn" class="btn btn-success" onclick="submitExam()" style="display: none;">Submit Exam</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        var questions = <?php echo json_encode($questionsWithOptions); ?>;
        var totalQuestions = <?php echo $totalQuestions; ?>;
        var currentQuestion = 1;
        var userAnswers = <?php echo json_encode($_SESSION['user_answers'] ?? []); ?>;
        var studentName = <?php echo json_encode($_SESSION['student_name'] ?? ''); ?>;
        var studentEmail = <?php echo json_encode($_SESSION['student_email'] ?? ''); ?>;
        var examStarted = false;

        // On page load, determine the initial view
        document.addEventListener('DOMContentLoaded', function() {
            if (studentName && studentEmail) {
                // If student info is already in the session, go straight to the exam
                startExamInterface();
            }
        });

        // ── Custom modal helpers (replace alert / confirm) ───────────
        function showAlert(icon, title, message, onClose) {
            const ov = document.getElementById('customModalOverlay');
            document.getElementById('customModalIcon').textContent    = icon  || '';
            document.getElementById('customModalTitle').textContent   = title || '';
            document.getElementById('customModalMessage').textContent = message;
            const ok  = document.getElementById('customModalOK');
            const can = document.getElementById('customModalCancel');
            ok.className  = 'modal-btn modal-btn-ok';
            ok.textContent = 'OK';
            can.style.display = 'none';
            ok.onclick = () => { ov.classList.remove('show'); if (onClose) onClose(); };
            ov.classList.add('show');
        }
        function showWarning(message, onClose) {
            showAlert('⚠️', 'Warning', message, onClose);
        }
        function showTerminate(message, onDismiss) {
            const ov = document.getElementById('customModalOverlay');
            document.getElementById('customModalIcon').textContent    = '🚫';
            document.getElementById('customModalTitle').textContent   = 'Exam Terminated';
            document.getElementById('customModalMessage').textContent = message;
            const ok  = document.getElementById('customModalOK');
            const can = document.getElementById('customModalCancel');
            ok.className   = 'modal-btn modal-btn-danger';
            ok.textContent = 'OK';
            can.style.display = 'none';
            ok.onclick = () => { ov.classList.remove('show'); if (onDismiss) onDismiss(); };
            ov.classList.add('show');
        }
        function showConfirm(icon, title, message, okLabel, onOK, onCancel, danger) {
            const ov = document.getElementById('customModalOverlay');
            document.getElementById('customModalIcon').textContent    = icon  || '';
            document.getElementById('customModalTitle').textContent   = title || '';
            document.getElementById('customModalMessage').textContent = message;
            const ok  = document.getElementById('customModalOK');
            const can = document.getElementById('customModalCancel');
            ok.className   = 'modal-btn ' + (danger ? 'modal-btn-danger' : 'modal-btn-ok');
            ok.textContent = okLabel || 'OK';
            can.textContent = 'Cancel';
            can.style.display = '';
            ok.onclick  = () => { ov.classList.remove('show'); if (onOK) onOK(); };
            can.onclick = () => { ov.classList.remove('show'); if (onCancel) onCancel(); };
            ov.classList.add('show');
        }

        var terminationInProgress = false; // Flag to prevent multiple termination attempts

        // Enter fullscreen mode
        function enterFullscreen() {
            const elem = document.documentElement;

            // Check if already in fullscreen
            if (document.fullscreenElement || document.webkitFullscreenElement || document.msFullscreenElement) {
                console.log('Already in fullscreen mode');
                return Promise.resolve();
            }

            console.log('Attempting to enter fullscreen mode...');

            if (elem.requestFullscreen) {
                return elem.requestFullscreen()
                    .then(() => {
                        console.log('Successfully entered fullscreen mode');
                    })
                    .catch(err => {
                        console.error('Fullscreen request failed:', err);
                        showAlert('⚠️', 'Fullscreen Required', 'Please allow fullscreen mode to continue the exam.\n\nClick "Start Exam" again and allow fullscreen when prompted.\n\nIf it still fails, manually press F11 to enter fullscreen.');
                        throw err;
                    });
            } else if (elem.webkitRequestFullscreen) { // Safari
                try {
                    elem.webkitRequestFullscreen();
                    console.log('Successfully requested fullscreen (webkit)');
                    return Promise.resolve();
                } catch (err) {
                    console.error('Webkit fullscreen failed:', err);
                    return Promise.reject(err);
                }
            } else if (elem.msRequestFullscreen) { // IE11
                try {
                    elem.msRequestFullscreen();
                    console.log('Successfully requested fullscreen (ms)');
                    return Promise.resolve();
                } catch (err) {
                    console.error('MS fullscreen failed:', err);
                    return Promise.reject(err);
                }
            } else {
                // Fallback for browsers that don't support fullscreen API
                console.error('Fullscreen API not supported');
                showAlert('⚠️', 'Not Supported', 'Your browser does not support automatic fullscreen mode.\n\nPlease press F11 to manually enter fullscreen before continuing.');
                return Promise.reject(new Error('Fullscreen not supported'));
            }
        }

        // Exit fullscreen mode
        function exitFullscreen() {
            if (document.exitFullscreen) {
                document.exitFullscreen();
            } else if (document.webkitExitFullscreen) {
                document.webkitExitFullscreen();
            } else if (document.msExitFullscreen) {
                document.msExitFullscreen();
            }
        }

        // Monitor fullscreen changes
        function handleFullscreenChange() {
            const isFullscreen = document.fullscreenElement || document.webkitFullscreenElement || document.msFullscreenElement;

            if (examStarted && !isFullscreen) {
                if (!terminationInProgress) {
                    terminationInProgress = true;
                    examStarted = false;
                    sessionStorage.removeItem('examInProgress');

                    // Exit fullscreen completely
                    exitFullscreen();

                    // Save violation
                    fetch('save_violation.php', {
                        method: 'POST',
                        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                        body: 'type=fullscreen_exit&count=1&action=terminate'
                    }).catch(err => console.error('Failed to log violation:', err));

                    showTerminate('Fullscreen exit detected.\n\nYour exam has been automatically terminated.', () => {
                        window.location.href = 'index.php?reset=1';
                    });
                }
            }
        }

        // Detect tab switching and visibility changes
        function handleVisibilityChange() {
            if (examStarted && document.hidden && !terminationInProgress) {
                terminationInProgress = true;

                // IMMEDIATELY terminate exam
                examStarted = false;
                sessionStorage.removeItem('examInProgress');

                // Save violation to server (don't wait for response)
                fetch('save_violation.php', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                    body: 'type=tab_switch&count=1&action=terminate'
                }).catch(err => console.error('Failed to log violation:', err));

                // Exit fullscreen
                exitFullscreen();

                // Show termination message and redirect immediately
                showTerminate('Tab switching was detected.\n\nYour exam has been automatically terminated.', () => {
                    window.location.href = 'index.php?reset=1';
                });
            }
        }

        // Prevent back button during exam and redirect to index
        function preventBackButton() {
            window.onpopstate = function() {
                window.history.pushState(null, null, window.location.href);
                if (examStarted) {
                    showConfirm('⚠️', 'Navigation Blocked', 'Back/Forward button is disabled during the exam. Do you want to go to the home page?', 'Go Home', () => {
                        sessionStorage.removeItem('examInProgress');
                        exitFullscreen(); // Exit fullscreen before leaving
                        window.location.href = 'index.php?reset=1';
                    });
                }
            };
        }

        // Ensure global event listeners are not redundantly registered across DOM updates
        if (!window.examListenersAdded) {
            // Handle page refresh - redirect to index
            window.addEventListener('load', function() {

                // Only redirect if exam was in progress AND this is not the initial exam start
                if (sessionStorage.getItem('examInProgress') === 'true' && !isExamStart) {
                    sessionStorage.removeItem('examInProgress');
                    // Redirect to index and reset exam
                    window.location.href = 'index.php?reset=1';
                }
            });

            // Prevent right-click context menu during exam
            document.addEventListener('contextmenu', function(e) {
                if (examStarted) {
                    e.preventDefault();
                    return false;
                }
            });

            // Prevent common keyboard shortcuts during exam and redirect to index
            document.addEventListener('keydown', function(e) {
                if (examStarted) {
                    // Prevent ESC key to exit fullscreen
                    if (e.key === 'Escape') {
                        e.preventDefault();
                        showAlert('⚠️', 'Key Blocked', 'Exiting fullscreen is STRICTLY PROHIBITED during the exam.\n\nYou will remain in fullscreen mode until exam completion.');
                        return false;
                    }
                    // Prevent F11 (fullscreen toggle)
                    if (e.key === 'F11') {
                        e.preventDefault();
                        showAlert('⚠️', 'Key Blocked', 'Fullscreen mode cannot be toggled during the exam.\n\nYou will remain in fullscreen mode until exam completion.');
                        return false;
                    }
                    // Prevent F5, Ctrl+R (refresh) - redirect to index
                    if ((e.key === 'F5') || (e.ctrlKey && e.key === 'r')) {
                        e.preventDefault();
                        showConfirm('⚠️', 'Warning', 'Refresh is disabled during the exam. Do you want to go to the home page?', 'Go Home', () => {
                            sessionStorage.removeItem('examInProgress');
                            exitFullscreen();
                            window.location.href = 'index.php?reset=1';
                        });
                        return false;
                    }
                    // Prevent Ctrl+W (close tab)
                    if (e.ctrlKey && e.key === 'w') {
                        e.preventDefault();
                        showConfirm('⚠️', 'Warning', 'Closing the tab will end your exam. Do you want to go to the home page?', 'Go Home', () => {
                            sessionStorage.removeItem('examInProgress');
                            exitFullscreen();
                            window.location.href = 'index.php?reset=1';
                        });
                        return false;
                    }
                    // Prevent Alt+Left Arrow, Alt+Right Arrow (browser back/forward)
                    if (e.altKey && (e.key === 'ArrowLeft' || e.key === 'ArrowRight')) {
                        e.preventDefault();
                        showConfirm('⚠️', 'Warning', 'Navigation is disabled during the exam. Do you want to go to the home page?', 'Go Home', () => {
                            sessionStorage.removeItem('examInProgress');
                            exitFullscreen();
                            window.location.href = 'index.php?reset=1';
                        });
                        return false;
                    }
                    // Prevent Backspace (browser back)
                    if (e.key === 'Backspace' && e.target.tagName !== 'INPUT' && e.target.tagName !== 'TEXTAREA') {
                        e.preventDefault();
                        showConfirm('⚠️', 'Warning', 'Back navigation is disabled. Do you want to go to the home page?', 'Go Home', () => {
                            sessionStorage.removeItem('examInProgress');
                            exitFullscreen();
                            window.location.href = 'index.php?reset=1';
                        });
                        return false;
                    }
                    // Prevent Alt+Tab hint (can't fully prevent Alt+Tab but can warn)
                    if (e.altKey && e.key === 'Tab') {
                        e.preventDefault();

                        if (!terminationInProgress) {
                            terminationInProgress = true;

                            // IMMEDIATELY terminate exam
                            examStarted = false;
                            sessionStorage.removeItem('examInProgress');

                            // Save violation to server (don't wait for response)
                            fetch('save_violation.php', {
                                method: 'POST',
                                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                                body: 'type=alt_tab&count=1&action=terminate'
                            }).catch(err => console.error('Failed to log violation:', err));

                            // Exit fullscreen
                            exitFullscreen();

                            // Show termination message and redirect immediately
                            showTerminate('Alt+Tab application switching was detected.\n\nYour exam has been automatically terminated.', () => {
                                window.location.href = 'index.php?reset=1';
                            });
                        }

                        return false;
                    }
                }
            });

            // Add event listeners for tab switching and fullscreen monitoring
            document.addEventListener('visibilitychange', function() { window.handleVisibilityChange(); });
            document.addEventListener('fullscreenchange', function() { window.handleFullscreenChange(); });
            document.addEventListener('webkitfullscreenchange', function() { window.handleFullscreenChange(); });
            document.addEventListener('msfullscreenchange', function() { window.handleFullscreenChange(); });

            // Debug: Log fullscreen status changes
            document.addEventListener('fullscreenchange', function() {
                const isFullscreen = document.fullscreenElement || document.webkitFullscreenElement || document.msFullscreenElement;
                console.log('Fullscreen status changed. Currently in fullscreen:', isFullscreen ? 'YES' : 'NO');
            });

            window.examListenersAdded = true;
        }

        // Function to start exam with fullscreen (called on button click)
        function startExamWithFullscreen() {
            const form = document.getElementById('infoForm');
            if (!form.checkValidity()) {
                form.reportValidity();
                return;
            }

            // Check if questions are loaded
            if (!questions || Object.keys(questions).length === 0) {
                showAlert('❌', 'Error', 'Questions not loaded. Please refresh the page and try again.');
                return;
            }

            // Validate form
            const nameInput = document.getElementById('studentName');
            const emailInput = document.getElementById('studentEmail');

            if (!nameInput.value.trim()) {
                showAlert('⚠️', 'Missing Information', 'Please enter your full name.', () => nameInput.focus());
                return;
            }

            if (!emailInput.value.trim()) {
                showAlert('⚠️', 'Missing Information', 'Please enter your email address.', () => emailInput.focus());
                return;
            }

            if (!emailInput.validity.valid) {
                showAlert('⚠️', 'Invalid Email', 'Please enter a valid email address.', () => emailInput.focus());
                return;
            }

            // Store student info
            studentName = nameInput.value.trim();
            studentEmail = emailInput.value.trim();

            console.log('Starting exam with fullscreen for:', studentName);

            // IMPORTANT: Enter fullscreen IMMEDIATELY while we still have user gesture
            // This call must be synchronous (called directly from click handler)
            enterFullscreen().then(function() {
                console.log('Fullscreen activated, starting exam interface...');
                // Continue with exam start
                continueExamStart();
            }).catch(function(err) {
                console.warn('Fullscreen failed, but continuing anyway:', err);
                // Continue even if fullscreen fails (user might need to press F11)
                continueExamStart();
            });
        }

        function continueExamStart() {
            // Save student info to session via AJAX
            fetch('save_student_info.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                credentials: 'same-origin',
                body: `studentName=${encodeURIComponent(studentName)}&studentEmail=${encodeURIComponent(studentEmail)}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    startExamInterface();
                } else {
                    showAlert('❌', 'Error', 'Could not start the exam session. Please try again.');
                    exitFullscreen(); // Exit fullscreen if session setup fails
                }
            })
            .catch(err => {
                showAlert('❌', 'Error', `An error occurred: ${err}. Please try again.`);
                exitFullscreen();
            });
        }

        // Start the exam interface
        function startExamInterface() {
            console.log('Starting exam interface...');

            // Hide form and show exam
            document.getElementById('studentInfoForm').classList.add('hidden');
            document.getElementById('examSection').classList.add('active');

            // IMPORTANT: Set examStarted BEFORE showing instructions
            // so fullscreen monitoring is active
            examStarted = true;
            preventBackButton();
            sessionStorage.setItem('examInProgress', 'true');

            console.log('Exam started flag set to true, monitoring enabled');

            initializeExam();

            // Show instructions overlay after fullscreen has stabilized
            // Using overlay instead of alert to prevent fullscreen from exiting
            setTimeout(function() {
                console.log('Showing instructions overlay...');
                document.getElementById('instructionsOverlay').classList.add('show');

                // Double-check fullscreen status
                const isFullscreen = document.fullscreenElement || document.webkitFullscreenElement || document.msFullscreenElement;
                if (!isFullscreen) {
                    console.warn('WARNING: Not in fullscreen when showing instructions!');
                } else {
                    console.log('Confirmed: In fullscreen mode');
                }
            }, 500);
        }

        // Close instructions and begin exam
        function closeInstructions() {
            console.log('Closing instructions overlay...');
            document.getElementById('instructionsOverlay').classList.remove('show');

            // Make sure we're in fullscreen (this is a user gesture, so fullscreen will work)
            const isFullscreen = document.fullscreenElement || document.webkitFullscreenElement || document.msFullscreenElement;

            if (!isFullscreen) {
                console.log('Not in fullscreen, attempting to enter...');
                enterFullscreen().catch(err => {
                    console.error('Failed to enter fullscreen on instruction close:', err);
                });
            } else {
                console.log('Already in fullscreen mode');
            }
        }

        function initializeExam() {
            createAnswerDots();
            loadQuestion(currentQuestion);

            // Show fullscreen indicator
            setTimeout(function() {
                const fullscreenIndicator = document.getElementById('fullscreenIndicator');
                if (fullscreenIndicator) {
                    fullscreenIndicator.classList.add('active');
                }
            }, 1000);
        }

        function createAnswerDots() {
            const dotsContainer = document.getElementById('answerDots');
            dotsContainer.innerHTML = '';
            for (let i = 1; i <= totalQuestions; i++) {
                const dot = document.createElement('div');
                dot.className = 'answer-dot';
                dot.id = `dot-${i}`;
                dot.title = `Question ${i}`;
                dotsContainer.appendChild(dot);
            }
        }

        function loadQuestion(questionNum) {
            const q = questions[questionNum];
            let html = `
                <div class="question-text">${questionNum}. ${q.question}</div>
                <div class="options">
            `;

            q.options.forEach((option, index) => {
                const checked = userAnswers[questionNum] === option ? 'checked' : '';
                html += `
                    <div class="option" onclick="selectOption(${questionNum}, ${index})">
                        <input type="radio"
                               name="q${questionNum}"
                               value="${option}"
                               id="q${questionNum}_opt${index}"
                               ${checked}
                               onchange="saveAnswer(${questionNum}, this.value)">
                        <label for="q${questionNum}_opt${index}">${option}</label>
                    </div>
                `;
            });

            html += '</div>';
            document.getElementById('questionContainer').innerHTML = html;

            updateUI();
        }

        function selectOption(questionNum, optionIndex) {
            const radio = document.getElementById(`q${questionNum}_opt${optionIndex}`);
            if (radio) {
                radio.checked = true;
                radio.dispatchEvent(new Event('change'));
            }
        }

        function saveAnswer(questionNum, answer) {
            userAnswers[questionNum] = answer;
            updateAnswerDots();
            updateAnsweredCount();

            // Save to session via AJAX
            fetch('save_answer.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: `questionNum=${questionNum}&answer=${encodeURIComponent(answer)}`
            });
        }

        function updateUI() {
            document.getElementById('currentQ').textContent = currentQuestion;

            // Update progress bar
            const progress = (currentQuestion / totalQuestions) * 100;
            document.getElementById('progressFill').style.width = progress + '%';

            // Update buttons
            document.getElementById('prevBtn').disabled = currentQuestion === 1;

            if (currentQuestion === totalQuestions) {
                document.getElementById('nextBtn').style.display = 'none';
                document.getElementById('submitBtn').style.display = 'block';
            } else {
                document.getElementById('nextBtn').style.display = 'block';
                document.getElementById('submitBtn').style.display = 'none';
            }

            updateAnswerDots();
            updateAnsweredCount();
        }

        function updateAnswerDots() {
            for (let i = 1; i <= totalQuestions; i++) {
                const dot = document.getElementById(`dot-${i}`);
                dot.className = 'answer-dot';

                if (userAnswers[i]) {
                    dot.classList.add('answered');
                }
                if (i === currentQuestion) {
                    dot.classList.add('current');
                }
            }
        }

        function updateAnsweredCount() {
            const answeredCount = Object.keys(userAnswers).length;
            document.getElementById('answeredCount').textContent = `${answeredCount} Answered`;
        }

        function nextQuestion() {
            if (currentQuestion < totalQuestions) {
                currentQuestion++;
                loadQuestion(currentQuestion);
            }
        }

        function previousQuestion() {
            if (currentQuestion > 1) {
                currentQuestion--;
                loadQuestion(currentQuestion);
            }
        }

        function submitExam() {
            const answeredCount = Object.keys(userAnswers).length;

            if (answeredCount < totalQuestions) {
                const unanswered = totalQuestions - answeredCount;
                showConfirm('⚠️', 'Unanswered Questions', `You have ${unanswered} unanswered question(s). Are you sure you want to submit?`, 'Submit', proceedWithSubmit, null, true);
                return;
            }

            showConfirm('❓', 'Submit Exam', 'Are you sure you want to submit your exam? You cannot change your answers after submission.', 'Submit', proceedWithSubmit);
        }

        function proceedWithSubmit() {
            // Disable exam protection when submitting
            examStarted = false;
            sessionStorage.removeItem('examInProgress');

            const formData = new FormData();

            for (let i = 1; i <= totalQuestions; i++) {
                formData.append(`q${i}`, userAnswers[i] || '');
            }

            const btn = document.getElementById('submitBtn');
            btn.disabled = true;
            btn.textContent = 'Submitting...';

            fetch('process_exam.php', {
                method: 'POST',
                body: formData,
                credentials: 'same-origin',
                redirect: 'follow'
            })
            .then(response => {
                if (response.url.includes('show_results=1')) {
                    exitFullscreen();
                    window.location.href = response.url;
                    return null;
                } else {
                    // Update browser URL to new section so the page load event doesn't reset the exam
                    window.history.pushState(null, null, response.url);
                    return response.text();
                }
            })
            .then(html => {
                if (html) {
                    const parser = new DOMParser();
                    const doc = parser.parseFromString(html, 'text/html');
                    
                    // Replace container content instead of document.write to keep fullscreen intact
                    const newContainer = doc.querySelector('.container');
                    if (newContainer) {
                        document.querySelector('.container').innerHTML = newContainer.innerHTML;
                    }
                    
                    document.title = doc.title;
                    
                    // Execute new scripts to initialize the next section
                    const scripts = doc.querySelectorAll('script');
                    scripts.forEach(script => {
                        const newScript = document.createElement('script');
                        if (script.src) newScript.src = script.src;
                        else newScript.textContent = script.textContent;
                        document.body.appendChild(newScript);
                    });
                }
            })
            .catch(err => {
                console.error(err);
                showAlert('❌', 'Error', 'Submission failed. Please try again.');
                const submitBtn = document.getElementById('submitBtn');
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Submit Exam';
                }
            });
        }
    </script>
</body>
</html>
