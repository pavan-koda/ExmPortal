<?php
session_start();

// Check if displaying results from session (after redirect)
if (isset($_GET['show_results']) && isset($_SESSION['exam_results'])) {
    $results = $_SESSION['exam_results'];
    $score = $results['score'];
    $totalQuestions = $results['total_questions'];
    $percentage = $results['percentage'];
    $studentName = $results['student_name'];
    $studentEmail = $results['student_email'];
    $passPercentage = $results['pass_percentage'];
    $resultsSaved = $results['results_saved'];
    $saveError = $results['save_error'] ?? '';

    // Clear the results from session after retrieving
    unset($_SESSION['exam_results']);

    // Skip to displaying results
    goto display_results;
}

// Check if form was submitted
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: index.php');
    exit;
}

// Get correct answers from session
$correctAnswers = $_SESSION['correct_answers'] ?? [];
$totalQuestions = $_SESSION['total_questions'] ?? 0;

if (empty($correctAnswers)) {
    // Clear session and redirect to index
    session_destroy();
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Session Expired</title>
        <style>
            body {
                font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                min-height: 100vh;
                display: flex;
                align-items: center;
                justify-content: center;
                padding: 20px;
            }
            .error-container {
                max-width: 500px;
                background: white;
                border-radius: 20px;
                padding: 40px;
                text-align: center;
                box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            }
            .error-container h2 {
                color: #dc3545;
                margin-bottom: 20px;
                font-size: 2em;
            }
            .error-container p {
                color: #6c757d;
                margin-bottom: 30px;
                font-size: 1.1em;
                line-height: 1.6;
            }
            .btn {
                display: inline-block;
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
                color: white;
                text-decoration: none;
                padding: 15px 40px;
                border-radius: 50px;
                font-weight: 600;
                font-size: 1.1em;
                transition: transform 0.2s, box-shadow 0.2s;
            }
            .btn:hover {
                transform: translateY(-2px);
                box-shadow: 0 10px 25px rgba(102, 126, 234, 0.4);
            }
        </style>
    </head>
    <body>
        <div class="error-container">
            <h2>Session Expired</h2>
            <p>Your exam session has expired or no exam data was found. Please start a new exam.</p>
            <a href="index.php" class="btn">Go to Home</a>
        </div>
    </body>
    </html>
    <?php
    exit;
}

// Calculate score — track attempted vs unattempted separately
$score = 0;
$attempted = 0;
$results = [];
$detailedAnswers = [];
$questions = $_SESSION['questions'] ?? [];

for ($i = 1; $i <= $totalQuestions; $i++) {
    $userAnswer   = trim($_POST["q$i"] ?? '');
    $correctAnswer = trim($correctAnswers[$i - 1]);
    $qText = isset($questions[$i]) ? $questions[$i]['question'] : "Question $i";
    $isCorrect = 0;

    if ($userAnswer === '') {
        $results[$i] = 'unattempted';
    } else {
        $attempted++;
        if ($userAnswer === $correctAnswer) {
            $score++;
            $results[$i] = 'correct';
            $isCorrect = 1;
        } else {
            $results[$i] = 'wrong';
        }
    }
    
    $detailedAnswers[$i] = [
        'question_text' => $qText,
        'student_answer' => $userAnswer,
        'correct_answer' => $correctAnswer,
        'is_correct' => $isCorrect
    ];
}
$unattempted = $totalQuestions - $attempted;

$percentage = ($score / $totalQuestions) * 100;

// Get student info from session
$studentName = $_SESSION['student_name'] ?? 'Unknown';
$studentEmail = $_SESSION['student_email'] ?? 'unknown@email.com';

// Get pass percentage and exam name from session
$passPercentage = $_SESSION['pass_percentage'] ?? 50;
$examName = $_SESSION['exam_name'] ?? 'General Exam';

// Check if multi-section exam (must happen before saving)
$configFile = 'exam_config.json';
$isMultiSection = false;
$currentSection = $_SESSION['current_section'] ?? 1;
$totalSections = 1;

if (file_exists($configFile)) {
    $examConfig = json_decode(file_get_contents($configFile), true);
    $isMultiSection = ($examConfig && $examConfig['type'] === 'multi-section');
    $totalSections = $examConfig['sectionCount'] ?? 1;
}

// Attempt ID and start time (generated in index.php when exam begins)
$attemptId = $_SESSION['attempt_id'] ?? null;
$startedAt = $_SESSION['started_at'] ?? date('Y-m-d H:i:s');

require_once 'db_config.php';

// Store section results
if ($isMultiSection && $totalSections > 1) {
    $sectionKey = 'section' . $currentSection . '_results';
    $_SESSION[$sectionKey] = [
        'score'           => $score,
        'total_questions' => $totalQuestions,
        'attempted'       => $attempted,
        'unattempted'     => $unattempted,
        'percentage'      => $percentage,
        'exam_name'       => $examName,
        'pass_percentage' => $passPercentage,
        'detailed_answers'=> $detailedAnswers
    ];

    // Check if there's another section
    if ($currentSection < $totalSections) {
        // Move to next section
        $nextSection = $currentSection + 1;
        $_SESSION['current_section'] = $nextSection;

        // Load next section exam file
        $nextSectionKey = 'section' . $nextSection;
        $nextSectionFile = 'exams/' . basename($examConfig[$nextSectionKey]['filename']);
        if (file_exists($nextSectionFile)) {
            copy($nextSectionFile, 'QuestionsWithAnswers_MCQ_Final.csv');
        }

        // Clear questions but keep student info
        unset($_SESSION['questions']);
        unset($_SESSION['correct_answers']);
        unset($_SESSION['total_questions']);
        unset($_SESSION['questions_loaded']);
        unset($_SESSION['questions_with_options']);
        unset($_SESSION['user_answers']);
        unset($_SESSION['exam_name']);

        // Redirect to next section
        header("Location: index.php?start=1&section={$nextSection}");
        exit;
    } else {
        // All sections complete, calculate final results

        // Collect all section results
        $combinedScore       = 0;
        $combinedTotal       = 0;
        $combinedAttempted   = 0;
        $combinedUnattempted = 0;
        $sectionResults      = [];

        for ($i = 1; $i <= $totalSections; $i++) {
            $sectionKey = 'section' . $i . '_results';
            if (isset($_SESSION[$sectionKey])) {
                $sectionData          = $_SESSION[$sectionKey];
                $combinedScore       += $sectionData['score'];
                $combinedTotal       += $sectionData['total_questions'];
                $combinedAttempted   += $sectionData['attempted']   ?? $sectionData['total_questions'];
                $combinedUnattempted += $sectionData['unattempted'] ?? 0;
                $sectionResults['section' . $i] = $sectionData;
            }
        }

        $combinedPercentage = round(($combinedScore / $combinedTotal) * 100, 2);

        // Use average pass percentage from all sections
        $avgPassPercentage = 0;
        foreach ($sectionResults as $section) {
            $avgPassPercentage += $section['pass_percentage'];
        }
        $avgPassPercentage = round($avgPassPercentage / $totalSections);

        // Save to database
        $overallStatus = $combinedPercentage >= $avgPassPercentage ? 'PASSED' : 'FAILED';
        $savedSuccessfully = false;
        $saveErrorMsg = '';
        $db = getDB();
        if ($db && $attemptId) {
            try {
                $db->prepare("INSERT INTO exam_attempts
                    (attempt_id, student_name, student_email, exam_type, total_sections,
                     combined_score, combined_total, combined_percentage, pass_percentage,
                     overall_status, started_at, completed_at)
                    VALUES (?,?,?,'multi-section',?,?,?,?,?,?,?,?)")
                  ->execute([$attemptId, $studentName, $studentEmail, $totalSections,
                             $combinedScore, $combinedTotal, round($combinedPercentage, 2),
                             $avgPassPercentage, $overallStatus, $startedAt, date('Y-m-d H:i:s')]);

                $stmtDetails = $db->prepare("INSERT INTO exam_student_answers (attempt_id, section_number, question_number, question_text, student_answer, correct_answer, is_correct) VALUES (?,?,?,?,?,?,?)");
                
                foreach ($sectionResults as $sKey => $sData) {
                    $sNum    = (int)str_replace('section', '', $sKey);
                    $sStatus = $sData['percentage'] >= $sData['pass_percentage'] ? 'PASSED' : 'FAILED';
                    $db->prepare("INSERT INTO exam_section_results
                        (attempt_id, section_number, exam_name, total_questions, correct_answers,
                         wrong_answers, percentage, pass_percentage, status, completed_at)
                        VALUES (?,?,?,?,?,?,?,?,?,?)")
                      ->execute([$attemptId, $sNum, $sData['exam_name'], $sData['total_questions'],
                                 $sData['score'], $sData['total_questions'] - $sData['score'],
                                 round($sData['percentage'], 2), $sData['pass_percentage'],
                                 $sStatus, date('Y-m-d H:i:s')]);
                                 
                    if (!empty($sData['detailed_answers'])) {
                        foreach ($sData['detailed_answers'] as $qNum => $dAns) {
                            $stmtDetails->execute([$attemptId, $sNum, $qNum, $dAns['question_text'], $dAns['student_answer'], $dAns['correct_answer'], $dAns['is_correct']]);
                        }
                    }
                }
                
                $savedSuccessfully = true;
                $saveErrorMsg = null; // Clear CSV error if DB succeeds
            } catch (PDOException $e) {
                error_log("DB save error: " . $e->getMessage());
                $savedSuccessfully = false;
                $saveErrorMsg = "Database error: " . $e->getMessage();
            }
        } elseif (!$db) {
            $savedSuccessfully = false;
            $saveErrorMsg = "Database connection failed. Did you run setup_db.php?";
        } elseif (!$attemptId) {
            $savedSuccessfully = false;
            $saveErrorMsg = "Session expired or missing attempt ID.";
        }

        $_SESSION['exam_results'] = [
            'score'           => $combinedScore,
            'total_questions' => $combinedTotal,
            'attempted'       => $combinedAttempted,
            'unattempted'     => $combinedUnattempted,
            'percentage'      => $combinedPercentage,
            'student_name'    => $studentName,
            'student_email'   => $studentEmail,
            'pass_percentage' => $avgPassPercentage,
            'results_saved'   => $savedSuccessfully,
            'save_error'      => $saveErrorMsg,
            'sections'        => $sectionResults,
            'section_count'   => $totalSections
        ];

        // Clear all session data
        unset($_SESSION['questions']);
        unset($_SESSION['correct_answers']);
        unset($_SESSION['total_questions']);
        unset($_SESSION['questions_loaded']);
        unset($_SESSION['questions_with_options']);
        unset($_SESSION['user_answers']);
        unset($_SESSION['student_name']);
        unset($_SESSION['student_email']);
        unset($_SESSION['pass_percentage']);
        unset($_SESSION['current_section']);

        // Clear all section results
        for ($i = 1; $i <= $totalSections; $i++) {
            unset($_SESSION['section' . $i . '_results']);
            unset($_SESSION['section' . $i . '_complete']);
        }

        header('Location: process_exam.php?show_results=1');
        exit;
    }
} else {
    // Single section exam — save to DB
    $singleStatus = $percentage >= $passPercentage ? 'PASSED' : 'FAILED';
    $resultsSaved = false;
    $saveError = '';
    $db = getDB();
    if ($db && $attemptId) {
        try {
            $db->prepare("INSERT INTO exam_attempts
                (attempt_id, student_name, student_email, exam_type, total_sections,
                 combined_score, combined_total, combined_percentage, pass_percentage,
                 overall_status, started_at, completed_at)
                VALUES (?,?,?,'single',1,?,?,?,?,?,?,?)")
              ->execute([$attemptId, $studentName, $studentEmail,
                         $score, $totalQuestions, round($percentage, 2),
                         $passPercentage, $singleStatus, $startedAt, date('Y-m-d H:i:s')]);

            $db->prepare("INSERT INTO exam_section_results
                (attempt_id, section_number, exam_name, total_questions, correct_answers,
                 wrong_answers, percentage, pass_percentage, status, completed_at)
                VALUES (?,1,?,?,?,?,?,?,?,?)")
              ->execute([$attemptId, $examName, $totalQuestions, $score,
                         $totalQuestions - $score, round($percentage, 2),
                         $passPercentage, $singleStatus, date('Y-m-d H:i:s')]);

            $stmtDetails = $db->prepare("INSERT INTO exam_student_answers (attempt_id, section_number, question_number, question_text, student_answer, correct_answer, is_correct) VALUES (?,1,?,?,?,?,?)");
            foreach ($detailedAnswers as $qNum => $dAns) {
                $stmtDetails->execute([
                    $attemptId, $qNum, $dAns['question_text'], $dAns['student_answer'], $dAns['correct_answer'], $dAns['is_correct']
                ]);
            }

            $resultsSaved = true;
            $saveError = ''; // Clear CSV error if DB succeeds
        } catch (PDOException $e) {
            error_log("DB save error: " . $e->getMessage());
            $resultsSaved = false;
            $saveError = "Database error: " . $e->getMessage();
        }
    } elseif (!$db) {
        $resultsSaved = false;
        $saveError = "Database connection failed. Did you run setup_db.php?";
    } elseif (!$attemptId) {
        $resultsSaved = false;
        $saveError = "Session expired or missing attempt ID.";
    }

    $_SESSION['exam_results'] = [
        'score'           => $score,
        'total_questions' => $totalQuestions,
        'attempted'       => $attempted,
        'unattempted'     => $unattempted,
        'percentage'      => $percentage,
        'student_name'    => $studentName,
        'student_email'   => $studentEmail,
        'pass_percentage' => $passPercentage,
        'results_saved'   => $resultsSaved,
        'save_error'      => $saveError
    ];

    // Clear exam-specific session data
    unset($_SESSION['questions']);
    unset($_SESSION['correct_answers']);
    unset($_SESSION['total_questions']);
    unset($_SESSION['questions_loaded']);
    unset($_SESSION['questions_with_options']);
    unset($_SESSION['user_answers']);
    unset($_SESSION['student_name']);
    unset($_SESSION['student_email']);
    unset($_SESSION['pass_percentage']);

    // Redirect to prevent form resubmission
    header('Location: process_exam.php?show_results=1');
    exit;
}

display_results:
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Exam Results</title>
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

        .results-container {
            max-width: 900px;
            width: 95%;
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            overflow: hidden;
            animation: slideIn 0.5s ease-out;
        }

        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(-30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 40px;
            text-align: center;
        }

        .header h1 {
            font-size: 2.5em;
            margin-bottom: 10px;
        }

        .results-content {
            padding: 40px;
        }

        .score-circle {
            width: 200px;
            height: 200px;
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            margin: 0 auto 30px;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            color: white;
            box-shadow: 0 10px 30px rgba(102, 126, 234, 0.3);
        }

        .score-circle .percentage {
            font-size: 3em;
            font-weight: bold;
        }

        .score-circle .label {
            font-size: 1.2em;
            opacity: 0.9;
        }

        .score-details {
            background: #f8f9fa;
            padding: 25px;
            border-radius: 15px;
            margin-bottom: 25px;
        }

        .score-row {
            display: flex;
            justify-content: space-between;
            padding: 15px 0;
            border-bottom: 1px solid #e9ecef;
        }

        .score-row:last-child {
            border-bottom: none;
        }

        .score-row .label {
            font-weight: 600;
            color: #4a5568;
        }

        .score-row .value {
            font-weight: bold;
            color: #667eea;
            font-size: 1.2em;
        }

        .status-badge {
            display: inline-block;
            padding: 10px 25px;
            border-radius: 25px;
            font-weight: bold;
            font-size: 1.1em;
            margin-top: 20px;
        }

        .status-pass {
            background: #d4edda;
            color: #155724;
        }

        .status-fail {
            background: #f8d7da;
            color: #721c24;
        }

        .email-status {
            padding: 15px;
            border-radius: 10px;
            margin-top: 20px;
            text-align: center;
        }

        .email-success {
            background: #d4edda;
            color: #155724;
            border: 1px solid #c3e6cb;
        }

        .email-error {
            background: #f8d7da;
            color: #721c24;
            border: 1px solid #f5c6cb;
        }

        .action-buttons {
            text-align: center;
            margin-top: 30px;
        }

        .btn {
            display: inline-block;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            text-decoration: none;
            padding: 15px 40px;
            border-radius: 50px;
            font-weight: 600;
            font-size: 1.1em;
            transition: transform 0.2s, box-shadow 0.2s;
        }

        .btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 25px rgba(102, 126, 234, 0.4);
        }

        .sections-breakdown {
            margin: 30px 0;
            background: #f8f9fa;
            border-radius: 15px;
            padding: 25px;
        }

        .sections-breakdown h3 {
            color: #667eea;
            margin-bottom: 20px;
            text-align: center;
            font-size: 1.5em;
        }

        .section-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 15px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
            border-left: 5px solid #667eea;
            transition: transform 0.2s, box-shadow 0.2s;
        }

        .section-card:hover {
            transform: translateX(5px);
            box-shadow: 0 6px 16px rgba(0,0,0,0.12);
        }

        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
            flex-wrap: wrap;
            gap: 10px;
        }

        .section-name {
            font-size: 1.3em;
            font-weight: bold;
            color: #2d3748;
        }

        .section-percentage {
            font-size: 1.8em;
            font-weight: bold;
            color: #667eea;
        }

        .section-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
            gap: 15px;
        }

        .stat-item {
            text-align: center;
            padding: 12px;
            background: #f8f9fa;
            border-radius: 8px;
        }

        .stat-label {
            font-size: 0.9em;
            color: #6c757d;
            margin-bottom: 5px;
        }

        .stat-value {
            font-size: 1.3em;
            font-weight: bold;
            color: #2d3748;
        }

        .overall-summary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 12px;
            padding: 25px;
            margin-top: 20px;
            text-align: center;
        }

        .overall-summary h4 {
            font-size: 1.3em;
            margin-bottom: 15px;
        }

        .overall-stats {
            display: flex;
            justify-content: space-around;
            flex-wrap: wrap;
            gap: 20px;
        }

        .overall-stat {
            flex: 1;
            min-width: 120px;
        }

        .overall-stat-value {
            font-size: 2em;
            font-weight: bold;
            margin-bottom: 5px;
        }

        .overall-stat-label {
            font-size: 0.95em;
            opacity: 0.9;
        }

        @media (max-width: 768px) {
            .section-header {
                flex-direction: column;
                align-items: flex-start;
            }

            .section-stats {
                grid-template-columns: 1fr;
            }

            .overall-stats {
                flex-direction: column;
            }
        }
    </style>
    <script>
        // Prevent back button on results page and redirect to index
        window.history.pushState(null, null, window.location.href);
        window.onpopstate = function() {
            if (confirm('You cannot go back after viewing results. Do you want to go to the home page?\n\nClick OK to go home or Cancel to stay.')) {
                window.location.href = 'index.php?reset=1';
            } else {
                window.history.pushState(null, null, window.location.href);
            }
        };

        // Prevent right-click
        document.addEventListener('contextmenu', function(e) {
            e.preventDefault();
            return false;
        });

        // Prevent keyboard shortcuts and redirect to index
        document.addEventListener('keydown', function(e) {
            // Prevent F5, Ctrl+R (refresh)
            if ((e.key === 'F5') || (e.ctrlKey && e.key === 'r')) {
                e.preventDefault();
                if (confirm('Refresh will redirect you to the home page. Do you want to continue?\n\nClick OK to go home or Cancel to stay.')) {
                    window.location.href = 'index.php?reset=1';
                }
                return false;
            }
            // Prevent Backspace (browser back)
            if (e.key === 'Backspace' && e.target.tagName !== 'INPUT' && e.target.tagName !== 'TEXTAREA') {
                e.preventDefault();
                if (confirm('Back navigation will redirect you to the home page. Do you want to continue?\n\nClick OK to go home or Cancel to stay.')) {
                    window.location.href = 'index.php?reset=1';
                }
                return false;
            }
            // Prevent Alt+Left Arrow, Alt+Right Arrow (browser back/forward)
            if (e.altKey && (e.key === 'ArrowLeft' || e.key === 'ArrowRight')) {
                e.preventDefault();
                if (confirm('Back/Forward navigation will redirect you to the home page. Do you want to continue?\n\nClick OK to go home or Cancel to stay.')) {
                    window.location.href = 'index.php?reset=1';
                }
                return false;
            }
        });
    </script>
</head>
<body>
    <div class="results-container">
        <div class="header">
            <h1>Exam Completed!</h1>
            <p>Here are your results</p>
        </div>

        <div class="results-content">
            <div style="text-align: center; margin-bottom: 20px; padding: 15px; background: #f8f9fa; border-radius: 10px;">
                <h3 style="color: #667eea; margin-bottom: 5px;"><?php echo htmlspecialchars($studentName); ?></h3>
                <p style="color: #6c757d;"><?php echo htmlspecialchars($studentEmail); ?></p>
            </div>

            <!-- Simple completion message -->
            <div class="score-details">
                <div class="score-row">
                    <span class="label">Total Questions:</span>
                    <span class="value" style="color:#667eea;"><?php echo $totalQuestions; ?></span>
                </div>
                <div class="score-row">
                    <span class="label">Attempted:</span>
                    <span class="value" style="color:#28a745;"><?php echo $results['attempted'] ?? $totalQuestions; ?></span>
                </div>
                <div class="score-row">
                    <span class="label">Unattempted:</span>
                    <span class="value" style="color:#dc3545;"><?php echo $results['unattempted'] ?? 0; ?></span>
                </div>
            </div>

            <?php if ($resultsSaved): ?>
                <div class="email-status email-success">
                    <strong>Results Saved Successfully!</strong><br>

                </div>
            <?php else: ?>
                <div class="email-status email-error">
                    <strong>Save Error</strong><br>
                    Results could not be saved. Please contact the administrator.<br>
                    <small><?php echo htmlspecialchars($saveError); ?></small>
                </div>
            <?php endif; ?>

            <div class="action-buttons">
                <a href="index.php?reset=1" class="btn">End Exam</a>
            </div>
        </div>
    </div>
</body>
</html>
