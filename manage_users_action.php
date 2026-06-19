<?php
session_start();
require_once 'db_config.php';

header('Content-Type: application/json');

// Check if logged in and is admin (viewers cannot manage users!)
if (!isset($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('HTTP/1.1 401 Unauthorized');
    echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
    exit;
}

if (!isset($_SESSION['admin_role']) || $_SESSION['admin_role'] !== 'admin') {
    header('HTTP/1.1 403 Forbidden');
    echo json_encode(['success' => false, 'message' => 'Forbidden: Admin role required.']);
    exit;
}

$db = getDB();
if (!$db) {
    echo json_encode(['success' => false, 'message' => 'Database connection failed.']);
    exit;
}

$action = $_POST['action'] ?? '';

if ($action === 'create') {
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $role = trim($_POST['role'] ?? 'viewer');

    if (empty($username) || empty($password)) {
        echo json_encode(['success' => false, 'message' => 'Username and password cannot be empty.']);
        exit;
    }

    if ($role !== 'admin' && $role !== 'viewer') {
        $role = 'viewer';
    }

    try {
        // Check if username already exists
        $stmt = $db->prepare("SELECT COUNT(*) FROM admins WHERE username = ?");
        $stmt->execute([$username]);
        if ($stmt->fetchColumn() > 0) {
            echo json_encode(['success' => false, 'message' => 'Username already exists.']);
            exit;
        }

        // Insert new user
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        $insert = $db->prepare("INSERT INTO admins (username, password, role) VALUES (?, ?, ?)");
        $insert->execute([$username, $hashedPassword, $role]);

        echo json_encode(['success' => true, 'message' => 'User created successfully.']);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
    }
    exit;
}

if ($action === 'delete') {
    $userId = intval($_POST['user_id'] ?? 0);

    if ($userId <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid User ID.']);
        exit;
    }

    try {
        // Fetch user details first
        $stmt = $db->prepare("SELECT * FROM admins WHERE id = ?");
        $stmt->execute([$userId]);
        $user = $stmt->fetch();

        if (!$user) {
            echo json_encode(['success' => false, 'message' => 'User not found.']);
            exit;
        }

        // Prevent deleting default 'admin' user
        if ($user['username'] === 'admin') {
            echo json_encode(['success' => false, 'message' => 'The default super admin account cannot be deleted.']);
            exit;
        }

        // Prevent deleting currently logged-in user
        if ($user['username'] === $_SESSION['admin_username']) {
            echo json_encode(['success' => false, 'message' => 'You cannot delete your own currently logged-in account.']);
            exit;
        }

        // Delete user
        $delete = $db->prepare("DELETE FROM admins WHERE id = ?");
        $delete->execute([$userId]);

        echo json_encode(['success' => true, 'message' => 'User deleted successfully.']);
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
    }
    exit;
}

echo json_encode(['success' => false, 'message' => 'Invalid action.']);
?>
