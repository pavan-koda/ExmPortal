<?php
session_start();
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header("Location: admin_login.php");
    exit;
}

require_once 'db_config.php';
$isAdmin = isset($_SESSION['admin_role']) && $_SESSION['admin_role'] === 'admin';

// ── Try to load from database ────────────────────────────────────────────────
$dbAttempts  = [];   // [ attempt_id => [ meta + sections[] ] ]  newest-first

$db = getDB();
if ($db) {
    try {
        $rows = $db->query("
            SELECT a.attempt_id, a.student_name, a.student_email, a.exam_type,
                   a.total_sections, a.combined_score, a.combined_total,
                   a.combined_percentage, a.pass_percentage AS overall_pass,
                   a.overall_status, a.started_at, a.completed_at,
                   s.section_number, s.exam_name, s.total_questions,
                   s.correct_answers, s.wrong_answers, s.percentage AS sec_pct,
                   s.pass_percentage AS sec_pass, s.status AS sec_status,
                   s.completed_at AS sec_done
            FROM exam_attempts a
            JOIN exam_section_results s ON s.attempt_id = a.attempt_id
            ORDER BY a.completed_at DESC, s.section_number ASC
        ")->fetchAll();

        foreach ($rows as $row) {
            $aid = $row['attempt_id'];
            if (!isset($dbAttempts[$aid])) {
                $dbAttempts[$aid] = [
                    'attempt_id'          => $aid,
                    'student_name'        => $row['student_name'],
                    'student_email'       => $row['student_email'],
                    'exam_type'           => $row['exam_type'],
                    'total_sections'      => (int)$row['total_sections'],
                    'combined_score'      => (int)$row['combined_score'],
                    'combined_total'      => (int)$row['combined_total'],
                    'combined_percentage' => (float)$row['combined_percentage'],
                    'overall_pass'        => (int)$row['overall_pass'],
                    'overall_status'      => $row['overall_status'],
                    'completed_at'        => $row['completed_at'],
                    'sections'            => []
                ];
            }
            $dbAttempts[$aid]['sections'][] = [
                'section_number' => (int)$row['section_number'],
                'exam_name'      => $row['exam_name'],
                'total'          => (int)$row['total_questions'],
                'correct'        => (int)$row['correct_answers'],
                'wrong'          => (int)$row['wrong_answers'],
                'percentage'     => (float)$row['sec_pct'],
                'pass'           => (int)$row['sec_pass'],
                'status'         => $row['sec_status'],
            ];
        }
    } catch (PDOException $e) {
        error_log("view_results DB error: " . $e->getMessage());
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Exam Results - View All</title>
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
        }

        .container {
            max-width: 1800px;
            width: 95%;
            margin: 0 auto;
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            overflow: hidden;
        }

        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 30px 40px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .header h1 {
            font-size: 2em;
            margin: 0;
        }

        .header .stats {
            text-align: right;
        }

        .header .stats .stat-number {
            font-size: 2em;
            font-weight: bold;
        }

        .header .stats .stat-label {
            font-size: 0.9em;
            opacity: 0.9;
        }

        .content {
            padding: 30px 40px;
        }

        .filters {
            display: flex;
            gap: 15px;
            margin-bottom: 25px;
            flex-wrap: wrap;
        }

        .filter-group {
            flex: 1;
            min-width: 200px;
        }

        .filter-group label {
            display: block;
            font-weight: 600;
            color: #2d3748;
            margin-bottom: 8px;
            font-size: 0.95em;
        }

        .filter-group input,
        .filter-group select {
            width: 100%;
            padding: 12px 15px;
            border: 2px solid #e9ecef;
            border-radius: 10px;
            font-size: 1em;
            transition: border-color 0.3s;
        }

        .filter-group input:focus,
        .filter-group select:focus {
            outline: none;
            border-color: #667eea;
        }

        .table-container {
            overflow-x: auto;
            border-radius: 10px;
            border: 1px solid #e9ecef;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            background: white;
        }

        thead {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        thead th {
            padding: 18px 15px;
            text-align: left;
            font-weight: 600;
            font-size: 0.95em;
            white-space: nowrap;
        }

        tbody tr {
            border-bottom: 1px solid #f1f3f5;
            transition: background 0.2s;
        }

        tbody tr:hover {
            background: #f8f9fa;
        }

        tbody td {
            padding: 16px 15px;
            color: #4a5568;
        }

        .status-badge {
            display: inline-block;
            padding: 6px 14px;
            border-radius: 20px;
            font-weight: 600;
            font-size: 0.85em;
            text-transform: uppercase;
        }

        .status-passed {
            background: #d4edda;
            color: #155724;
        }

        .status-failed {
            background: #f8d7da;
            color: #721c24;
        }

        .percentage {
            font-weight: 700;
            font-size: 1.1em;
        }

        .percentage.high {
            color: #28a745;
        }

        .percentage.medium {
            color: #ffc107;
        }

        .percentage.low {
            color: #dc3545;
        }

        .no-results {
            text-align: center;
            padding: 60px 20px;
            color: #6c757d;
        }

        .no-results h3 {
            font-size: 1.5em;
            margin-bottom: 10px;
        }

        .action-buttons {
            display: flex;
            gap: 15px;
            margin-bottom: 25px;
        }

        .btn {
            padding: 12px 24px;
            border: none;
            border-radius: 10px;
            font-size: 1em;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            text-decoration: none;
            display: inline-block;
        }

        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(102, 126, 234, 0.4);
        }

        .btn-secondary {
            background: #e9ecef;
            color: #4a5568;
        }

        .btn-secondary:hover {
            background: #cbd5e0;
        }

        .export-btn {
            background: #28a745;
            color: white;
        }

        .export-btn:hover {
            background: #218838;
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(40, 167, 69, 0.4);
        }

        .btn-delete {
            background: #dc3545;
            color: white;
            border: none;
            padding: 8px 12px;
            border-radius: 6px;
            cursor: pointer;
            transition: all 0.3s;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .btn-delete:hover {
            background: #c82333;
            transform: scale(1.1);
            box-shadow: 0 4px 12px rgba(220, 53, 69, 0.4);
        }

        .btn-delete svg {
            display: block;
        }

        @media (max-width: 1024px) {
            .container {
                margin: 10px;
            }

            .content {
                padding: 20px;
            }

            .header {
                padding: 20px;
            }

            .header h1 {
                font-size: 1.5em;
            }
        }

        @media (max-width: 768px) {
            body {
                padding: 10px;
            }

            .container {
                border-radius: 10px;
                margin: 0;
            }

            .header {
                flex-direction: column;
                text-align: center;
                gap: 15px;
                padding: 20px 15px;
            }

            .header h1 {
                font-size: 1.3em;
            }

            .header .stats {
                text-align: center;
            }

            .content {
                padding: 15px;
            }

            /* Question Management Section */
            .content > div:first-child {
                padding: 15px !important;
            }

            .content h2 {
                font-size: 1.1em !important;
            }

            .content h3 {
                font-size: 1em !important;
            }

            /* Upload and Active Exam sections */
            .content > div > div {
                padding: 15px !important;
            }

            /* CSV Format Guide */
            .content ul {
                grid-template-columns: 1fr !important;
                font-size: 0.9em;
            }

            .filters {
                flex-direction: column;
            }

            .action-buttons {
                flex-direction: column;
            }

            .btn {
                width: 100%;
                text-align: center;
            }

            /* Active Exam Controls - Stack vertically on mobile */
            #examSelector {
                font-size: 0.9em !important;
            }

            .content button {
                font-size: 0.9em;
            }

            /* Active Exam Display */
            #activeExamDisplay {
                flex-direction: column !important;
                align-items: flex-start !important;
                gap: 15px;
            }

            #activeExamDisplay > div:first-child {
                width: 100%;
            }

            #activeExamDisplay > div:last-child {
                width: 100%;
                text-align: center;
            }

            /* Table responsiveness */
            .table-container {
                overflow-x: auto;
                -webkit-overflow-scrolling: touch;
            }

            table {
                font-size: 0.8em;
                min-width: 800px;
            }

            thead th,
            tbody td {
                padding: 10px 6px;
                white-space: nowrap;
            }

            thead th:first-child,
            tbody td:first-child {
                position: sticky;
                left: 0;
                background: white;
                z-index: 1;
            }

            thead th:first-child {
                background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            }

            .status-badge {
                font-size: 0.75em;
                padding: 4px 8px;
            }

            .btn-delete {
                padding: 6px 8px;
            }

            .btn-delete svg {
                width: 12px;
                height: 12px;
            }
        }

        @media (max-width: 480px) {
            .header h1 {
                font-size: 1.1em;
            }

            .header .stat-number {
                font-size: 1.5em;
            }

            .header .stat-label {
                font-size: 0.8em;
            }

            .content {
                padding: 10px;
            }

            .content > div:first-child {
                padding: 10px !important;
                margin-bottom: 15px !important;
            }

            .content h2 {
                font-size: 1em !important;
                flex-direction: column;
                align-items: flex-start !important;
                gap: 5px !important;
            }

            .content h3 {
                font-size: 0.95em !important;
                flex-direction: column;
                align-items: flex-start !important;
                gap: 5px !important;
            }

            .content > div > div {
                padding: 12px !important;
                margin-bottom: 15px !important;
            }

            /* Exam selector controls - full width stack */
            .content div[style*="display: flex"] {
                flex-direction: column !important;
            }

            .content div[style*="display: flex"] select,
            .content div[style*="display: flex"] button {
                width: 100% !important;
            }

            .btn-delete {
                width: 100% !important;
                justify-content: center;
            }

            /* Filter inputs */
            .filter-group input,
            .filter-group select {
                padding: 10px;
                font-size: 0.9em;
            }

            .filter-group label {
                font-size: 0.9em;
            }

            table {
                font-size: 0.75em;
                min-width: 700px;
            }

            thead th,
            tbody td {
                padding: 8px 4px;
            }

            .percentage {
                font-size: 0.9em;
            }

            #activeExamDisplay {
                padding: 15px !important;
            }

            #activeExamDisplay > div:first-child > div:nth-child(1) {
                font-size: 0.85em !important;
            }

            #activeExamDisplay > div:first-child > div:nth-child(2) {
                font-size: 1.1em !important;
            }

            #activeExamDisplay > div:first-child > div:nth-child(3) {
                font-size: 0.85em !important;
            }

            #activeExamDisplay span {
                padding: 6px 15px !important;
                font-size: 0.9em !important;
            }
        }

        /* Details Modal styles */
        .modal-overlay {
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0, 0, 0, 0.7);
            display: none;
            align-items: center;
            justify-content: center;
            z-index: 9999;
        }
        .modal-overlay.show { display: flex; }
        .modal-content {
            background: white; padding: 30px; border-radius: 15px; width: 90%; max-width: 800px;
            max-height: 85vh; display: flex; flex-direction: column; box-shadow: 0 10px 50px rgba(0,0,0,0.5);
        }
        .qa-card { background: #f8f9fa; border-radius: 8px; padding: 15px; margin-bottom: 15px; border-left: 4px solid #667eea; }
        .qa-card.correct { border-left-color: #28a745; }
        .qa-card.wrong { border-left-color: #dc3545; }
        .qa-q { font-weight: 600; margin-bottom: 10px; color: #2d3748; }
        .qa-a { font-size: 0.9em; margin-bottom: 5px; }
        .qa-a-student { color: #666; }
        .qa-a-student.wrong-text { color: #dc3545; font-weight: bold; }
        .qa-a-correct { color: #28a745; font-weight: bold; }

        /* Landscape mobile optimization */
        @media (max-width: 768px) and (orientation: landscape) {
            .header {
                flex-direction: row;
                justify-content: space-between;
            }

            .header .stats {
                text-align: right;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <div>
                <h1>Exam Results Dashboard</h1>
                <p style="margin-top: 5px; opacity: 0.9;">View and analyze all exam submissions</p>
            </div>
            <div style="display: flex; align-items: center; gap: 20px;">
                <div style="text-align: right; color: white;">
                    <div style="font-weight: 700; font-size: 1.1em;"><?php echo htmlspecialchars($_SESSION['admin_username']); ?></div>
                    <div style="font-size: 0.85em; opacity: 0.8; text-transform: uppercase; font-weight: 600; letter-spacing: 0.5px;"><?php echo htmlspecialchars($_SESSION['admin_role'] ?? 'viewer'); ?></div>
                </div>
                <div class="stats">
                    <div class="stat-number"><?php echo count($dbAttempts); ?></div>
                    <div class="stat-label">Total Submissions</div>
                </div>
                <a href="logout.php" class="btn btn-secondary" style="background: rgba(255,255,255,0.2); border: 1px solid rgba(255,255,255,0.4); color: white; display: inline-flex; align-items: center; gap: 8px; font-weight: 700; border-radius: 10px; padding: 10px 18px; text-decoration: none; transition: all 0.3s; box-shadow: 0 4px 10px rgba(0,0,0,0.15);">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                        <polyline points="16 17 21 12 16 7"></polyline>
                        <line x1="21" y1="12" x2="9" y2="12"></line>
                    </svg>
                    Logout
                </a>
            </div>
        </div>

        <!-- Tabbed Navigation Interface -->
        <div class="tab-container" style="display: flex; gap: 10px; background: #f8f9fa; border-bottom: 2px solid #e9ecef; padding: 10px 40px 0 40px;">
            <button id="tab-btn-results" class="tab-btn active" onclick="switchTab('results')" style="border: none; background: none; padding: 14px 28px; font-size: 1.05em; font-weight: 700; color: #667eea; border-bottom: 4px solid #667eea; cursor: pointer; transition: all 0.3s; display: flex; align-items: center; gap: 8px;">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="3" y="3" width="18" height="18" rx="2" ry="2"></rect>
                    <line x1="9" y1="3" x2="9" y2="21"></line>
                </svg>
                Results Dashboard
            </button>
            <?php if ($isAdmin): ?>
            <button id="tab-btn-management" class="tab-btn" onclick="switchTab('management')" style="border: none; background: none; padding: 14px 28px; font-size: 1.05em; font-weight: 700; color: #718096; border-bottom: 4px solid transparent; cursor: pointer; transition: all 0.3s; display: flex; align-items: center; gap: 8px;">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="3"></circle>
                    <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"></path>
                </svg>
                Exam & Question Management
            </button>
            <button id="tab-btn-users" class="tab-btn" onclick="switchTab('users')" style="border: none; background: none; padding: 14px 28px; font-size: 1.05em; font-weight: 700; color: #718096; border-bottom: 4px solid transparent; cursor: pointer; transition: all 0.3s; display: flex; align-items: center; gap: 8px;">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                    <circle cx="9" cy="7" r="4"></circle>
                    <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                    <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                </svg>
                Manage Users
            </button>
            <?php endif; ?>
        </div>

        <div class="content">
            <!-- Management Section Tab Content -->
            <div id="section-management" style="display: none;">
                <!-- Question Management Section -->
                <div style="background: #f8f9fa; border-radius: 15px; padding: 25px; margin-bottom: 30px;">
                <h2 style="color: #2d3748; margin-bottom: 20px; display: flex; align-items: center; gap: 10px;">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                        <polyline points="14 2 14 8 20 8"/>
                        <line x1="12" y1="18" x2="12" y2="12"/>
                        <line x1="9" y1="15" x2="15" y2="15"/>
                    </svg>
                    Question Management
                </h2>

                <!-- Upload Section -->
                <div style="background: white; border-radius: 10px; padding: 20px; margin-bottom: 20px; border: 2px solid #667eea;">
                    <h3 onclick="toggleSection('uploadSection')" style="color: #667eea; margin-bottom: 15px; display: flex; align-items: center; justify-content: space-between; cursor: pointer; user-select: none;">
                        <div style="display: flex; align-items: center; gap: 10px;">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                                <polyline points="17 8 12 3 7 8"/>
                                <line x1="12" y1="3" x2="12" y2="15"/>
                            </svg>
                            Upload New Exam
                        </div>
                        <span id="uploadSection-icon" style="font-size: 1.2em;">▼</span>
                    </h3>
                    <div id="uploadSection" style="display: block;">
                    <form id="uploadForm" enctype="multipart/form-data">
                        <div style="margin-bottom: 15px;">
                            <label style="display: block; font-weight: 600; color: #2d3748; margin-bottom: 8px;">Select CSV File</label>
                            <input type="file" id="csvFile" name="csv_file" accept=".csv" required style="width: 100%; padding: 10px; border: 2px solid #e9ecef; border-radius: 8px; font-size: 1em;">
                        </div>
                        <button type="submit" class="btn btn-primary" style="width: 100%; padding: 12px 30px;">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="display: inline; vertical-align: middle; margin-right: 5px;">
                                <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                                <polyline points="17 8 12 3 7 8"/>
                                <line x1="12" y1="3" x2="12" y2="15"/>
                            </svg>
                            Upload & Verify
                        </button>
                    </form>
                    <div id="uploadStatus" style="margin-top: 15px;"></div>

                    <!-- CSV Format Guide -->
                    <div style="padding: 15px; background: #fff3cd; border-left: 4px solid #ffc107; border-radius: 5px; margin-top: 15px;">
                        <strong>📋 Required CSV Format:</strong>
                        <ul style="margin: 10px 0 0 20px; color: #666; display: grid; grid-template-columns: 1fr 1fr; gap: 5px;">
                            <li><strong>Column A:</strong> Question</li>
                            <li><strong>Column B:</strong> Correct Answer</li>
                            <li><strong>Column C:</strong> Wrong Option</li>
                            <li><strong>Column D:</strong> Wrong Option</li>
                            <li><strong>Column E:</strong> Wrong Option</li>
                            <li><strong>Column F:</strong> No. of Questions to Show</li>
                            <li><strong>Column G:</strong> Pass Percentage</li>
                            <li><strong>Column H:</strong> Exam Name (e.g., "Maths", "Software")</li>
                        </ul>
                    </div>
                    </div>
                </div>

                <!-- Active Exam Section -->
                <?php
                        // Get list of available exams
                        $examsDir = 'exams';
                        $activeExamFile = 'QuestionsWithAnswers_MCQ_Final.csv';
                        $availableExams = [];

                        // Get active exam name
                        $activeExamName = '';
                        if (file_exists($activeExamFile)) {
                            if (($handle = fopen($activeExamFile, "r")) !== FALSE) {
                                $header = fgetcsv($handle);
                                $firstRow = fgetcsv($handle);
                                if ($firstRow && !empty($firstRow[7])) {
                                    $activeExamName = trim($firstRow[7]);
                                }
                                fclose($handle);
                            }
                        }

                        if (file_exists($examsDir) && is_dir($examsDir)) {
                            $files = scandir($examsDir);
                            foreach ($files as $file) {
                                if (pathinfo($file, PATHINFO_EXTENSION) === 'csv') {
                                    $filePath = $examsDir . '/' . $file;
                                    if (($handle = fopen($filePath, "r")) !== FALSE) {
                                        $header = fgetcsv($handle);
                                        $firstRow = fgetcsv($handle);
                                        if ($firstRow && !empty($firstRow[7])) {
                                            $questionCount = 1;
                                            while (($data = fgetcsv($handle)) !== FALSE) {
                                                if (!empty($data[0])) $questionCount++;
                                            }
                                            $examName = trim($firstRow[7]);
                                            $availableExams[] = [
                                                'name' => $examName,
                                                'file' => $file,
                                                'questions' => $questionCount,
                                                'num_to_show' => $firstRow[5] ?? 'N/A',
                                                'pass_percentage' => $firstRow[6] ?? 'N/A',
                                                'is_active' => ($examName === $activeExamName)
                                            ];
                                        }
                                        fclose($handle);
                                    }
                                }
                            }
                        }
                        ?>

                <div style="background: white; border-radius: 10px; padding: 20px; margin-bottom: 20px; border: 2px solid #28a745;">
                    <h3 onclick="toggleSection('activeExamSection')" style="color: #28a745; margin-bottom: 15px; display: flex; align-items: center; justify-content: space-between; cursor: pointer; user-select: none;">
                        <div style="display: flex; align-items: center; gap: 10px;">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/>
                                <polyline points="22 4 12 14.01 9 11.01"/>
                            </svg>
                            Active Exam Management
                        </div>
                        <span id="activeExamSection-icon" style="font-size: 1.2em;">▼</span>
                    </h3>
                    <div id="activeExamSection" style="display: block;">
                    <?php if (!empty($availableExams)): ?>
                        <div style="margin-bottom: 20px;">
                            <p style="color: #2d3748; font-weight: 600; margin-bottom: 15px;">
                                ✓ Select which exams to include as sections (in order):
                            </p>

                            <!-- Dynamic exam sections with checkboxes -->
                            <?php
                            $colors = ['#667eea', '#764ba2', '#f093fb', '#4facfe', '#43e97b', '#fa709a'];
                            $index = 0;
                            foreach ($availableExams as $exam):
                                $color = $colors[$index % count($colors)];
                                $index++;
                            ?>
                            <div class="exam-section-item" style="background: #f8f9fa; padding: 15px; border-radius: 8px; margin-bottom: 12px; border-left: 4px solid <?php echo $color; ?>; display: flex; align-items: start; gap: 12px;">
                                <div style="padding-top: 3px;">
                                    <input type="checkbox"
                                           class="section-checkbox"
                                           id="exam_<?php echo $index; ?>"
                                           data-file="<?php echo htmlspecialchars($exam['file']); ?>"
                                           data-exam-name="<?php echo htmlspecialchars($exam['name']); ?>"
                                           data-questions="<?php echo $exam['questions']; ?>"
                                           data-num-to-show="<?php echo $exam['num_to_show']; ?>"
                                           data-pass="<?php echo $exam['pass_percentage']; ?>"
                                           style="width: 18px; height: 18px; cursor: pointer;">
                                </div>
                                <div style="flex: 1;">
                                    <label for="exam_<?php echo $index; ?>" style="cursor: pointer; display: block; margin-bottom: 10px;">
                                        <strong style="color: <?php echo $color; ?>; font-size: 1.05em;">
                                            <?php echo htmlspecialchars($exam['name']); ?>
                                        </strong>
                                        <span style="color: #6c757d; font-size: 0.9em; margin-left: 8px;">
                                            (<?php echo $exam['questions']; ?> questions total)
                                        </span>
                                    </label>
                                    <div style="display: flex; gap: 10px; align-items: center;">
                                        <label style="font-size: 0.9em; color: #495057; font-weight: 500;">Mode:</label>
                                        <select class="question-mode" id="mode_<?php echo $index; ?>" style="padding: 6px 10px; border: 1px solid #dee2e6; border-radius: 5px; font-size: 0.9em; flex: 1;">
                                            <option value="random">Random (Show: <?php echo $exam['num_to_show']; ?> questions)</option>
                                            <option value="all">All Questions (<?php echo $exam['questions']; ?>)</option>
                                        </select>
                                    </div>
                                </div>
                                <div style="padding-top: 3px;">
                                    <button onclick="deleteExamFile('<?php echo htmlspecialchars($exam['file'], ENT_QUOTES); ?>', '<?php echo htmlspecialchars($exam['name'], ENT_QUOTES); ?>')" class="btn-delete" title="Delete this exam file" style="padding: 8px; width: 36px; height: 36px; display: flex; align-items: center; justify-content: center;">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <path d="M3 6h18M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6m3 0V4a2 2 0 012-2h4a2 2 0 012 2v2M10 11v6M14 11v6"/>
                                        </svg>
                                    </button>
                                </div>
                            </div>
                            <?php endforeach; ?>

                            <div style="margin-top: 20px; padding: 12px; background: #fff3cd; border-left: 4px solid #ffc107; border-radius: 5px;">
                                <strong>ℹ️ Note:</strong> Checked exams will become sections in the order they appear. Students will complete them sequentially.
                            </div>

                            <div style="margin-top: 20px;">
                                <button onclick="activateSelectedExam()" class="btn btn-primary" style="width: 100%; padding: 12px 24px;">
                                    Activate Selected Exam(s)
                                </button>
                            </div>
                        </div>

                        <div id="activeExamDisplay" style="padding: 20px; background: #e7f3ff; border-left: 4px solid #2196f3; border-radius: 8px; display: flex; justify-content: space-between; align-items: center;">
                            <?php
                            // Read exam configuration
                            $configFile = 'exam_config.json';
                            $examConfig = null;
                            if (file_exists($configFile)) {
                                $examConfig = json_decode(file_get_contents($configFile), true);
                            }

                            if ($examConfig):
                                if ($examConfig['type'] === 'multi-section' && $examConfig['sectionCount'] > 1): ?>
                                    <div style="flex: 1;">
                                        <div style="color: #1565c0; font-size: 0.9em; margin-bottom: 8px;">Currently Active Multi-Section Exam (<?php echo $examConfig['sectionCount']; ?> sections):</div>
                                        <?php
                                        for ($i = 1; $i <= $examConfig['sectionCount']; $i++):
                                            $section = $examConfig['section' . $i];
                                            $modeText = $section['mode'] === 'all' ? 'All Questions' : 'Random';
                                            $numQuestions = $section['mode'] === 'all' ? $section['totalQuestions'] : $section['numToShow'];
                                        ?>
                                            <div style="color: #0d47a1; font-size: 1.1em; font-weight: 700; margin-top: 5px;">
                                                Section <?php echo $i; ?>: <?php echo htmlspecialchars($section['examName']); ?>
                                            </div>
                                            <div style="color: #1976d2; font-size: 0.9em; margin-left: 20px; margin-bottom: 8px;">
                                                <?php echo $numQuestions; ?> Questions • <?php echo $section['passPercentage']; ?>% Pass Mark • <strong><?php echo $modeText; ?></strong>
                                            </div>
                                        <?php endfor; ?>
                                    </div>
                                    <div>
                                        <span style="background: #28a745; color: white; padding: 8px 20px; border-radius: 20px; font-size: 1em; font-weight: 700; box-shadow: 0 4px 10px rgba(40,167,69,0.3);">
                                            ACTIVE
                                        </span>
                                    </div>
                                <?php else:
                                    // Single exam
                                    $section = $examConfig['section1'];
                                    $modeText = $section['mode'] === 'all' ? 'All Questions' : 'Random Questions';
                                    $numQuestions = $section['mode'] === 'all' ? $section['totalQuestions'] : $section['numToShow'];
                                ?>
                                    <div>
                                        <div style="color: #1565c0; font-size: 0.9em; margin-bottom: 5px;">Currently Active Exam:</div>
                                        <div style="color: #0d47a1; font-size: 1.3em; font-weight: 700;"><?php echo htmlspecialchars($section['examName']); ?></div>
                                        <div style="color: #1976d2; font-size: 0.95em; margin-top: 5px;">
                                            <?php echo $numQuestions; ?> Questions • <?php echo $section['passPercentage']; ?>% Pass Mark • <strong><?php echo $modeText; ?></strong>
                                        </div>
                                    </div>
                                    <div>
                                        <span style="background: #28a745; color: white; padding: 8px 20px; border-radius: 20px; font-size: 1em; font-weight: 700; box-shadow: 0 4px 10px rgba(40,167,69,0.3);">
                                            ACTIVE
                                        </span>
                                    </div>
                                <?php endif; ?>
                            <?php else: ?>
                                <div style="color: #666; font-style: italic;">No exam currently active</div>
                            <?php endif; ?>
                        </div>
                    <?php else: ?>
                        <p style="color: #6c757d; padding: 15px; background: #f8f9fa; border-radius: 8px; text-align: center;">
                            No exams uploaded yet. Upload your first exam using the upload form above.
                        </p>
                    <?php endif; ?>
                    </div>
                </div>

            </div>
            </div> <!-- End of section-management -->

            <!-- Results Section Tab Content -->
            <div id="section-results" style="display: block;">
            <div class="action-buttons">
                <button onclick="window.print()" class="btn btn-secondary">Print Report</button>
            </div>

            <div class="filters">
                <div class="filter-group">
                    <label for="searchInput">Search (Name/Email)</label>
                    <input type="text" id="searchInput" placeholder="Type to search..." onkeyup="filterTable()">
                </div>
                <div class="filter-group">
                    <label for="examFilter">Filter by Exam</label>
                    <select id="examFilter" onchange="filterTable()">
                        <option value="">All Exams</option>
                        <?php
                        // Get unique exam names for filter
                        $examNames = [];
                        if (!empty($dbAttempts)) {
                            foreach ($dbAttempts as $attempt) {
                                foreach ($attempt['sections'] as $sec) {
                                    $examNames[] = $sec['exam_name'];
                                }
                            }
                        }
                        $examNames = array_unique($examNames);
                        sort($examNames);
                        foreach ($examNames as $exam) {
                            if (!empty($exam) && $exam !== 'N/A') {
                                echo '<option value="' . htmlspecialchars($exam) . '">' . htmlspecialchars($exam) . '</option>';
                            }
                        }
                        ?>
                    </select>
                </div>
                <div class="filter-group">
                    <label for="statusFilter">Filter by Status</label>
                    <select id="statusFilter" onchange="filterTable()">
                        <option value="">All Results</option>
                        <option value="PASSED">Passed Only</option>
                        <option value="FAILED">Failed Only</option>
                    </select>
                </div>
                <div class="filter-group">
                    <label for="dateFilter">Filter by Date</label>
                    <input type="date" id="dateFilter" onchange="filterTable()">
                </div>
            </div>

            <?php if (empty($dbAttempts)): ?>
                <div class="no-results">
                    <h3>No Results Found</h3>
                    <p>No exam submissions have been recorded yet.</p>
                </div>
            <?php else: ?>
                <div class="table-container">
                    <table id="resultsTable">
                        <thead>
                            <tr>
                                <th>S.No</th>
                                <th>Date</th>
                                <th>Time</th>
                                <th>Student Name</th>
                                <th>Email</th>
                                <th>Exam Name</th>
                                <th>Section Details</th>
                                <th>Total Qs</th>
                                <th>Correct</th>
                                <th>Wrong</th>
                                <th>Percentage</th>
                                <th>Status</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $sno     = 1;
                            $borderC = '#667eea';

                            // ── DB path: group by attempt_id (already ordered newest-first) ──
                            if (!empty($dbAttempts)):
                                foreach ($dbAttempts as $attempt):
                                    $sections  = $attempt['sections'];
                                    $isMulti   = $attempt['total_sections'] > 1;
                                    $gid       = htmlspecialchars($attempt['attempt_id']);
                                    $nameEsc   = htmlspecialchars($attempt['student_name'], ENT_QUOTES);
                                    $cnt       = count($sections);
                                    $date      = date('Y-m-d', strtotime($attempt['completed_at']));
                                    $time      = date('H:i:s', strtotime($attempt['completed_at']));

                                    if ($isMulti):
                                        $ovPct    = $attempt['combined_percentage'];
                                        $ovStatus = strtolower($attempt['overall_status']);
                                        $ovCls    = $ovPct >= 75 ? 'high' : ($ovPct >= 50 ? 'medium' : 'low');
                            ?>
                                    <!-- Parent Row (Overall Summary) -->
                                    <tr data-group-id="<?php echo $gid; ?>" style="border-left:3px solid <?php echo $borderC; ?>; border-right:3px solid <?php echo $borderC; ?>; border-top:3px solid <?php echo $borderC; ?>; border-bottom:3px solid <?php echo $borderC; ?>; background:linear-gradient(135deg,#f0f2ff 0%,#e8eaff 100%);">
                                        <td style="font-weight:600;color:#667eea;"><?php echo $sno; ?></td>
                                        <td><?php echo htmlspecialchars($date); ?></td>
                                        <td><?php echo htmlspecialchars($time); ?></td>
                                        <td style="font-weight:600;"><?php echo htmlspecialchars($attempt['student_name']); ?></td>
                                        <td><?php echo htmlspecialchars($attempt['student_email']); ?></td>
                                        <td>
                                            <div style="display:flex; flex-direction:column; gap:6px;">
                                                <span style="background:#667eea;color:white;padding:4px 10px;border-radius:12px;font-size:0.9em;font-weight:700;display:inline-block;text-align:center;">Multi-Section Exam</span>
                                                <button id="toggle-btn-<?php echo $gid; ?>" onclick="toggleSections('<?php echo $gid; ?>')" class="btn" style="background:#white; color:#667eea; border:1px solid #667eea; padding:4px 8px; border-radius:6px; font-size:0.8em; font-weight:700; cursor:pointer; text-align:center; transition:all 0.2s;">
                                                    ▶ View Sections (<?php echo $cnt; ?>)
                                                </button>
                                            </div>
                                        </td>
                                        <td style="color:#999;font-style:italic;text-align:center;"><?php echo htmlspecialchars($attempt['attempt_id']); ?></td>
                                        <td style="font-weight:700;"><?php echo $attempt['combined_total']; ?></td>
                                        <td style="color:#28a745;font-weight:700;"><?php echo $attempt['combined_score']; ?></td>
                                        <td style="color:#dc3545;font-weight:700;"><?php echo $attempt['combined_total'] - $attempt['combined_score']; ?></td>
                                        <td><span class="percentage <?php echo $ovCls; ?>" style="font-weight:700;"><?php echo number_format($ovPct, 2); ?>%</span></td>
                                        <td><span class="status-badge status-<?php echo $ovStatus; ?>" style="font-weight:700;"><?php echo strtoupper($ovStatus); ?></span></td>
                                        <td>
                                            <div style="display: flex; gap: 8px;">
                                                <button onclick="viewDetails('<?php echo $gid; ?>', '<?php echo $nameEsc; ?>')" class="btn-primary" style="padding: 6px 10px; border-radius: 6px; border: none; cursor: pointer; display: flex; align-items: center; justify-content: center;" title="View Details">
                                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                                </button>
                                                <?php if ($isAdmin): ?>
                                                <button onclick="deleteGroup('<?php echo $gid; ?>', '<?php echo $nameEsc; ?>')" class="btn-delete" title="Delete">
                                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6m3 0V4a2 2 0 012-2h4a2 2 0 012 2v2M10 11v6M14 11v6"/></svg>
                                                </button>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>

                                    <!-- Hidden Child Rows (Section Details) -->
                                    <?php
                                    foreach ($sections as $sec):
                                        $cls = $sec['percentage'] >= 75 ? 'high' : ($sec['percentage'] >= 50 ? 'medium' : 'low');
                                    ?>
                                    <tr class="section-details-row-<?php echo $gid; ?>" style="display: none; background: #fafbfc; border-left: 3px solid <?php echo $borderC; ?>; border-right: 3px solid <?php echo $borderC; ?>; border-bottom: 1px solid #e9ecef;">
                                        <td></td>
                                        <td></td>
                                        <td></td>
                                        <td></td>
                                        <td></td>
                                        <td>
                                            <div style="display:flex;align-items:center;gap:6px;">
                                                <span style="background:#764ba2;color:white;padding:2px 7px;border-radius:10px;font-size:0.75em;font-weight:700;white-space:nowrap;">SEC <?php echo $sec['section_number']; ?></span>
                                                <span style="background:#f3f0ff;color:#764ba2;padding:4px 10px;border-radius:12px;font-size:0.9em;font-weight:600;"><?php echo htmlspecialchars($sec['exam_name']); ?></span>
                                            </div>
                                        </td>
                                        <td style="color:#aaa;font-size:0.85em;text-align:center;">Section Result</td>
                                        <td><?php echo $sec['total']; ?></td>
                                        <td style="color:#28a745;font-weight:600;"><?php echo $sec['correct']; ?></td>
                                        <td style="color:#dc3545;font-weight:600;"><?php echo $sec['wrong']; ?></td>
                                        <td><span class="percentage <?php echo $cls; ?>"><?php echo number_format($sec['percentage'], 2); ?>%</span></td>
                                        <td><span class="status-badge status-<?php echo strtolower($sec['status']); ?>"><?php echo $sec['status']; ?></span></td>
                                        <td></td>
                                    </tr>
                                    <?php endforeach; ?>

                                    <?php
                                    else:
                                        // Single Exam attempt (Only 1 section)
                                        $sec = $sections[0];
                                        $cls = $sec['percentage'] >= 75 ? 'high' : ($sec['percentage'] >= 50 ? 'medium' : 'low');
                                    ?>
                                    <tr data-group-id="<?php echo $gid; ?>">
                                        <td style="font-weight:600;color:#667eea;"><?php echo $sno; ?></td>
                                        <td><?php echo htmlspecialchars($date); ?></td>
                                        <td><?php echo htmlspecialchars($time); ?></td>
                                        <td style="font-weight:600;"><?php echo htmlspecialchars($attempt['student_name']); ?></td>
                                        <td><?php echo htmlspecialchars($attempt['student_email']); ?></td>
                                        <td>
                                            <span style="background:#e3f2fd;color:#1976d2;padding:4px 10px;border-radius:12px;font-size:0.9em;font-weight:600;display:inline-block;"><?php echo htmlspecialchars($sec['exam_name']); ?></span>
                                        </td>
                                        <td style="color:#999;font-style:italic;text-align:center;"><?php echo htmlspecialchars($attempt['attempt_id']); ?></td>
                                        <td><?php echo $sec['total']; ?></td>
                                        <td style="color:#28a745;font-weight:600;"><?php echo $sec['correct']; ?></td>
                                        <td style="color:#dc3545;font-weight:600;"><?php echo $sec['wrong']; ?></td>
                                        <td><span class="percentage <?php echo $cls; ?>"><?php echo number_format($sec['percentage'], 2); ?>%</span></td>
                                        <td><span class="status-badge status-<?php echo strtolower($sec['status']); ?>"><?php echo $sec['status']; ?></span></td>
                                        <td>
                                            <div style="display: flex; gap: 8px;">
                                                <button onclick="viewDetails('<?php echo $gid; ?>', '<?php echo $nameEsc; ?>')" class="btn-primary" style="padding: 6px 10px; border-radius: 6px; border: none; cursor: pointer; display: flex; align-items: center; justify-content: center;" title="View Details">
                                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                                                </button>
                                                <?php if ($isAdmin): ?>
                                                <button onclick="deleteGroup('<?php echo $gid; ?>', '<?php echo $nameEsc; ?>')" class="btn-delete" title="Delete">
                                                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M3 6h18M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6m3 0V4a2 2 0 012-2h4a2 2 0 012 2v2M10 11v6M14 11v6"/></svg>
                                                </button>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endif; ?>
                            <?php
                                    $sno++;
                                endforeach;
                            endif;
                            ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
            </div> <!-- End of section-results -->

            <!-- Users Section Tab Content (Only for Admins) -->
            <?php if ($isAdmin): ?>
            <div id="section-users" style="display: none;">
                <div style="background: #f8f9fa; border-radius: 15px; padding: 25px; margin-bottom: 30px; border: 1px solid #e2e8f0; box-shadow: 0 4px 12px rgba(0,0,0,0.05);">
                    <h2 style="color: #2d3748; margin-bottom: 20px; display: flex; align-items: center; gap: 10px;">
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path>
                            <circle cx="9" cy="7" r="4"></circle>
                            <path d="M23 21v-2a4 4 0 0 0-3-3.87"></path>
                            <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                        </svg>
                        User Access Control
                    </h2>
                    
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 30px; align-items: start;">
                        <!-- Create User Form -->
                        <div style="background: white; padding: 25px; border-radius: 12px; border: 2px solid #667eea; box-shadow: 0 4px 15px rgba(0,0,0,0.05);">
                            <h3 style="color:#667eea; margin-bottom:15px; font-weight:700;">Create Access User</h3>
                            <form id="createUserForm" onsubmit="createUser(event)">
                                <div style="margin-bottom: 15px;">
                                    <label style="display:block; font-weight:600; font-size:0.9em; margin-bottom:6px; color:#4a5568;">Username</label>
                                    <input type="text" id="newUsername" name="username" required placeholder="Enter username" style="width:100%; padding:12px; border:1.5px solid #e2e8f0; border-radius:8px; font-size:0.95em; outline:none; transition:border-color 0.2s;">
                                </div>
                                <div style="margin-bottom: 15px;">
                                    <label style="display:block; font-weight:600; font-size:0.9em; margin-bottom:6px; color:#4a5568;">Password</label>
                                    <input type="password" id="newPassword" name="password" required placeholder="Enter password" style="width:100%; padding:12px; border:1.5px solid #e2e8f0; border-radius:8px; font-size:0.95em; outline:none; transition:border-color 0.2s;">
                                </div>
                                <div style="margin-bottom: 20px;">
                                    <label style="display:block; font-weight:600; font-size:0.9em; margin-bottom:6px; color:#4a5568;">User Role</label>
                                    <select id="newUserRole" name="role" style="width:100%; padding:12px; border:1.5px solid #e2e8f0; border-radius:8px; font-size:0.95em; outline:none; background:white;">
                                        <option value="viewer">Viewer (Can see results only)</option>
                                        <option value="admin">Administrator (Full control)</option>
                                    </select>
                                </div>
                                <button type="submit" class="btn btn-primary" style="width: 100%; padding: 14px; font-weight:700; border-radius:8px;">Create User Account</button>
                            </form>
                            <div id="createUserStatus" style="margin-top:15px;"></div>
                        </div>
                        
                        <!-- Existing Users List -->
                        <div style="background: white; padding: 25px; border-radius: 12px; border: 1px solid #e2e8f0; box-shadow: 0 4px 15px rgba(0,0,0,0.02);">
                            <h3 style="color:#2d3748; margin-bottom:15px; font-weight:700;">Active Accounts</h3>
                            <div style="max-height: 320px; overflow-y: auto;">
                                <table style="width: 100%; border-collapse: collapse; min-width: auto; font-size: 0.95em;">
                                    <thead>
                                        <tr style="background:#f8f9fa; color:#4a5568; border-bottom: 2px solid #edf2f7;">
                                            <th style="padding: 12px; text-align: left; font-weight:600;">Username</th>
                                            <th style="padding: 12px; text-align: left; font-weight:600;">Role</th>
                                            <th style="padding: 12px; text-align: center; font-weight:600;">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody id="usersListBody">
                                        <?php
                                        $db = getDB();
                                        if ($db) {
                                            $users = $db->query("SELECT id, username, role FROM admins ORDER BY username ASC")->fetchAll();
                                            foreach ($users as $u) {
                                                $uid = $u['id'];
                                                $uName = htmlspecialchars($u['username']);
                                                $uRole = htmlspecialchars($u['role']);
                                                $isSelf = ($uName === $_SESSION['admin_username']);
                                                $isDefault = ($uName === 'admin');
                                                $badgeStyle = $uRole === 'admin' 
                                                    ? 'background:#e3f2fd; color:#0d47a1; padding:4px 10px; border-radius:12px; font-weight:700; font-size:0.8em; display:inline-block;' 
                                                    : 'background:#f7fafc; color:#4a5568; padding:4px 10px; border-radius:12px; font-weight:700; font-size:0.8em; display:inline-block; border:1px solid #edf2f7;';
                                                
                                                echo "<tr>";
                                                echo "<td style='padding:12px; border-bottom:1px solid #edf2f7; font-weight:600; color:#2d3748;'>$uName " . ($isSelf ? " <small style='color:#667eea;'>(You)</small>" : "") . "</td>";
                                                echo "<td style='padding:12px; border-bottom:1px solid #edf2f7;'><span style='$badgeStyle'>" . strtoupper($uRole) . "</span></td>";
                                                echo "<td style='padding:12px; border-bottom:1px solid #edf2f7; text-align:center;'>";
                                                if (!$isDefault && !$isSelf) {
                                                    echo "<button onclick='deleteUser($uid, \"$uName\")' class='btn-delete' style='padding:8px; border-radius:8px; display:inline-flex; align-items:center; justify-content:center; width:34px; height:34px;' title='Delete User'>";
                                                    echo "<svg width='14' height='14' viewBox='0 0 24 24' fill='none' stroke='currentColor' stroke-width='2'><path d='M3 6h18M19 6v14a2 2 0 01-2 2H7a2 2 0 01-2-2V6m3 0V4a2 2 0 012-2h4a2 2 0 012 2v2M10 11v6M14 11v6'/></svg>";
                                                    echo "</button>";
                                                } else {
                                                    echo "<span style='color:#a0aec0; font-size:0.85em; font-style:italic; font-weight:500;'>System Locked</span>";
                                                }
                                                echo "</td>";
                                                echo "</tr>";
                                            }
                                        }
                                        ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Details Modal UI -->
    <div id="detailsModalOverlay" class="modal-overlay">
        <div class="modal-content">
            <h2 id="detailsModalTitle" style="margin-bottom: 15px; color: #2d3748;">Exam Details</h2>
            <div id="detailsModalBody" style="overflow-y: auto; text-align: left; padding-right: 10px; flex: 1;">
                Loading...
            </div>
            <div style="text-align: right; margin-top: 20px; padding-top: 15px; border-top: 1px solid #e9ecef;">
                <button class="btn btn-secondary" onclick="closeDetailsModal()">Close</button>
            </div>
        </div>
    </div>

    <script>
        function switchTab(tabId) {
            // Hide all tab sections
            document.getElementById('section-results').style.display = 'none';
            if (document.getElementById('section-management')) {
                document.getElementById('section-management').style.display = 'none';
            }
            if (document.getElementById('section-users')) {
                document.getElementById('section-users').style.display = 'none';
            }
            
            // Remove active status from all tab buttons
            document.querySelectorAll('.tab-btn').forEach(btn => {
                btn.classList.remove('active');
                btn.style.color = '#718096';
                btn.style.borderBottom = '4px solid transparent';
            });
            
            // Show selected tab section
            document.getElementById('section-' + tabId).style.display = 'block';
            
            // Activate selected tab button
            const activeBtn = document.getElementById('tab-btn-' + tabId);
            activeBtn.classList.add('active');
            activeBtn.style.color = '#667eea';
            activeBtn.style.borderBottom = '4px solid #667eea';
        }

        <?php if ($isAdmin): ?>
        function createUser(e) {
            e.preventDefault();
            const usernameInput = document.getElementById('newUsername');
            const passwordInput = document.getElementById('newPassword');
            const roleSelect = document.getElementById('newUserRole');
            const statusDiv = document.getElementById('createUserStatus');
            
            statusDiv.innerHTML = '<div style="color: #666; font-size:0.9em;">Creating user...</div>';
            
            const formData = new URLSearchParams();
            formData.append('action', 'create');
            formData.append('username', usernameInput.value);
            formData.append('password', passwordInput.value);
            formData.append('role', roleSelect.value);
            
            fetch('manage_users_action.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: formData
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    statusDiv.innerHTML = `<div style="color: green; font-size:0.95em; font-weight:600;">✓ ${data.message}</div>`;
                    usernameInput.value = '';
                    passwordInput.value = '';
                    setTimeout(() => location.reload(), 1500);
                } else {
                    statusDiv.innerHTML = `<div style="color: red; font-size:0.95em; font-weight:600;">✗ ${data.message}</div>`;
                }
            })
            .catch(err => {
                statusDiv.innerHTML = `<div style="color: red; font-size:0.95em; font-weight:600;">✗ Error: ${err}</div>`;
            });
        }
        
        function deleteUser(userId, username) {
            if (!confirm(`Are you sure you want to delete user "${username}"?\n\nThis will revoke their results access.`)) {
                return;
            }
            
            const formData = new URLSearchParams();
            formData.append('action', 'delete');
            formData.append('user_id', userId);
            
            fetch('manage_users_action.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: formData
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    alert(`User "${username}" deleted successfully.`);
                    location.reload();
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(err => alert('Error deleting user: ' + err));
        }
        <?php endif; ?>

        function toggleSections(groupId) {
            const rows = document.querySelectorAll('.section-details-row-' + groupId);
            const toggleBtn = document.getElementById('toggle-btn-' + groupId);
            if (rows.length === 0) return;
            
            const isHidden = rows[0].style.display === 'none';
            
            rows.forEach(row => {
                row.style.display = isHidden ? '' : 'none';
            });
            
            if (toggleBtn) {
                toggleBtn.innerHTML = isHidden 
                    ? '▼ Hide Sections' 
                    : '▶ View Sections (' + rows.length + ')';
            }
        }

        // Set the question mode dropdown to current mode on page load
        document.addEventListener('DOMContentLoaded', function() {
            const currentMode = '<?php echo $currentMode ?? 'random'; ?>';
            const modeDropdown = document.getElementById('questionMode');
            if (modeDropdown) {
                modeDropdown.value = currentMode;
            }
        });

        function filterTable() {
            const searchInput = document.getElementById('searchInput').value.toLowerCase();
            const examFilter = document.getElementById('examFilter').value.toLowerCase();
            const statusFilter = document.getElementById('statusFilter').value.toUpperCase();
            const dateFilter = document.getElementById('dateFilter').value;

            const table = document.getElementById('resultsTable');
            const rows = table.getElementsByTagName('tbody')[0].getElementsByTagName('tr');
            
            // Map to store visibility status of parent groups
            const parentVisibility = {};

            // First pass: determine visibility of parent/single rows and apply filters
            for (let i = 0; i < rows.length; i++) {
                const row = rows[i];
                
                // If it's a detail row, skip first pass
                if (row.className && row.className.startsWith('section-details-row-')) {
                    continue;
                }
                
                const groupId = row.getAttribute('data-group-id');
                const date = row.cells[1].textContent;
                const name = row.cells[3].textContent.toLowerCase();
                const email = row.cells[4].textContent.toLowerCase();
                const examName = row.cells[5].textContent.toLowerCase();
                const status = row.cells[11] ? row.cells[11].textContent.toUpperCase().trim() : '';

                let showRow = true;

                // Search filter (Name/Email)
                if (searchInput && !name.includes(searchInput) && !email.includes(searchInput)) {
                    showRow = false;
                }

                // Exam filter
                if (examFilter && !examName.includes(examFilter)) {
                    showRow = false;
                }

                // Status filter
                if (statusFilter && !status.includes(statusFilter)) {
                    showRow = false;
                }

                // Date filter
                if (dateFilter && date !== dateFilter) {
                    showRow = false;
                }

                row.style.display = showRow ? '' : 'none';
                if (groupId) {
                    parentVisibility[groupId] = showRow;
                }
            }
            
            // Second pass: handle detail rows based on parent visibility and toggle state
            for (let i = 0; i < rows.length; i++) {
                const row = rows[i];
                if (row.className && row.className.startsWith('section-details-row-')) {
                    // Extract group ID from class name
                    const match = row.className.match(/section-details-row-(.+)/);
                    if (match) {
                        const groupId = match[1];
                        const isParentVisible = parentVisibility[groupId];
                        const toggleBtn = document.getElementById('toggle-btn-' + groupId);
                        const isExpanded = toggleBtn && toggleBtn.innerHTML.includes('Hide');
                        
                        if (isParentVisible && isExpanded) {
                            row.style.display = '';
                        } else {
                            row.style.display = 'none';
                        }
                    }
                }
            }
        }

        function deleteGroup(groupId, studentName) {
            if (!confirm(`Delete the result for "${studentName}"?\n\nThis cannot be undone.`)) return;

            const button = document.querySelector(`tr[data-group-id="${groupId}"] .btn-delete`);
            if (!button) return;
            const originalHTML = button.innerHTML;
            button.innerHTML = '...';
            button.disabled = true;

            const body = 'attempt_id=' + encodeURIComponent(groupId);

            fetch('delete_result.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: body
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) {
                    const domRows = document.querySelectorAll(`tr[data-group-id="${groupId}"]`);
                    domRows.forEach(row => {
                        row.style.backgroundColor = '#f8d7da';
                        row.style.transition = 'all 0.3s';
                    });
                    setTimeout(() => {
                        domRows.forEach(row => { row.style.opacity = '0'; });
                        setTimeout(() => {
                            domRows.forEach(row => row.remove());
                            updateSerialNumbers();
                            const totalElement = document.querySelector('.stat-number');
                            if (totalElement) totalElement.textContent = parseInt(totalElement.textContent) - 1;
                            if (document.querySelector('#resultsTable tbody').children.length === 0) {
                                location.reload();
                            }
                        }, 300);
                    }, 300);
                } else {
                    alert('Error deleting: ' + (data.message || 'Unknown error'));
                    button.innerHTML = originalHTML;
                    button.disabled = false;
                }
            })
            .catch(err => {
                alert('Error: ' + err);
                button.innerHTML = originalHTML;
                button.disabled = false;
            });
        }

        function updateSerialNumbers() {
            const rows = document.querySelectorAll('#resultsTable tbody tr');
            let sno = 1;
            let currentGroup = null;

            rows.forEach((row, index) => {
                const firstCell = row.cells[0];
                // Only update if it's not part of a rowspan (check if cell exists and is visible)
                if (firstCell && firstCell.style.display !== 'none' && !firstCell.hasAttribute('rowspan-child')) {
                    if (firstCell.hasAttribute('rowspan')) {
                        // This is a multi-section group
                        firstCell.textContent = sno;
                        sno++;
                    } else {
                        // Single result
                        firstCell.textContent = sno;
                        sno++;
                    }
                }
            });
        }

        // Question Management Functions
        document.getElementById('uploadForm').addEventListener('submit', function(e) {
            e.preventDefault();

            const fileInput = document.getElementById('csvFile');
            const statusDiv = document.getElementById('uploadStatus');

            if (!fileInput.files[0]) {
                statusDiv.innerHTML = '<div style="padding: 15px; background: #f8d7da; color: #721c24; border-radius: 8px;">Please select a CSV file</div>';
                return;
            }

            statusDiv.innerHTML = '<div style="padding: 15px; background: #d1ecf1; color: #0c5460; border-radius: 8px;">Uploading and verifying...</div>';

            const formData = new FormData();
            formData.append('csv_file', fileInput.files[0]);

            fetch('upload_questions.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    statusDiv.innerHTML = `
                        <div style="padding: 15px; background: #d4edda; color: #155724; border-radius: 8px;">
                            <strong>✓ Success!</strong><br>
                            <strong>Exam Name:</strong> ${data.exam_name}<br>
                            <strong>Total Questions:</strong> ${data.question_count}<br>
                            <em>Refreshing page...</em>
                        </div>
                    `;
                    setTimeout(() => location.reload(), 2000);
                } else {
                    let errorMsg = `<strong>✗ Upload Failed</strong><br>${data.message}`;
                    if (data.errors && data.errors.length > 0) {
                        errorMsg += '<br><br><strong>Header Errors:</strong><ul style="margin: 10px 0 0 20px;">';
                        data.errors.forEach(err => {
                            errorMsg += `<li>${err}</li>`;
                        });
                        errorMsg += '</ul>';
                    }
                    statusDiv.innerHTML = `<div style="padding: 15px; background: #f8d7da; color: #721c24; border-radius: 8px;">${errorMsg}</div>`;
                }
            })
            .catch(error => {
                statusDiv.innerHTML = `<div style="padding: 15px; background: #f8d7da; color: #721c24; border-radius: 8px;"><strong>✗ Error:</strong> ${error}</div>`;
            });
        });

        function activateSelectedExam() {
            // Get all checked sections
            const checkboxes = document.querySelectorAll('.section-checkbox:checked');

            if (checkboxes.length === 0) {
                alert('Please select at least one exam to activate');
                return;
            }

            // Collect selected sections
            const sections = [];
            checkboxes.forEach((checkbox, index) => {
                const examId = checkbox.id.replace('exam_', '');
                const modeSelect = document.getElementById(`mode_${examId}`);

                sections.push({
                    filename: checkbox.dataset.file,
                    examName: checkbox.dataset.examName,
                    totalQuestions: checkbox.dataset.questions,
                    numToShow: checkbox.dataset.numToShow,
                    passPercentage: checkbox.dataset.pass,
                    mode: modeSelect.value
                });
            });

            // Build confirmation message
            let confirmMsg = sections.length === 1
                ? 'Activate Single Section Exam?\n\n'
                : 'Activate Multi-Section Exam with ' + sections.length + ' sections?\n\n';

            sections.forEach((section, index) => {
                const modeText = section.mode === 'all'
                    ? 'All ' + section.totalQuestions + ' Questions'
                    : 'Random ' + section.numToShow + ' Questions';
                confirmMsg += 'Section ' + (index + 1) + ': ' + section.examName + ' (' + modeText + ')\n';
            });

            if (sections.length > 1) {
                confirmMsg += '\nStudents will complete sections in order.\n';
            }
            confirmMsg += '\nProceed?';

            if (!confirm(confirmMsg)) {
                return;
            }

            // Prepare sections data - ensure clean data without special characters
            const sectionsData = {};
            sections.forEach((section, index) => {
                sectionsData['section' + (index + 1)] = {
                    filename: section.filename,
                    examName: section.examName,
                    totalQuestions: section.totalQuestions,
                    numToShow: section.numToShow,
                    passPercentage: section.passPercentage,
                    mode: section.mode
                };
            });

            const configData = JSON.stringify({
                type: sections.length === 1 ? 'single' : 'multi-section',
                sectionCount: sections.length,
                sections: sectionsData
            });

            fetch('set_active_exam.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'config=' + encodeURIComponent(configData)
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error('Network response was not ok');
                }
                return response.text();
            })
            .then(text => {
                try {
                    return JSON.parse(text);
                } catch (e) {
                    console.error('JSON Parse Error:', e);
                    console.error('Response text:', text);
                    throw new Error('Invalid JSON response: ' + text.substring(0, 100));
                }
            })
            .then(data => {
                if (data.success) {
                    // Update the active exam display without reloading
                    const displayDiv = document.getElementById('activeExamDisplay');

                    // Build display HTML
                    let displayHTML = '<div>';
                    if (sections.length === 1) {
                        const section = sections[0];
                        const modeText = section.mode === 'all' ? 'All Questions' : 'Random Questions';
                        displayHTML += `
                            <div style="color: #1565c0; font-size: 0.9em; margin-bottom: 5px;">Currently Active Exam:</div>
                            <div style="color: #0d47a1; font-size: 1.3em; font-weight: 700;">${section.examName}</div>
                            <div style="color: #1976d2; font-size: 0.95em; margin-top: 5px;">
                                ${section.mode === 'all' ? section.totalQuestions : section.numToShow} Questions • ${section.passPercentage}% Pass Mark • <strong>${modeText}</strong>
                            </div>
                        `;
                    } else {
                        displayHTML += '<div style="color: #1565c0; font-size: 0.9em; margin-bottom: 5px;">Currently Active Multi-Section Exam (' + sections.length + ' sections):</div>';
                        sections.forEach((section, index) => {
                            const modeText = section.mode === 'all' ? 'All Questions' : 'Random';
                            displayHTML += '<div style="color: #0d47a1; font-size: 1em; font-weight: 700; margin-top: 5px;">';
                            displayHTML += 'Section ' + (index + 1) + ': ' + section.examName + ' (' + modeText + ')';
                            displayHTML += '</div>';
                        });
                    }
                    displayHTML += '</div>';
                    displayHTML += `
                        <div>
                            <span style="background: #28a745; color: white; padding: 8px 20px; border-radius: 20px; font-size: 1em; font-weight: 700; box-shadow: 0 4px 10px rgba(40,167,69,0.3);">
                                ACTIVE
                            </span>
                        </div>
                    `;

                    displayDiv.innerHTML = displayHTML;

                    // Show success message
                    let successMsg = sections.length === 1
                        ? `Exam Activated!\n\n${sections[0].examName}`
                        : `Multi-Section Exam Activated with ${sections.length} sections!`;
                    alert(successMsg);
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => alert('Error: ' + error));
        }

        function deleteExamFile(filename, examName) {
            if (!confirm(`Delete exam "${examName}"?\n\nThis will permanently remove the exam file. This action cannot be undone.`)) {
                return;
            }

            fetch('delete_exam.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: `filename=${encodeURIComponent(filename)}`
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert(`"${examName}" has been deleted successfully.`);
                    location.reload();
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => alert('Error: ' + error));
        }

        function deleteSelectedExam() {
            const select = document.getElementById('examSelector1');
            const option = select.options[select.selectedIndex];
            const filename = select.value;
            const examName = option.dataset.examName;

            if (!filename) {
                alert('Please select an exam');
                return;
            }

            deleteExamFile(filename, examName);
        }

        function toggleSectionDetails(groupId) {
            const rows = document.querySelectorAll('.section-row.' + groupId);
            const icon = document.querySelector('.collapse-icon-' + groupId);

            rows.forEach(row => {
                if (row.style.display === 'none') {
                    row.style.display = '';
                    icon.textContent = '▼';
                } else {
                    row.style.display = 'none';
                    icon.textContent = '▶';
                }
            });
        }

        // View Details Modal Logic
        function viewDetails(attemptId, studentName) {
            document.getElementById('detailsModalTitle').textContent = `Exam Details: ${studentName}`;
            const body = document.getElementById('detailsModalBody');
            body.innerHTML = '<div style="text-align:center; padding: 40px; color: #666;">Loading questions and answers...</div>';
            document.getElementById('detailsModalOverlay').classList.add('show');

            fetch(`get_attempt_details.php?attempt_id=${encodeURIComponent(attemptId)}`)
                .then(r => r.json())
                .then(data => {
                    if (!data.success) {
                        body.innerHTML = `<div style="color:red; text-align:center; padding: 20px;">Error: ${data.message}</div>`;
                        return;
                    }
                    if (data.data.length === 0) {
                        body.innerHTML = '<div style="text-align:center; padding: 40px; color: #666;">No detailed answers were recorded for this older exam attempt.</div>';
                        return;
                    }
                    let html = '';
                    let currentSection = 0;
                    data.data.forEach(row => {
                        if (row.section_number !== currentSection) {
                            currentSection = row.section_number;
                            html += `<h3 style="color:#667eea; margin: 25px 0 15px 0; border-bottom: 2px solid #e9ecef; padding-bottom: 8px;">Section ${currentSection}</h3>`;
                        }
                        const isCorrect = row.is_correct == 1;
                        const cardClass = isCorrect ? 'correct' : 'wrong';
                        const studentAnsClass = isCorrect ? 'qa-a-correct' : 'qa-a-student wrong-text';
                        const studentAnsText = row.student_answer ? row.student_answer : '<em>[Unattempted]</em>';
                        html += `
                            <div class="qa-card ${cardClass}">
                                <div class="qa-q">Q${row.question_number}. ${row.question_text}</div>
                                <div class="qa-a"><strong>Student Answer:</strong> <span class="${studentAnsClass}">${studentAnsText}</span></div>
                                ${!isCorrect ? `<div class="qa-a"><strong>Correct Answer:</strong> <span class="qa-a-correct">${row.correct_answer}</span></div>` : ''}
                            </div>
                        `;
                    });
                    body.innerHTML = html;
                }).catch(err => { body.innerHTML = `<div style="color:red; text-align:center; padding: 20px;">Network error loading details.</div>`; });
        }
        function closeDetailsModal() { document.getElementById('detailsModalOverlay').classList.remove('show'); }

        function toggleSection(sectionId) {
            const section = document.getElementById(sectionId);
            const icon = document.getElementById(sectionId + '-icon');

            if (section.style.display === 'none') {
                section.style.display = 'block';
                icon.textContent = '▼';
            } else {
                section.style.display = 'none';
                icon.textContent = '▶';
            }
        }

        // Print styles
        const style = document.createElement('style');
        style.textContent = `
            @media print {
                body {
                    background: white;
                    padding: 0;
                }
                .container {
                    box-shadow: none;
                }
                .action-buttons, .filters, .tab-container, button[id*="toggle-btn-"] {
                    display: none !important;
                }
                #section-management, #section-users {
                    display: none !important;
                }
                #section-results {
                    display: block !important;
                }
                tr[class*="section-details-row-"] {
                    display: table-row !important;
                }
                .header {
                    background: #667eea !important;
                    -webkit-print-color-adjust: exact;
                    print-color-adjust: exact;
                }
                table {
                    page-break-inside: auto;
                }
                tr {
                    page-break-inside: avoid;
                    page-break-after: auto;
                }
            }
        `;
        document.head.appendChild(style);
    </script>
</body>
</html>
