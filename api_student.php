<?php
// Student API Endpoints
require_once 'config.php';

ensureStudentAccountSchema();

$request_method = $_SERVER['REQUEST_METHOD'];
$action = isset($_GET['action']) ? $_GET['action'] : '';

switch ($action) {
    case 'login':
        if ($request_method === 'POST') {
            studentLogin();
        }
        break;

    case 'register':
        if ($request_method === 'POST') {
            studentRegister();
        }
        break;

    case 'get_profile':
        if ($request_method === 'GET') {
            getStudentProfile();
        }
        break;

    case 'update_profile':
        if ($request_method === 'POST') {
            updateStudentProfile();
        }
        break;

    case 'reset_password':
        // Legacy reset endpoint (kept for backward compatibility).
        if ($request_method === 'POST') {
            resetStudentPassword();
        }
        break;

    case 'request_password_reset':
        if ($request_method === 'POST') {
            requestPasswordReset();
        }
        break;

    case 'validate_reset_token':
        if ($request_method === 'GET') {
            validateResetToken();
        }
        break;

    case 'confirm_reset_password':
        if ($request_method === 'POST') {
            confirmResetPassword();
        }
        break;

    case 'get_all':
        if ($request_method === 'GET') {
            getAllStudents();
        }
        break;

    case 'get_attendance':
        if ($request_method === 'GET') {
            getStudentAttendance();
        }
        break;

    case 'mark_attendance':
        if ($request_method === 'POST') {
            markStudentAttendance();
        }
        break;

    case 'get_announcements':
        if ($request_method === 'GET') {
            getAnnouncements();
        }
        break;

    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
        break;
}

function ensureStudentAccountSchema() {
    global $conn;

    // Add student email column if missing.
    if (!columnExists('students', 'email')) {
        $conn->query("ALTER TABLE students ADD COLUMN email VARCHAR(190) NULL AFTER username");
    }
    if (!columnExists('students', 'is_dropped')) {
        $conn->query("ALTER TABLE students ADD COLUMN is_dropped TINYINT(1) NOT NULL DEFAULT 0 AFTER photo");
    }
    if (!columnExists('students', 'dropped_notified_at')) {
        $conn->query("ALTER TABLE students ADD COLUMN dropped_notified_at DATETIME NULL AFTER is_dropped");
    }

    // Create unique email index only once.
    if (!indexExists('students', 'students_email_unique')) {
        $conn->query("CREATE UNIQUE INDEX students_email_unique ON students (email)");
    }

    $conn->query("CREATE TABLE IF NOT EXISTS password_reset_tokens (
        id INT AUTO_INCREMENT PRIMARY KEY,
        student_id INT NOT NULL,
        token_hash VARCHAR(64) NOT NULL,
        expires_at DATETIME NOT NULL,
        used_at DATETIME NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_token_hash (token_hash),
        INDEX idx_student_id (student_id),
        FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function columnExists($table, $column) {
    global $conn;
    $table_safe = $conn->real_escape_string($table);
    $column_safe = $conn->real_escape_string($column);
    $res = $conn->query("SHOW COLUMNS FROM `$table_safe` LIKE '$column_safe'");
    return $res && $res->num_rows > 0;
}

function indexExists($table, $index_name) {
    global $conn;
    $table_safe = $conn->real_escape_string($table);
    $index_safe = $conn->real_escape_string($index_name);
    $res = $conn->query("SHOW INDEX FROM `$table_safe` WHERE Key_name = '$index_safe'");
    return $res && $res->num_rows > 0;
}

function ensureAnnouncementsTable() {
    global $conn;

    $sql = "CREATE TABLE IF NOT EXISTS announcements (
                id INT AUTO_INCREMENT PRIMARY KEY,
                title VARCHAR(255) NOT NULL,
                message TEXT NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
    $conn->query($sql);
}

function getAnnouncements() {
    global $conn;

    ensureAnnouncementsTable();
    $sql = "SELECT id, title, message, created_at, updated_at
            FROM announcements
            ORDER BY updated_at DESC, created_at DESC, id DESC";
    $result = $conn->query($sql);

    $announcements = [];
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $announcements[] = $row;
        }
    }

    echo json_encode(['success' => true, 'announcements' => $announcements]);
}

function studentLogin() {
    global $conn;

    $data = json_decode(file_get_contents("php://input"), true);
    $username = isset($data['username']) ? trim($data['username']) : '';
    $password = isset($data['password']) ? $data['password'] : '';

    if ($username === '' || $password === '') {
        echo json_encode(['success' => false, 'message' => 'Username and password required']);
        return;
    }

    // Support both legacy plain-text passwords and MD5-hashed passwords.
    $sql = "SELECT id, username, email, student_id, first_name, last_name, program, year_level, section, semester, gender, contact, address, photo, is_dropped
            FROM students
            WHERE username = ? AND (password = ? OR password = MD5(?))
            LIMIT 1";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        echo json_encode(['success' => false, 'message' => 'Login failed: ' . $conn->error]);
        return;
    }
    $stmt->bind_param("sss", $username, $password, $password);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result && $result->num_rows > 0) {
        $student = $result->fetch_assoc();
        $stmt->close();

        if (intval($student['is_dropped'] ?? 0) === 1) {
            echo json_encode([
                'success' => false,
                'message' => 'Your account is marked as dropped due to accumulated absences. Please contact the school registrar.'
            ]);
            return;
        }

        echo json_encode(['success' => true, 'message' => 'Login successful', 'student' => $student]);
    } else {
        $stmt->close();
        echo json_encode(['success' => false, 'message' => 'Invalid username or password']);
    }
}

function studentRegister() {
    global $conn;

    $data = json_decode(file_get_contents("php://input"), true);
    if (!is_array($data)) {
        echo json_encode(['success' => false, 'message' => 'Invalid request payload']);
        return;
    }

    $username = isset($data['username']) ? trim($data['username']) : '';
    $password = isset($data['password']) ? $data['password'] : '';
    $email = isset($data['email']) ? trim($data['email']) : '';
    $student_id = isset($data['studentId']) ? trim($data['studentId']) : '';
    $first_name = isset($data['firstName']) ? trim($data['firstName']) : '';
    $last_name = isset($data['lastName']) ? trim($data['lastName']) : '';
    $program = isset($data['program']) ? trim($data['program']) : '';
    $year_level = isset($data['yearLevel']) ? trim($data['yearLevel']) : '';
    $section = isset($data['section']) ? trim($data['section']) : '';
    $semester = isset($data['semester']) ? trim($data['semester']) : '';
    $gender = isset($data['gender']) ? trim($data['gender']) : '';
    $contact = isset($data['contact']) ? trim($data['contact']) : '';
    $address = isset($data['address']) ? trim($data['address']) : '';
    $photo = isset($data['photo']) ? $data['photo'] : null;

    if ($username === '' || $password === '' || $student_id === '' || $first_name === '' || $last_name === '' || $email === '') {
        echo json_encode(['success' => false, 'message' => 'Missing required fields']);
        return;
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['success' => false, 'message' => 'Invalid email format']);
        return;
    }

    try {
        $check_sql = "SELECT id FROM students WHERE student_id = ? OR username = ? OR email = ? LIMIT 1";
        $check_stmt = $conn->prepare($check_sql);
        if (!$check_stmt) {
            throw new Exception('Prepare failed (check): ' . $conn->error);
        }
        $check_stmt->bind_param("sss", $student_id, $username, $email);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        if ($check_result && $check_result->num_rows > 0) {
            $check_stmt->close();
            echo json_encode(['success' => false, 'message' => 'Student ID, username, or email already exists']);
            return;
        }
        $check_stmt->close();

        $password_hash = md5($password);
        $photo_data = null;
        if (is_string($photo) && $photo !== '' && strlen($photo) <= 2 * 1024 * 1024) {
            $photo_data = $photo;
        }

        if ($photo_data === null) {
            $insert_sql = "INSERT INTO students (username, email, password, student_id, first_name, last_name, program, year_level, section, semester, gender, contact, address)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $insert_stmt = $conn->prepare($insert_sql);
            if (!$insert_stmt) {
                throw new Exception('Prepare failed (insert no-photo): ' . $conn->error);
            }
            $insert_stmt->bind_param(
                "sssssssssssss",
                $username,
                $email,
                $password_hash,
                $student_id,
                $first_name,
                $last_name,
                $program,
                $year_level,
                $section,
                $semester,
                $gender,
                $contact,
                $address
            );
        } else {
            $insert_sql = "INSERT INTO students (username, email, password, student_id, first_name, last_name, program, year_level, section, semester, gender, contact, address, photo)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
            $insert_stmt = $conn->prepare($insert_sql);
            if (!$insert_stmt) {
                throw new Exception('Prepare failed (insert with-photo): ' . $conn->error);
            }
            $insert_stmt->bind_param(
                "ssssssssssssss",
                $username,
                $email,
                $password_hash,
                $student_id,
                $first_name,
                $last_name,
                $program,
                $year_level,
                $section,
                $semester,
                $gender,
                $contact,
                $address,
                $photo_data
            );
        }

        if (!$insert_stmt->execute()) {
            throw new Exception('Registration failed: ' . $insert_stmt->error);
        }
        $student_db_id = (int)$insert_stmt->insert_id;
        $insert_stmt->close();

        $attendance_sql = "INSERT INTO attendance_summary (student_id, present, absent, excuse) VALUES (?, 0, 0, 0)";
        $attendance_stmt = $conn->prepare($attendance_sql);
        if ($attendance_stmt) {
            $attendance_stmt->bind_param("i", $student_db_id);
            $attendance_stmt->execute();
            $attendance_stmt->close();
        }

        echo json_encode(['success' => true, 'message' => 'Registration successful', 'student_id' => $student_db_id]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function getStudentProfile() {
    global $conn;

    $student_id = isset($_GET['student_id']) ? intval($_GET['student_id']) : 0;
    if ($student_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid student ID']);
        return;
    }

    $sql = "SELECT s.*, a.present, a.absent, a.excuse
            FROM students s
            LEFT JOIN attendance_summary a ON s.id = a.student_id
            WHERE s.id = $student_id";
    $result = $conn->query($sql);

    if ($result && $result->num_rows > 0) {
        $student = $result->fetch_assoc();
        echo json_encode(['success' => true, 'student' => $student]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Student not found']);
    }
}

function updateStudentProfile() {
    global $conn;

    $data = json_decode(file_get_contents("php://input"), true);
    $student_id = isset($data['id']) ? intval($data['id']) : 0;
    $first_name = isset($data['firstName']) ? $conn->real_escape_string($data['firstName']) : '';
    $last_name = isset($data['lastName']) ? $conn->real_escape_string($data['lastName']) : '';
    $contact = isset($data['contact']) ? $conn->real_escape_string($data['contact']) : '';
    $address = isset($data['address']) ? $conn->real_escape_string($data['address']) : '';

    if ($student_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid student ID']);
        return;
    }

    $sql = "UPDATE students
            SET first_name = '$first_name', last_name = '$last_name', contact = '$contact', address = '$address'
            WHERE id = $student_id";

    if ($conn->query($sql) === TRUE) {
        echo json_encode(['success' => true, 'message' => 'Profile updated successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Update failed: ' . $conn->error]);
    }
}

function requestPasswordReset() {
    global $conn;

    $data = json_decode(file_get_contents("php://input"), true);
    $email = isset($data['email']) ? trim((string)$data['email']) : '';
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['success' => false, 'message' => 'Please enter a valid email address.']);
        return;
    }

    $generic = 'If this email is registered, a reset link has been sent.';

    $sql = "SELECT id, first_name, last_name, email FROM students WHERE email = ? LIMIT 1";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        echo json_encode(['success' => true, 'message' => $generic]);
        return;
    }
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $res = $stmt->get_result();
    if (!$res || $res->num_rows === 0) {
        $stmt->close();
        echo json_encode(['success' => true, 'message' => $generic]);
        return;
    }
    $student = $res->fetch_assoc();
    $stmt->close();

    $student_id = intval($student['id']);
    $token = bin2hex(random_bytes(32));
    $token_hash = hash('sha256', $token);
    $expires_at = date('Y-m-d H:i:s', time() + 3600);

    $cleanup = $conn->prepare("DELETE FROM password_reset_tokens WHERE student_id = ? OR expires_at < NOW() OR used_at IS NOT NULL");
    if ($cleanup) {
        $cleanup->bind_param("i", $student_id);
        $cleanup->execute();
        $cleanup->close();
    }

    $insert = $conn->prepare("INSERT INTO password_reset_tokens (student_id, token_hash, expires_at) VALUES (?, ?, ?)");
    if (!$insert) {
        echo json_encode(['success' => true, 'message' => $generic]);
        return;
    }
    $insert->bind_param("iss", $student_id, $token_hash, $expires_at);
    $insert->execute();
    $insert->close();

    $base_url = getPortalBaseUrl();
    $reset_link = $base_url . '/student_portal.html?reset_token=' . urlencode($token);
    $full_name = trim(($student['first_name'] ?? '') . ' ' . ($student['last_name'] ?? ''));

    $subject = 'Password Reset Request - ICCT Student Portal';
    $body = "Hello " . ($full_name !== '' ? $full_name : 'Student') . ",\n\n" .
            "We received a request to reset your password.\n" .
            "Click this link to reset your password (valid for 1 hour):\n" .
            $reset_link . "\n\n" .
            "If you did not request this, you can ignore this email.\n\n" .
            "ICCT Student Portal";

    $sent = sendEmailMessage($email, $subject, $body);
    $response = ['success' => true, 'message' => $generic];
    if (!$sent && isLocalEnvironment()) {
        $response['dev_reset_link'] = $reset_link;
        $response['message'] = $generic . ' (Email sending is unavailable locally. Use dev_reset_link.)';
    }
    echo json_encode($response);
}

function validateResetToken() {
    global $conn;

    $token = isset($_GET['token']) ? trim((string)$_GET['token']) : '';
    if ($token === '') {
        echo json_encode(['success' => false, 'message' => 'Missing reset token.']);
        return;
    }

    $token_hash = hash('sha256', $token);
    $sql = "SELECT prt.id
            FROM password_reset_tokens prt
            WHERE prt.token_hash = ?
              AND prt.used_at IS NULL
              AND prt.expires_at > NOW()
            LIMIT 1";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        echo json_encode(['success' => false, 'message' => 'Invalid or expired reset link.']);
        return;
    }
    $stmt->bind_param("s", $token_hash);
    $stmt->execute();
    $res = $stmt->get_result();
    $valid = $res && $res->num_rows > 0;
    $stmt->close();

    if ($valid) {
        echo json_encode(['success' => true, 'message' => 'Reset token is valid.']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid or expired reset link.']);
    }
}

function confirmResetPassword() {
    global $conn;

    $data = json_decode(file_get_contents("php://input"), true);
    $token = isset($data['token']) ? trim((string)$data['token']) : '';
    $new_password = isset($data['newPassword']) ? (string)$data['newPassword'] : '';

    if ($token === '' || $new_password === '') {
        echo json_encode(['success' => false, 'message' => 'Missing required fields.']);
        return;
    }

    $token_hash = hash('sha256', $token);
    $sql = "SELECT prt.id, prt.student_id
            FROM password_reset_tokens prt
            WHERE prt.token_hash = ?
              AND prt.used_at IS NULL
              AND prt.expires_at > NOW()
            LIMIT 1";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        echo json_encode(['success' => false, 'message' => 'Invalid or expired reset link.']);
        return;
    }
    $stmt->bind_param("s", $token_hash);
    $stmt->execute();
    $res = $stmt->get_result();
    if (!$res || $res->num_rows === 0) {
        $stmt->close();
        echo json_encode(['success' => false, 'message' => 'Invalid or expired reset link.']);
        return;
    }
    $token_row = $res->fetch_assoc();
    $stmt->close();

    $student_id = intval($token_row['student_id']);
    $token_id = intval($token_row['id']);
    $password_hash = md5($new_password);

    $update = $conn->prepare("UPDATE students SET password = ? WHERE id = ?");
    if (!$update) {
        echo json_encode(['success' => false, 'message' => 'Failed to reset password.']);
        return;
    }
    $update->bind_param("si", $password_hash, $student_id);
    $ok = $update->execute();
    $update->close();
    if (!$ok) {
        echo json_encode(['success' => false, 'message' => 'Failed to reset password.']);
        return;
    }

    $used = $conn->prepare("UPDATE password_reset_tokens SET used_at = NOW() WHERE id = ?");
    if ($used) {
        $used->bind_param("i", $token_id);
        $used->execute();
        $used->close();
    }

    echo json_encode(['success' => true, 'message' => 'Password reset successfully.']);
}

function resetStudentPassword() {
    global $conn;

    $data = json_decode(file_get_contents("php://input"), true);
    $username = isset($data['username']) ? $conn->real_escape_string($data['username']) : '';
    $student_id = isset($data['studentId']) ? $conn->real_escape_string($data['studentId']) : '';
    $new_password = isset($data['newPassword']) ? $data['newPassword'] : '';

    if (empty($username) || empty($student_id) || empty($new_password)) {
        echo json_encode(['success' => false, 'message' => 'Missing required fields']);
        return;
    }

    $verify_sql = "SELECT id FROM students WHERE username = '$username' AND student_id = '$student_id'";
    $verify_result = $conn->query($verify_sql);

    if (!$verify_result || $verify_result->num_rows === 0) {
        echo json_encode(['success' => false, 'message' => 'Student not found']);
        return;
    }

    $sql = "UPDATE students SET password = MD5('$new_password') WHERE username = '$username' AND student_id = '$student_id'";
    if ($conn->query($sql) === TRUE) {
        echo json_encode(['success' => true, 'message' => 'Password reset successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Password reset failed: ' . $conn->error]);
    }
}

function getAllStudents() {
    global $conn;

    $sql = "SELECT s.*, a.present, a.absent, a.excuse
            FROM students s
            LEFT JOIN attendance_summary a ON s.id = a.student_id
            ORDER BY s.created_at DESC";
    $result = $conn->query($sql);

    $students = [];
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $students[] = $row;
        }
    }

    echo json_encode(['success' => true, 'students' => $students]);
}

function getStudentAttendance() {
    global $conn;

    $student_id = isset($_GET['student_id']) ? intval($_GET['student_id']) : 0;
    if ($student_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid student ID']);
        return;
    }

    $sql = "SELECT * FROM attendance WHERE student_id = $student_id ORDER BY attendance_date DESC LIMIT 30";
    $result = $conn->query($sql);

    $attendance = [];
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $attendance[] = $row;
        }
    }

    echo json_encode(['success' => true, 'attendance' => $attendance]);
}

function markStudentAttendance() {
    global $conn;

    $data = json_decode(file_get_contents("php://input"), true);
    if (!is_array($data)) {
        echo json_encode(['success' => false, 'message' => 'Invalid request payload']);
        return;
    }

    $student_id = isset($data['student_id']) ? intval($data['student_id']) : 0;
    $status_raw = isset($data['status']) ? strtolower(trim($data['status'])) : '';

    if ($student_id <= 0 || $status_raw === '') {
        echo json_encode(['success' => false, 'message' => 'Student ID and status are required']);
        return;
    }

    $status_map = [
        'present' => 'Present',
        'late' => 'Excuse',
        'absent' => 'Absent'
    ];
    if (!isset($status_map[$status_raw])) {
        echo json_encode(['success' => false, 'message' => 'Invalid attendance status']);
        return;
    }

    $status = $status_map[$status_raw];
    $today = date('Y-m-d');
    $time_in = null;
    $time_out = null;
    if ($status !== 'Absent') {
        $time_in = date('H:i:s');
    }

    try {
        $check_sql = "SELECT id, is_dropped FROM students WHERE id = ? LIMIT 1";
        $check_stmt = $conn->prepare($check_sql);
        if (!$check_stmt) {
            throw new Exception('Prepare failed (student check): ' . $conn->error);
        }
        $check_stmt->bind_param("i", $student_id);
        $check_stmt->execute();
        $check_result = $check_stmt->get_result();
        if (!$check_result || $check_result->num_rows === 0) {
            $check_stmt->close();
            echo json_encode(['success' => false, 'message' => 'Student not found']);
            return;
        }
        $student_row = $check_result->fetch_assoc();
        $check_stmt->close();

        if (intval($student_row['is_dropped'] ?? 0) === 1) {
            echo json_encode(['success' => false, 'message' => 'Attendance is locked because the account is marked dropped.']);
            return;
        }

        $sql = "INSERT INTO attendance (student_id, attendance_date, status, time_in, time_out)
                VALUES (?, ?, ?, ?, ?)
                ON DUPLICATE KEY UPDATE
                    status = VALUES(status),
                    time_in = VALUES(time_in),
                    time_out = VALUES(time_out)";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception('Prepare failed (mark attendance): ' . $conn->error);
        }
        $stmt->bind_param("issss", $student_id, $today, $status, $time_in, $time_out);
        if (!$stmt->execute()) {
            throw new Exception('Attendance save failed: ' . $stmt->error);
        }
        $stmt->close();

        syncAttendanceSummary($student_id);

        echo json_encode([
            'success' => true,
            'message' => 'Attendance saved',
            'attendance' => [
                'student_id' => $student_id,
                'attendance_date' => $today,
                'status' => $status,
                'time_in' => $time_in,
                'time_out' => $time_out
            ]
        ]);
    } catch (Throwable $e) {
        echo json_encode(['success' => false, 'message' => $e->getMessage()]);
    }
}

function syncAttendanceSummary($student_id) {
    global $conn;

    $count_sql = "SELECT
                    SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) AS present_count,
                    SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) AS absent_count,
                    SUM(CASE WHEN status = 'Excuse' THEN 1 ELSE 0 END) AS excuse_count
                  FROM attendance
                  WHERE student_id = ?";
    $count_stmt = $conn->prepare($count_sql);
    if (!$count_stmt) {
        throw new Exception('Prepare failed (summary count): ' . $conn->error);
    }
    $count_stmt->bind_param("i", $student_id);
    $count_stmt->execute();
    $count_result = $count_stmt->get_result();
    $counts = $count_result ? $count_result->fetch_assoc() : null;
    $count_stmt->close();

    $present = isset($counts['present_count']) ? intval($counts['present_count']) : 0;
    $absent = isset($counts['absent_count']) ? intval($counts['absent_count']) : 0;
    $excuse = isset($counts['excuse_count']) ? intval($counts['excuse_count']) : 0;

    $summary_sql = "INSERT INTO attendance_summary (student_id, present, absent, excuse)
                    VALUES (?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                        present = VALUES(present),
                        absent = VALUES(absent),
                        excuse = VALUES(excuse)";
    $summary_stmt = $conn->prepare($summary_sql);
    if (!$summary_stmt) {
        throw new Exception('Prepare failed (summary save): ' . $conn->error);
    }
    $summary_stmt->bind_param("iiii", $student_id, $present, $absent, $excuse);
    if (!$summary_stmt->execute()) {
        throw new Exception('Summary update failed: ' . $summary_stmt->error);
    }
    $summary_stmt->close();

    handleDropByAbsences($student_id, $absent);
}

function handleDropByAbsences($student_id, $absent_count) {
    global $conn;

    if (intval($absent_count) < 3) {
        return;
    }

    $sql = "SELECT id, first_name, last_name, email, is_dropped, dropped_notified_at
            FROM students
            WHERE id = ?
            LIMIT 1";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return;
    }
    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if (!$res || $res->num_rows === 0) {
        $stmt->close();
        return;
    }
    $student = $res->fetch_assoc();
    $stmt->close();

    $already_notified = !empty($student['dropped_notified_at']);
    $email = trim((string)($student['email'] ?? ''));
    $full_name = trim(($student['first_name'] ?? '') . ' ' . ($student['last_name'] ?? ''));

    $mail_sent = false;
    if (!$already_notified && $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $subject = 'Dropped Status Notice - ICCT Student Portal';
        $body = "Hello " . ($full_name !== '' ? $full_name : 'Student') . ",\n\n" .
                "This is to inform you that you have reached three (3) absences.\n" .
                "Based on school policy, your status is marked as dropped.\n" .
                "Please contact the school registrar immediately for clarification.\n\n" .
                "ICCT Student Portal";
        $mail_sent = sendEmailMessage($email, $subject, $body);
    }

    if (!$already_notified) {
        if ($mail_sent) {
            $update = $conn->prepare("UPDATE students SET is_dropped = 1, dropped_notified_at = NOW() WHERE id = ?");
        } else {
            $update = $conn->prepare("UPDATE students SET is_dropped = 1 WHERE id = ?");
        }
    } else {
        $update = $conn->prepare("UPDATE students SET is_dropped = 1 WHERE id = ?");
    }

    if ($update) {
        $update->bind_param("i", $student_id);
        $update->execute();
        $update->close();
    }
}

function getPortalBaseUrl() {
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = isset($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : 'localhost';
    $script_name = isset($_SERVER['SCRIPT_NAME']) ? $_SERVER['SCRIPT_NAME'] : '/portal/api_student.php';
    $base_path = rtrim(str_replace('\\', '/', dirname($script_name)), '/');
    if ($base_path === '' || $base_path === '.') {
        $base_path = '/portal';
    }
    return $https . '://' . $host . $base_path;
}

function isLocalEnvironment() {
    $host = isset($_SERVER['HTTP_HOST']) ? strtolower($_SERVER['HTTP_HOST']) : '';
    return strpos($host, 'localhost') !== false || strpos($host, '127.0.0.1') !== false;
}

function sendEmailMessage($to, $subject, $body) {
    $headers = [
        'MIME-Version: 1.0',
        'Content-type: text/plain; charset=UTF-8',
        'From: ICCT Portal <no-reply@icct-portal.local>'
    ];
    return @mail($to, $subject, $body, implode("\r\n", $headers));
}
?>
