
USE icct_portal;

-- ==================== ADMIN TABLE ====================
CREATE TABLE IF NOT EXISTS admin (
  id INT PRIMARY KEY AUTO_INCREMENT,
  username VARCHAR(50) UNIQUE NOT NULL,
  password VARCHAR(255) NOT NULL,
  email VARCHAR(100),
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Insert default admin account
INSERT INTO admin (username, password, email) VALUES 
('admin', MD5('admin05292006'), 'admin@icct.edu');

-- ==================== STUDENTS TABLE ====================
CREATE TABLE IF NOT EXISTS students (
  id INT PRIMARY KEY AUTO_INCREMENT,
  username VARCHAR(50) UNIQUE NOT NULL,
  email VARCHAR(190) UNIQUE,
  password VARCHAR(255) NOT NULL,
  student_id VARCHAR(20) UNIQUE NOT NULL,
  first_name VARCHAR(100) NOT NULL,
  last_name VARCHAR(100) NOT NULL,
  program VARCHAR(50),
  year_level VARCHAR(20),
  section VARCHAR(10),
  semester VARCHAR(20),
  gender VARCHAR(20),
  contact VARCHAR(20),
  address TEXT,
  photo LONGBLOB,
  is_dropped TINYINT(1) NOT NULL DEFAULT 0,
  dropped_notified_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Insert sample students
INSERT INTO students (username, email, password, student_id, first_name, last_name, program, year_level, section, semester, gender, contact, address) VALUES 
('student1', 'student1@icct.edu', MD5('123456'), '2024-001', 'Juan', 'Dela Cruz', 'BSIT', '2nd Year', 'A', '1st Sem', 'Male', '+63 9XX XXX XXXX', 'Manila, Philippines'),
('student2', 'student2@icct.edu', MD5('123456'), '2024-002', 'Maria', 'Santos', 'BSCS', '1st Year', 'B', '1st Sem', 'Female', '+63 9XX XXX XXXX', 'Quezon City, Philippines');

-- ==================== TEACHERS TABLE ====================
CREATE TABLE IF NOT EXISTS teachers (
  id INT PRIMARY KEY AUTO_INCREMENT,
  teacher_id VARCHAR(20) UNIQUE NOT NULL,
  first_name VARCHAR(100) NOT NULL,
  last_name VARCHAR(100) NOT NULL,
  department VARCHAR(100),
  program VARCHAR(50),
  photo LONGBLOB,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Insert sample teachers
INSERT INTO teachers (teacher_id, first_name, last_name, department, program) VALUES 
('T001', 'Dr. Jose', 'Garcia', 'Computer Science', 'BSIT'),
('T002', 'Prof. Maria', 'Lopez', 'Engineering', 'BSCE');

-- ==================== ATTENDANCE TABLE ====================
CREATE TABLE IF NOT EXISTS attendance (
  id INT PRIMARY KEY AUTO_INCREMENT,
  student_id INT NOT NULL,
  attendance_date DATE NOT NULL,
  status ENUM('Present', 'Absent', 'Excuse') DEFAULT 'Absent',
  time_in TIME,
  time_out TIME,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE,
  UNIQUE KEY unique_attendance (student_id, attendance_date)
);

-- Insert sample attendance
INSERT INTO attendance (student_id, attendance_date, status, time_in, time_out) VALUES 
(1, '2024-02-25', 'Present', '08:00:00', '17:00:00'),
(1, '2024-02-24', 'Present', '08:15:00', '16:45:00'),
(2, '2024-02-25', 'Present', '08:05:00', '17:00:00');

-- ==================== ATTENDANCE SUMMARY TABLE ====================
CREATE TABLE IF NOT EXISTS attendance_summary (
  id INT PRIMARY KEY AUTO_INCREMENT,
  student_id INT NOT NULL UNIQUE,
  present INT DEFAULT 0,
  absent INT DEFAULT 0,
  excuse INT DEFAULT 0,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
);

-- Insert sample attendance summary
INSERT INTO attendance_summary (student_id, present, absent, excuse) VALUES 
(1, 18, 2, 1),
(2, 20, 0, 0);

-- ==================== REPORTS TABLE ====================
CREATE TABLE IF NOT EXISTS reports (
  id INT PRIMARY KEY AUTO_INCREMENT,
  report_type VARCHAR(50),
  generated_by INT,
  report_data LONGTEXT,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (generated_by) REFERENCES admin(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS password_reset_tokens (
  id INT AUTO_INCREMENT PRIMARY KEY,
  student_id INT NOT NULL,
  token_hash VARCHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_token_hash (token_hash),
  INDEX idx_student_id (student_id),
  FOREIGN KEY (student_id) REFERENCES students(id) ON DELETE CASCADE
);
