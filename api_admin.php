<?php
// Admin API Endpoints
require_once 'config.php';
ensureStudentAccountSchema();
ensureAdminDefaultCredentials();

$request_method = $_SERVER['REQUEST_METHOD'];
$action = isset($_GET['action']) ? $_GET['action'] : '';

switch ($action) {
    case 'login':
        if ($request_method === 'POST') {
            adminLogin();
        }
        break;
    
    case 'add_student':
        if ($request_method === 'POST') {
            addStudent();
        }
        break;
    
    case 'update_student':
        if ($request_method === 'POST') {
            updateStudent();
        }
        break;
    
    case 'delete_student':
        if ($request_method === 'POST') {
            deleteStudent();
        }
        break;
    
    case 'get_all_students':
        if ($request_method === 'GET') {
            getAllStudents();
        }
        break;
    
    case 'add_teacher':
        if ($request_method === 'POST') {
            addTeacher();
        }
        break;
    
    case 'update_teacher':
        if ($request_method === 'POST') {
            updateTeacher();
        }
        break;
    
    case 'delete_teacher':
        if ($request_method === 'POST') {
            deleteTeacher();
        }
        break;
    
    case 'get_all_teachers':
        if ($request_method === 'GET') {
            getAllTeachers();
        }
        break;
    
    case 'record_attendance':
        if ($request_method === 'POST') {
            recordAttendance();
        }
        break;
    
    case 'get_attendance':
        if ($request_method === 'GET') {
            getAttendance();
        }
        break;

    case 'get_attendance_sections':
        if ($request_method === 'GET') {
            getAttendanceSections();
        }
        break;
    
    case 'get_report':
        if ($request_method === 'GET') {
            getReport();
        }
        break;
    
    case 'get_stats':
        if ($request_method === 'GET') {
            getStats();
        }
        break;

    case 'get_announcements':
        if ($request_method === 'GET') {
            getAnnouncements();
        }
        break;

    case 'add_announcement':
        if ($request_method === 'POST') {
            addAnnouncement();
        }
        break;

    case 'update_announcement':
        if ($request_method === 'POST') {
            updateAnnouncement();
        }
        break;

    case 'delete_announcement':
        if ($request_method === 'POST') {
            deleteAnnouncement();
        }
        break;
    
    default:
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
        break;
}

// ==================== ADMIN LOGIN ====================
function adminLogin() {
    global $conn;
    
    $data = json_decode(file_get_contents("php://input"), true);
    $username = isset($data['username']) ? $conn->real_escape_string($data['username']) : '';
    $password = isset($data['password']) ? $data['password'] : '';
    
    if (empty($username) || empty($password)) {
        echo json_encode(['success' => false, 'message' => 'Username and password required']);
        return;
    }
    
    $sql = "SELECT id, username, email FROM admin WHERE username = '$username' AND password = MD5('$password')";
    $result = $conn->query($sql);
    
    if ($result->num_rows > 0) {
        $admin = $result->fetch_assoc();
        echo json_encode(['success' => true, 'message' => 'Login successful', 'admin' => $admin]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid username or password']);
    }
}

// ==================== ADD STUDENT ====================
function addStudent() {
    global $conn;
    
    $data = json_decode(file_get_contents("php://input"), true);
    
    $student_id = isset($data['studentId']) ? $conn->real_escape_string($data['studentId']) : '';
    $email = isset($data['email']) ? trim($conn->real_escape_string($data['email'])) : '';
    $first_name = isset($data['firstName']) ? $conn->real_escape_string($data['firstName']) : '';
    $last_name = isset($data['lastName']) ? $conn->real_escape_string($data['lastName']) : '';
    $program = isset($data['program']) ? $conn->real_escape_string($data['program']) : '';
    $year_level = isset($data['yearLevel']) ? $conn->real_escape_string($data['yearLevel']) : '';
    $section = isset($data['section']) ? $conn->real_escape_string($data['section']) : '';
    $semester = isset($data['semester']) ? $conn->real_escape_string($data['semester']) : '';
    $gender = isset($data['gender']) ? $conn->real_escape_string($data['gender']) : '';
    $contact = isset($data['contact']) ? $conn->real_escape_string($data['contact']) : '';
    $address = isset($data['address']) ? $conn->real_escape_string($data['address']) : '';
    $photo = isset($data['photo']) ? $data['photo'] : null;
    
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['success' => false, 'message' => 'Valid email is required']);
        return;
    }

    // Generate default username and password
    $username = strtolower($first_name . '.' . $last_name);
    $password = 'password123';
    
    // Check if student ID already exists
    $check_sql = "SELECT id FROM students WHERE student_id = '$student_id' OR email = '$email'";
    $check_result = $conn->query($check_sql);
    
    if ($check_result->num_rows > 0) {
        echo json_encode(['success' => false, 'message' => 'Student ID or email already exists']);
        return;
    }
    
    $photo_data = null;
    if (is_string($photo) && trim($photo) !== '' && strlen($photo) <= 2 * 1024 * 1024) {
        $photo_data = $conn->real_escape_string($photo);
    }

    if ($photo_data === null) {
        $sql = "INSERT INTO students (username, email, password, student_id, first_name, last_name, program, year_level, section, semester, gender, contact, address) 
                VALUES ('$username', '$email', MD5('$password'), '$student_id', '$first_name', '$last_name', '$program', '$year_level', '$section', '$semester', '$gender', '$contact', '$address')";
    } else {
        $sql = "INSERT INTO students (username, email, password, student_id, first_name, last_name, program, year_level, section, semester, gender, contact, address, photo) 
                VALUES ('$username', '$email', MD5('$password'), '$student_id', '$first_name', '$last_name', '$program', '$year_level', '$section', '$semester', '$gender', '$contact', '$address', '$photo_data')";
    }
    
    if ($conn->query($sql) === TRUE) {
        $student_db_id = $conn->insert_id;
        
        // Initialize attendance summary
        $attendance_sql = "INSERT INTO attendance_summary (student_id, present, absent, excuse) VALUES ($student_db_id, 0, 0, 0)";
        $conn->query($attendance_sql);
        
        echo json_encode(['success' => true, 'message' => 'Student added successfully', 'student_id' => $student_db_id]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to add student: ' . $conn->error]);
    }
}

// ==================== UPDATE STUDENT ====================
function updateStudent() {
    global $conn;
    
    $data = json_decode(file_get_contents("php://input"), true);
    
    $id = isset($data['id']) ? intval($data['id']) : 0;
    $email = isset($data['email']) ? trim($conn->real_escape_string($data['email'])) : '';
    $first_name = isset($data['firstName']) ? $conn->real_escape_string($data['firstName']) : '';
    $last_name = isset($data['lastName']) ? $conn->real_escape_string($data['lastName']) : '';
    $program = isset($data['program']) ? $conn->real_escape_string($data['program']) : '';
    $year_level = isset($data['yearLevel']) ? $conn->real_escape_string($data['yearLevel']) : '';
    $section = isset($data['section']) ? $conn->real_escape_string($data['section']) : '';
    $semester = isset($data['semester']) ? $conn->real_escape_string($data['semester']) : '';
    $gender = isset($data['gender']) ? $conn->real_escape_string($data['gender']) : '';
    $contact = isset($data['contact']) ? $conn->real_escape_string($data['contact']) : '';
    $address = isset($data['address']) ? $conn->real_escape_string($data['address']) : '';
    $photo = isset($data['photo']) ? $data['photo'] : null;
    
    if ($id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid student ID']);
        return;
    }

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        echo json_encode(['success' => false, 'message' => 'Valid email is required']);
        return;
    }

    $email_check_sql = "SELECT id FROM students WHERE email = '$email' AND id <> $id LIMIT 1";
    $email_check_result = $conn->query($email_check_sql);
    if ($email_check_result && $email_check_result->num_rows > 0) {
        echo json_encode(['success' => false, 'message' => 'Email already used by another student']);
        return;
    }
    
    $photo_data = null;
    if (is_string($photo) && trim($photo) !== '' && strlen($photo) <= 2 * 1024 * 1024) {
        $photo_data = $conn->real_escape_string($photo);
    }

    if ($photo_data === null) {
        $sql = "UPDATE students SET email = '$email', first_name = '$first_name', last_name = '$last_name', program = '$program', year_level = '$year_level', section = '$section', semester = '$semester', gender = '$gender', contact = '$contact', address = '$address' WHERE id = $id";
    } else {
        $sql = "UPDATE students SET email = '$email', first_name = '$first_name', last_name = '$last_name', program = '$program', year_level = '$year_level', section = '$section', semester = '$semester', gender = '$gender', contact = '$contact', address = '$address', photo = '$photo_data' WHERE id = $id";
    }
    
    if ($conn->query($sql) === TRUE) {
        echo json_encode(['success' => true, 'message' => 'Student updated successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Update failed: ' . $conn->error]);
    }
}

// ==================== DELETE STUDENT ====================
function deleteStudent() {
    global $conn;
    
    $data = json_decode(file_get_contents("php://input"), true);
    $id = isset($data['id']) ? intval($data['id']) : 0;
    
    if ($id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid student ID']);
        return;
    }
    
    $sql = "DELETE FROM students WHERE id = $id";
    
    if ($conn->query($sql) === TRUE) {
        echo json_encode(['success' => true, 'message' => 'Student deleted successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Delete failed: ' . $conn->error]);
    }
}

// ==================== GET ALL STUDENTS ====================
function getAllStudents() {
    global $conn;
    
    $sql = "SELECT s.*, a.present, a.absent, a.excuse FROM students s 
            LEFT JOIN attendance_summary a ON s.id = a.student_id 
            ORDER BY s.created_at DESC";
    $result = $conn->query($sql);
    
    $students = [];
    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $students[] = $row;
        }
    }
    
    echo json_encode(['success' => true, 'students' => $students]);
}

// ==================== ADD TEACHER ====================
function addTeacher() {
    global $conn;
    
    $data = json_decode(file_get_contents("php://input"), true);
    
    $teacher_id = isset($data['teacherId']) ? $conn->real_escape_string($data['teacherId']) : '';
    $first_name = isset($data['firstName']) ? $conn->real_escape_string($data['firstName']) : '';
    $last_name = isset($data['lastName']) ? $conn->real_escape_string($data['lastName']) : '';
    $department = isset($data['department']) ? $conn->real_escape_string($data['department']) : '';
    $program = isset($data['program']) ? $conn->real_escape_string($data['program']) : '';
    $photo = isset($data['photo']) ? $data['photo'] : null;
    
    // Check if teacher ID already exists
    $check_sql = "SELECT id FROM teachers WHERE teacher_id = '$teacher_id'";
    $check_result = $conn->query($check_sql);
    
    if ($check_result->num_rows > 0) {
        echo json_encode(['success' => false, 'message' => 'Teacher ID already exists']);
        return;
    }
    
    $photo_data = null;
    if (is_string($photo) && trim($photo) !== '') {
        if (strlen($photo) <= 2 * 1024 * 1024) {
            $photo_data = $photo;
        }
    }

    if ($photo_data === null) {
        $sql = "INSERT INTO teachers (teacher_id, first_name, last_name, department, program) 
                VALUES (?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            echo json_encode(['success' => false, 'message' => 'Failed to add teacher: ' . $conn->error]);
            return;
        }
        $stmt->bind_param("sssss", $teacher_id, $first_name, $last_name, $department, $program);
    } else {
        $sql = "INSERT INTO teachers (teacher_id, first_name, last_name, department, program, photo) 
                VALUES (?, ?, ?, ?, ?, ?)";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            echo json_encode(['success' => false, 'message' => 'Failed to add teacher: ' . $conn->error]);
            return;
        }
        $stmt->bind_param("ssssss", $teacher_id, $first_name, $last_name, $department, $program, $photo_data);
    }

    if ($stmt->execute()) {
        $stmt->close();
        echo json_encode(['success' => true, 'message' => 'Teacher added successfully']);
    } else {
        $err = $stmt->error;
        $stmt->close();
        echo json_encode(['success' => false, 'message' => 'Failed to add teacher: ' . $err]);
    }
}

// ==================== UPDATE TEACHER ====================
function updateTeacher() {
    global $conn;
    
    $data = json_decode(file_get_contents("php://input"), true);
    
    $id = isset($data['id']) ? intval($data['id']) : 0;
    $first_name = isset($data['firstName']) ? $conn->real_escape_string($data['firstName']) : '';
    $last_name = isset($data['lastName']) ? $conn->real_escape_string($data['lastName']) : '';
    $department = isset($data['department']) ? $conn->real_escape_string($data['department']) : '';
    $program = isset($data['program']) ? $conn->real_escape_string($data['program']) : '';
    $photo = isset($data['photo']) ? $data['photo'] : null;
    
    if ($id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid teacher ID']);
        return;
    }
    
    $photo_data = null;
    if (is_string($photo) && trim($photo) !== '' && strlen($photo) <= 2 * 1024 * 1024) {
        $photo_data = $photo;
    }

    if ($photo_data === null) {
        $sql = "UPDATE teachers SET first_name = ?, last_name = ?, department = ?, program = ? WHERE id = ?";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            echo json_encode(['success' => false, 'message' => 'Update failed: ' . $conn->error]);
            return;
        }
        $stmt->bind_param("ssssi", $first_name, $last_name, $department, $program, $id);
    } else {
        $sql = "UPDATE teachers SET first_name = ?, last_name = ?, department = ?, program = ?, photo = ? WHERE id = ?";
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            echo json_encode(['success' => false, 'message' => 'Update failed: ' . $conn->error]);
            return;
        }
        $stmt->bind_param("sssssi", $first_name, $last_name, $department, $program, $photo_data, $id);
    }

    if ($stmt->execute()) {
        $stmt->close();
        echo json_encode(['success' => true, 'message' => 'Teacher updated successfully']);
    } else {
        $err = $stmt->error;
        $stmt->close();
        echo json_encode(['success' => false, 'message' => 'Update failed: ' . $err]);
    }
}

// ==================== DELETE TEACHER ====================
function deleteTeacher() {
    global $conn;
    
    $data = json_decode(file_get_contents("php://input"), true);
    $id = isset($data['id']) ? intval($data['id']) : 0;
    
    if ($id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid teacher ID']);
        return;
    }
    
    $sql = "DELETE FROM teachers WHERE id = $id";
    
    if ($conn->query($sql) === TRUE) {
        echo json_encode(['success' => true, 'message' => 'Teacher deleted successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Delete failed: ' . $conn->error]);
    }
}

// ==================== GET ALL TEACHERS ====================
function getAllTeachers() {
    global $conn;
    
    $sql = "SELECT * FROM teachers ORDER BY created_at DESC";
    $result = $conn->query($sql);
    
    $teachers = [];
    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $teachers[] = $row;
        }
    }
    
    echo json_encode(['success' => true, 'teachers' => $teachers]);
}

// ==================== RECORD ATTENDANCE ====================
function recordAttendance() {
    global $conn;
    
    $data = json_decode(file_get_contents("php://input"), true);
    
    $student_id = isset($data['studentId']) ? intval($data['studentId']) : 0;
    $attendance_date = isset($data['date']) ? $conn->real_escape_string($data['date']) : date('Y-m-d');
    $status = isset($data['status']) ? $conn->real_escape_string($data['status']) : 'Absent';
    $time_in = isset($data['timeIn']) ? $conn->real_escape_string($data['timeIn']) : null;
    $time_out = isset($data['timeOut']) ? $conn->real_escape_string($data['timeOut']) : null;
    
    if ($student_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid student ID']);
        return;
    }
    
    // Check if attendance record already exists
    $check_sql = "SELECT id FROM attendance WHERE student_id = $student_id AND attendance_date = '$attendance_date'";
    $check_result = $conn->query($check_sql);
    
    if ($check_result->num_rows > 0) {
        // Update existing record
        $sql = "UPDATE attendance SET status = '$status', time_in = " . ($time_in ? "'$time_in'" : "NULL") . ", time_out = " . ($time_out ? "'$time_out'" : "NULL") . " WHERE student_id = $student_id AND attendance_date = '$attendance_date'";
    } else {
        // Insert new record
        $sql = "INSERT INTO attendance (student_id, attendance_date, status, time_in, time_out) 
                VALUES ($student_id, '$attendance_date', '$status', " . ($time_in ? "'$time_in'" : "NULL") . ", " . ($time_out ? "'$time_out'" : "NULL") . ")";
    }
    
    if ($conn->query($sql) === TRUE) {
        // Update attendance summary
        updateAttendanceSummary($student_id);
        echo json_encode(['success' => true, 'message' => 'Attendance recorded successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to record attendance: ' . $conn->error]);
    }
}

// ==================== GET ATTENDANCE ====================
function getAttendance() {
    global $conn;
    
    $date = isset($_GET['date']) ? $conn->real_escape_string($_GET['date']) : date('Y-m-d');
    ensureDailyAttendanceDefaults($date);
    
    $sql = "SELECT a.*, s.first_name, s.last_name, s.student_id FROM attendance a 
            JOIN students s ON a.student_id = s.id 
            WHERE a.attendance_date = '$date' 
            ORDER BY s.first_name ASC";
    $result = $conn->query($sql);
    
    $attendance = [];
    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $attendance[] = $row;
        }
    }
    
    echo json_encode(['success' => true, 'attendance' => $attendance]);
}

// ==================== GET ATTENDANCE GROUPED BY SECTION ====================
function getAttendanceSections() {
    global $conn;

    $date = isset($_GET['date']) ? trim($_GET['date']) : date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        $date = date('Y-m-d');
    }
    ensureDailyAttendanceDefaults($date);

    $section_filter = isset($_GET['section']) ? trim($_GET['section']) : '';

    $sql = "SELECT
                s.id,
                s.student_id,
                s.first_name,
                s.last_name,
                s.program,
                s.year_level,
                s.section,
                s.semester,
                s.photo,
                a.status,
                a.time_in,
                a.time_out
            FROM students s
            LEFT JOIN attendance a
                ON a.student_id = s.id
                AND a.attendance_date = ?
            WHERE s.section IS NOT NULL
              AND TRIM(s.section) <> ''";

    if ($section_filter !== '') {
        $sql .= " AND UPPER(TRIM(s.section)) = UPPER(TRIM(?))";
    }

    $sql .= " ORDER BY UPPER(TRIM(s.section)) ASC, s.last_name ASC, s.first_name ASC";

    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        echo json_encode(['success' => false, 'message' => 'Prepare failed: ' . $conn->error]);
        return;
    }

    if ($section_filter !== '') {
        $stmt->bind_param("ss", $date, $section_filter);
    } else {
        $stmt->bind_param("s", $date);
    }

    $stmt->execute();
    $result = $stmt->get_result();

    $sections = [];
    $total_students = 0;
    $total_present = 0;

    while ($row = $result->fetch_assoc()) {
        $section_name = strtoupper(trim((string)$row['section']));
        if ($section_name === '') {
            continue;
        }

        if (!isset($sections[$section_name])) {
            $sections[$section_name] = [
                'section' => $section_name,
                'total_students' => 0,
                'present' => 0,
                'absent' => 0,
                'excuse' => 0,
                'students' => []
            ];
        }

        $status = isset($row['status']) ? $row['status'] : null;
        $sections[$section_name]['total_students'] += 1;
        $total_students += 1;

        if ($status === 'Present') {
            $sections[$section_name]['present'] += 1;
            $total_present += 1;
        } elseif ($status === 'Absent') {
            $sections[$section_name]['absent'] += 1;
        } elseif ($status === 'Excuse') {
            $sections[$section_name]['excuse'] += 1;
        }

        $sections[$section_name]['students'][] = [
            'id' => intval($row['id']),
            'student_id' => $row['student_id'],
            'first_name' => $row['first_name'],
            'last_name' => $row['last_name'],
            'program' => $row['program'],
            'year_level' => $row['year_level'],
            'section' => $section_name,
            'semester' => $row['semester'],
            'photo' => $row['photo'],
            'status' => $status,
            'time_in' => $row['time_in'],
            'time_out' => $row['time_out']
        ];
    }

    $stmt->close();
    ksort($sections);

    echo json_encode([
        'success' => true,
        'date' => $date,
        'total_students' => $total_students,
        'total_present' => $total_present,
        'sections' => array_values($sections)
    ]);
}

// ==================== GET REPORT ====================
function getReport() {
    global $conn;
    
    $report_type = isset($_GET['type']) ? $_GET['type'] : 'attendance';
    
    switch ($report_type) {
        case 'attendance':
            getAttendanceReport();
            break;
        case 'students':
            getStudentsReport();
            break;
        case 'teachers':
            getTeachersReport();
            break;
        default:
            echo json_encode(['success' => false, 'message' => 'Invalid report type']);
    }
}

function getAttendanceReport() {
    global $conn;

    $date = isset($_GET['date']) ? trim($_GET['date']) : date('Y-m-d');
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        $date = date('Y-m-d');
    }
    ensureDailyAttendanceDefaults($date);

    $sql = "SELECT
              '$date' AS attendance_date,
              s.student_id,
              s.first_name,
              s.last_name,
              s.program,
              s.year_level,
              s.section,
              COALESCE(a.status, 'Absent') AS status,
              a.time_in,
              a.time_out
            FROM students s
            LEFT JOIN attendance a
              ON a.student_id = s.id
              AND a.attendance_date = '$date'
            ORDER BY s.section ASC, s.last_name ASC, s.first_name ASC";
    $result = $conn->query($sql);

    $data = [];
    $summary = ['present' => 0, 'absent' => 0, 'excuse' => 0, 'total' => 0];
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $status = isset($row['status']) ? $row['status'] : 'Absent';
            if ($status === 'Present') {
                $summary['present'] += 1;
            } elseif ($status === 'Excuse') {
                $summary['excuse'] += 1;
            } else {
                $summary['absent'] += 1;
            }
            $summary['total'] += 1;
            $data[] = $row;
        }
    }

    echo json_encode([
        'success' => true,
        'report_type' => 'attendance',
        'date' => $date,
        'summary' => $summary,
        'data' => $data
    ]);
}

function getStudentsReport() {
    global $conn;
    
    $sql = "SELECT COUNT(*) as total FROM students";
    $result = $conn->query($sql);
    $total = $result->fetch_assoc()['total'];
    
    $sql = "SELECT program, COUNT(*) as count FROM students GROUP BY program";
    $result = $conn->query($sql);
    
    $by_program = [];
    if ($result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $by_program[] = $row;
        }
    }
    
    echo json_encode([
        'success' => true,
        'report_type' => 'students',
        'total' => $total,
        'by_program' => $by_program
    ]);
}

function updateAttendanceSummary($student_id) {
    global $conn;

    $student_id = intval($student_id);
    if ($student_id <= 0) {
        return;
    }

    $sql = "SELECT
              SUM(CASE WHEN status = 'Present' THEN 1 ELSE 0 END) AS present_count,
              SUM(CASE WHEN status = 'Absent' THEN 1 ELSE 0 END) AS absent_count,
              SUM(CASE WHEN status = 'Excuse' THEN 1 ELSE 0 END) AS excuse_count
            FROM attendance
            WHERE student_id = ?";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return;
    }
    $stmt->bind_param("i", $student_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $counts = $result ? $result->fetch_assoc() : null;
    $stmt->close();

    $present = isset($counts['present_count']) ? intval($counts['present_count']) : 0;
    $absent = isset($counts['absent_count']) ? intval($counts['absent_count']) : 0;
    $excuse = isset($counts['excuse_count']) ? intval($counts['excuse_count']) : 0;

    $upsert = "INSERT INTO attendance_summary (student_id, present, absent, excuse)
               VALUES (?, ?, ?, ?)
               ON DUPLICATE KEY UPDATE
                 present = VALUES(present),
                 absent = VALUES(absent),
                 excuse = VALUES(excuse)";
    $upsert_stmt = $conn->prepare($upsert);
    if (!$upsert_stmt) {
        return;
    }
    $upsert_stmt->bind_param("iiii", $student_id, $present, $absent, $excuse);
    $upsert_stmt->execute();
    $upsert_stmt->close();

    handleDropByAbsences($student_id, $absent);
}

function ensureDailyAttendanceDefaults($date) {
    global $conn;

    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$date)) {
        $date = date('Y-m-d');
    }

    $sql = "INSERT INTO attendance (student_id, attendance_date, status, time_in, time_out)
            SELECT s.id, ?, 'Absent', NULL, NULL
            FROM students s
            LEFT JOIN attendance a
              ON a.student_id = s.id
              AND a.attendance_date = ?
            WHERE a.id IS NULL";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        return;
    }
    $stmt->bind_param("ss", $date, $date);
    $stmt->execute();
    $stmt->close();
}

function ensureStudentAccountSchema() {
    global $conn;

    if (!columnExists('students', 'email')) {
        $conn->query("ALTER TABLE students ADD COLUMN email VARCHAR(190) NULL AFTER username");
    }
    if (!columnExists('students', 'is_dropped')) {
        $conn->query("ALTER TABLE students ADD COLUMN is_dropped TINYINT(1) NOT NULL DEFAULT 0 AFTER photo");
    }
    if (!columnExists('students', 'dropped_notified_at')) {
        $conn->query("ALTER TABLE students ADD COLUMN dropped_notified_at DATETIME NULL AFTER is_dropped");
    }

    if (!indexExists('students', 'students_email_unique')) {
        $conn->query("CREATE UNIQUE INDEX students_email_unique ON students (email)");
    }
}

function ensureAdminDefaultCredentials() {
    global $conn;

    // If no admin exists, create the default admin account.
    $count_res = $conn->query("SELECT COUNT(*) AS total FROM admin");
    if ($count_res) {
        $count_row = $count_res->fetch_assoc();
        $total = isset($count_row['total']) ? intval($count_row['total']) : 0;
        if ($total === 0) {
            $conn->query("INSERT INTO admin (username, password, email) VALUES ('admin', MD5('admin05292006'), 'admin@icct.edu')");
            return;
        }
    }

    // One-time migration: upgrade old default password to new default password.
    $conn->query("UPDATE admin
                  SET password = MD5('admin05292006')
                  WHERE username = 'admin'
                    AND password = MD5('admin123')");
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

function handleDropByAbsences($student_id, $absent_count) {
    global $conn;

    if (intval($absent_count) < 3) {
        return;
    }

    $sql = "SELECT id, first_name, last_name, email, dropped_notified_at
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

    if (!$already_notified && $mail_sent) {
        $update = $conn->prepare("UPDATE students SET is_dropped = 1, dropped_notified_at = NOW() WHERE id = ?");
    } else {
        $update = $conn->prepare("UPDATE students SET is_dropped = 1 WHERE id = ?");
    }
    if ($update) {
        $update->bind_param("i", $student_id);
        $update->execute();
        $update->close();
    }
}

function sendEmailMessage($to, $subject, $body) {
    $headers = [
        'MIME-Version: 1.0',
        'Content-type: text/plain; charset=UTF-8',
        'From: ICCT Portal <no-reply@icct-portal.local>'
    ];
    return @mail($to, $subject, $body, implode("\r\n", $headers));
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

function addAnnouncement() {
    global $conn;

    ensureAnnouncementsTable();
    $data = json_decode(file_get_contents("php://input"), true);
    if (!is_array($data)) {
        echo json_encode(['success' => false, 'message' => 'Invalid request payload']);
        return;
    }

    $title = isset($data['title']) ? trim((string)$data['title']) : '';
    $message = isset($data['message']) ? trim((string)$data['message']) : '';
    if ($message === '') {
        echo json_encode(['success' => false, 'message' => 'Announcement message is required']);
        return;
    }
    if ($title === '') {
        $title = 'Announcement';
    }

    $sql = "INSERT INTO announcements (title, message) VALUES (?, ?)";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        echo json_encode(['success' => false, 'message' => 'Failed to add announcement: ' . $conn->error]);
        return;
    }
    $stmt->bind_param("ss", $title, $message);
    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Announcement posted successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to add announcement: ' . $stmt->error]);
    }
    $stmt->close();
}

function updateAnnouncement() {
    global $conn;

    ensureAnnouncementsTable();
    $data = json_decode(file_get_contents("php://input"), true);
    if (!is_array($data)) {
        echo json_encode(['success' => false, 'message' => 'Invalid request payload']);
        return;
    }

    $id = isset($data['id']) ? intval($data['id']) : 0;
    $title = isset($data['title']) ? trim((string)$data['title']) : '';
    $message = isset($data['message']) ? trim((string)$data['message']) : '';

    if ($id <= 0 || $message === '') {
        echo json_encode(['success' => false, 'message' => 'Invalid announcement data']);
        return;
    }
    if ($title === '') {
        $title = 'Announcement';
    }

    $sql = "UPDATE announcements SET title = ?, message = ? WHERE id = ?";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        echo json_encode(['success' => false, 'message' => 'Failed to update announcement: ' . $conn->error]);
        return;
    }
    $stmt->bind_param("ssi", $title, $message, $id);
    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Announcement updated successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to update announcement: ' . $stmt->error]);
    }
    $stmt->close();
}

function deleteAnnouncement() {
    global $conn;

    ensureAnnouncementsTable();
    $data = json_decode(file_get_contents("php://input"), true);
    if (!is_array($data)) {
        echo json_encode(['success' => false, 'message' => 'Invalid request payload']);
        return;
    }

    $id = isset($data['id']) ? intval($data['id']) : 0;
    if ($id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid announcement ID']);
        return;
    }

    $sql = "DELETE FROM announcements WHERE id = ?";
    $stmt = $conn->prepare($sql);
    if (!$stmt) {
        echo json_encode(['success' => false, 'message' => 'Failed to delete announcement: ' . $conn->error]);
        return;
    }
    $stmt->bind_param("i", $id);
    if ($stmt->execute()) {
        echo json_encode(['success' => true, 'message' => 'Announcement deleted successfully']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to delete announcement: ' . $stmt->error]);
    }
    $stmt->close();
}
