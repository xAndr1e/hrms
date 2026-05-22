<?php
// Database connection
include 'db.php';
$connection = $conn;

// Get employee_id from URL
$employee_id = filter_input(INPUT_GET, 'employee_id', FILTER_VALIDATE_INT);

// Get month and year from URL or use current
$month = filter_input(INPUT_GET, 'month', FILTER_VALIDATE_INT) ?: date('n');
$year = filter_input(INPUT_GET, 'year', FILTER_VALIDATE_INT) ?: date('Y');

// Handle form submissions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        if ($_POST['action'] === 'edit_attendance') {
            $attendance_date = $_POST['attendance_date'];
            $status = $_POST['status'];
            $check_in = $_POST['check_in'];
            $check_out = $_POST['check_out'];
            $notes = $_POST['notes'];

            // Check if this date is a holiday - don't allow editing holidays
            $sql_check_holiday = "SELECT holiday_name FROM taam_holidays WHERE holiday_date = ?";
            $stmt_check_holiday = $connection->prepare($sql_check_holiday);
            $stmt_check_holiday->bind_param("s", $attendance_date);
            $stmt_check_holiday->execute();
            $result_holiday = $stmt_check_holiday->get_result();
            
            if ($result_holiday->num_rows > 0) {
                $holiday = $result_holiday->fetch_assoc();
                $error_message = "Cannot modify attendance on holiday: " . $holiday['holiday_name'];
                header("Location: " . $_SERVER['PHP_SELF'] . "?employee_id=" . $employee_id . "&month=" . $month . "&year=" . $year . "&error=" . urlencode($error_message));
                exit();
            }
            $stmt_check_holiday->close();

            // Calculate working hours and late minutes
            $working_hours = 0;
            $late_minutes = 0;

            if ($status === 'present' || $status === 'late' || $status === 'halfday') {
                if ($check_in && $check_out) {
                    // Calculate working hours
                    $check_in_time = strtotime($check_in);
                    $check_out_time = strtotime($check_out);
                    $working_hours = round(($check_out_time - $check_in_time) / 3600, 1);

                    // Get expected schedule for this day to calculate late minutes - USING FACULTY LOADS
                    $day_of_week = date('l', strtotime($attendance_date));
                    $sql_schedule = "SELECT time_start FROM em_faculty_loads WHERE employee_id = ? AND day = ?";
                    $stmt_schedule = $connection->prepare($sql_schedule);
                    $stmt_schedule->bind_param("is", $employee_id, $day_of_week);
                    $stmt_schedule->execute();
                    $result_schedule = $stmt_schedule->get_result();

                    if ($result_schedule->num_rows > 0) {
                        $schedule = $result_schedule->fetch_assoc();
                        $expected_start = strtotime($schedule['time_start']);
                        if ($check_in_time > $expected_start) {
                            $late_minutes = round(($check_in_time - $expected_start) / 60);
                        }
                    } else {
                        // Default to 9:00 AM if no schedule found
                        $expected_start = strtotime('06:00:00');
                        if ($check_in_time > $expected_start) {
                            $late_minutes = round(($check_in_time - $expected_start) / 60);
                        }
                    }
                    $stmt_schedule->close();

                    // *** CRITICAL FIX: Auto-update status to 'late' if late_minutes > 0 ***
                    if ($late_minutes > 0 && ($status === 'present' || $status === 'halfday')) {
                        $status = 'late';
                    }
                }
            }

            // Check if record exists in TAAM ATTENDANCE (using attendance_id)
            $sql_check = "SELECT attendance_id FROM taam_attendance WHERE employee_id = ? AND attendance_date = ?";
            $stmt_check = $connection->prepare($sql_check);
            $stmt_check->bind_param("is", $employee_id, $attendance_date);
            $stmt_check->execute();
            $result_check = $stmt_check->get_result();

            if ($result_check->num_rows > 0) {
                // Update existing record
                $sql_update = "UPDATE taam_attendance 
                            SET STATUS = ?, check_in = ?, check_out = ?, working_hours = ?, late_minutes = ?, notes = ?
                            WHERE employee_id = ? AND attendance_date = ?";
                $stmt_update = $connection->prepare($sql_update);
                $stmt_update->bind_param("sssdisis", $status, $check_in, $check_out, $working_hours, $late_minutes, $notes, $employee_id, $attendance_date);
                $stmt_update->execute();
                $stmt_update->close();
            } else {
                // Insert new record
                $sql_insert = "INSERT INTO taam_attendance (employee_id, attendance_date, STATUS, check_in, check_out, working_hours, late_minutes, notes)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?)";
                $stmt_insert = $connection->prepare($sql_insert);
                $stmt_insert->bind_param("issssdis", $employee_id, $attendance_date, $status, $check_in, $check_out, $working_hours, $late_minutes, $notes);
                $stmt_insert->execute();
                $stmt_insert->close();
            }

            $stmt_check->close();

            // AUTO-UPDATE FACULTY ATTENDANCE LOGS BASED ON TEACHING SCHEDULE
            if ($status === 'present' || $status === 'late') {
                $day_of_week = date('l', strtotime($attendance_date));

                // Get faculty loads for this day
                $sql_faculty_loads = "SELECT day, time_start, time_end, subject_code, room 
                                    FROM em_faculty_loads 
                                    WHERE employee_id = ? AND day = ?";
                $stmt_loads = $connection->prepare($sql_faculty_loads);
                $stmt_loads->bind_param("is", $employee_id, $day_of_week);
                $stmt_loads->execute();
                $result_loads = $stmt_loads->get_result();

                while ($class = $result_loads->fetch_assoc()) {
                    $class_start_time = strtotime($class['time_start']);
                    $class_end_time = strtotime($class['time_end']);
                    $check_in_time = strtotime($check_in);
                    $check_out_time = strtotime($check_out);

                    // Check if faculty was present during this class
                    $class_status = 'absent';
                    $class_late_minutes = 0;
                    $actual_time_in = null;
                    $actual_time_out = null;

                    if ($check_in_time <= $class_end_time && $check_out_time >= $class_start_time) {
                        $class_status = 'present';
                        $actual_time_in = ($check_in_time <= $class_start_time) ? $class['time_start'] : $check_in;
                        $actual_time_out = ($check_out_time >= $class_end_time) ? $class['time_end'] : $check_out;

                        // Calculate late minutes for this specific class
                        if (strtotime($actual_time_in) > $class_start_time) {
                            $class_late_minutes = round((strtotime($actual_time_in) - $class_start_time) / 60);
                        }

                        if ($class_late_minutes > 0) {
                            $class_status = 'late';
                        }
                    }

                    // Check if log already exists for this class
                    $sql_check_log = "SELECT id FROM taam_faculty_attendance_logs 
                                    WHERE employee_id = ? AND attendance_date = ? 
                                    AND class_day = ? AND class_time_start = ? AND subject_code = ?";
                    $stmt_check_log = $connection->prepare($sql_check_log);
                    $stmt_check_log->bind_param("issss", $employee_id, $attendance_date, $class['day'], $class['time_start'], $class['subject_code']);
                    $stmt_check_log->execute();
                    $result_check_log = $stmt_check_log->get_result();

                    if ($result_check_log->num_rows > 0) {
                        // Update existing log
                        $sql_update_log = "UPDATE taam_faculty_attendance_logs 
                                        SET actual_time_in = ?, actual_time_out = ?, STATUS = ?, late_minutes = ?, notes = ?
                                        WHERE employee_id = ? AND attendance_date = ? 
                                        AND class_day = ? AND class_time_start = ? AND subject_code = ?";
                        $stmt_update_log = $connection->prepare($sql_update_log);
                        $stmt_update_log->bind_param(
                            "sssisissss",
                            $actual_time_in,
                            $actual_time_out,
                            $class_status,
                            $class_late_minutes,
                            $notes,
                            $employee_id,
                            $attendance_date,
                            $class['day'],
                            $class['time_start'],
                            $class['subject_code']
                        );
                        $stmt_update_log->execute();
                        $stmt_update_log->close();
                    } else {
                        // Insert new log
                        $sql_insert_log = "INSERT INTO taam_faculty_attendance_logs 
                                        (employee_id, attendance_date, class_day, class_time_start, class_time_end, 
                                        subject_code, room, actual_time_in, actual_time_out, STATUS, late_minutes, notes)
                                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)";
                        $stmt_insert_log = $connection->prepare($sql_insert_log);
                        $stmt_insert_log->bind_param(
                            "isssssssssis",
                            $employee_id,
                            $attendance_date,
                            $class['day'],
                            $class['time_start'],
                            $class['time_end'],
                            $class['subject_code'],
                            $class['room'],
                            $actual_time_in,
                            $actual_time_out,
                            $class_status,
                            $class_late_minutes,
                            $notes
                        );
                        $stmt_insert_log->execute();
                        $stmt_insert_log->close();
                    }

                    $stmt_check_log->close();
                }

                $stmt_loads->close();
            }

            // Redirect to refresh data
            header("Location: " . $_SERVER['PHP_SELF'] . "?employee_id=" . $employee_id . "&month=" . $month . "&year=" . $year);
            exit();
        } elseif ($_POST['action'] === 'delete_attendance') {
            $attendance_date = $_POST['attendance_date'];
            
            // Check if this date is a holiday - don't allow deleting holidays
            $sql_check_holiday = "SELECT holiday_name FROM taam_holidays WHERE holiday_date = ?";
            $stmt_check_holiday = $connection->prepare($sql_check_holiday);
            $stmt_check_holiday->bind_param("s", $attendance_date);
            $stmt_check_holiday->execute();
            $result_holiday = $stmt_check_holiday->get_result();
            
            if ($result_holiday->num_rows > 0) {
                $holiday = $result_holiday->fetch_assoc();
                $error_message = "Cannot delete attendance on holiday: " . $holiday['holiday_name'];
                header("Location: " . $_SERVER['PHP_SELF'] . "?employee_id=" . $employee_id . "&month=" . $month . "&year=" . $year . "&error=" . urlencode($error_message));
                exit();
            }
            $stmt_check_holiday->close();
            
            // Delete from taam_attendance
            $sql_delete = "DELETE FROM taam_attendance WHERE employee_id = ? AND attendance_date = ?";
            $stmt_delete = $connection->prepare($sql_delete);
            $stmt_delete->bind_param("is", $employee_id, $attendance_date);
            $stmt_delete->execute();
            $stmt_delete->close();
            
            // Also delete from faculty attendance logs
            $sql_delete_logs = "DELETE FROM taam_faculty_attendance_logs WHERE employee_id = ? AND attendance_date = ?";
            $stmt_delete_logs = $connection->prepare($sql_delete_logs);
            $stmt_delete_logs->bind_param("is", $employee_id, $attendance_date);
            $stmt_delete_logs->execute();
            $stmt_delete_logs->close();
            
            // Redirect to refresh data
            header("Location: " . $_SERVER['PHP_SELF'] . "?employee_id=" . $employee_id . "&month=" . $month . "&year=" . $year);
            exit();
        }
    }
}

// If no employee_id provided, show employee selection
if (!$employee_id) {
    displayEmployeeSelection($connection);
} else {
    displayCalendarView($connection, $employee_id, $month, $year);
}

function displayEmployeeSelection($connection) {
    echo "<div class='container mt-5'>
            <div class='card'>
                <div class='card-header text-center'>
                    <h3><i class='fas fa-users me-2'></i>Select Employee to View Attendance Calendar</h3>
                </div>
                <div class='card-body'>
                    <div class='row'>";

    $sql_employees = "SELECT employee_id, first_name, last_name, department, position FROM em_employee ORDER BY first_name";
    $result_employees = $connection->query($sql_employees);

    if ($result_employees->num_rows > 0) {
        while ($emp = $result_employees->fetch_assoc()) {
            echo "<div class='col-md-4 mb-3'>
                    <div class='card employee-card'>
                        <div class='card-body text-center'>
                            <h5 class='card-title text-white'>" . htmlspecialchars($emp['first_name'] . ' ' . $emp['last_name']) . "</h5>
                            <p class='card-text text-white'>" . htmlspecialchars($emp['position']) . "</p>
                            <p class='card-text text-white'>" . htmlspecialchars($emp['department']) . "</p>
                            <a href='?employee_id=" . $emp['employee_id'] . "&month=" . date('n') . "&year=" . date('Y') . "' class='btn btn-primary btn-sm'>
                                <i class='fas fa-calendar me-1'></i>View Calendar
                            </a>
                        </div>
                    </div>
                </div>";
        }
    } else {
        echo "<div class='col-12 text-center'>
                <p class='text-white'>No employees found in the system.</p>
            </div>";
    }

    echo "</div></div></div></div>";
}

function displayCalendarView($connection, $employee_id, $month, $year) {
    // Get employee information
    $sql_employee = "SELECT employee_id, first_name, middle, last_name, position, department, status, date_hired 
                    FROM em_employee 
                    WHERE employee_id = ?";
    $stmt = $connection->prepare($sql_employee);
    $stmt->bind_param("i", $employee_id);
    $stmt->execute();
    $result_employee = $stmt->get_result();
    $employee = $result_employee->fetch_assoc();
    $stmt->close();

    // Calculate calendar dates
    $first_day = mktime(0, 0, 0, $month, 1, $year);
    $days_in_month = date('t', $first_day);
    $month_name = date('F', $first_day);
    $day_of_week = date('w', $first_day);
    $day_of_week = $day_of_week == 0 ? 7 : $day_of_week;

    // Get attendance data for this employee and month
    $start_date = "$year-$month-01";
    $end_date = "$year-$month-$days_in_month";
    
    $sql_attendance = "SELECT attendance_date, status, check_in, check_out, working_hours, late_minutes, notes 
                    FROM taam_attendance 
                    WHERE employee_id = ? 
                    AND attendance_date BETWEEN ? AND ?
                    ORDER BY attendance_date";
    $stmt = $connection->prepare($sql_attendance);
    $stmt->bind_param("iss", $employee_id, $start_date, $end_date);
    $stmt->execute();
    $result_attendance = $stmt->get_result();
    
    $attendance_data = [];
    while ($row = $result_attendance->fetch_assoc()) {
        $attendance_data[$row['attendance_date']] = $row;
    }
    $stmt->close();

    // GET HOLIDAY DATA FOR THIS MONTH
    $sql_holidays = "SELECT holiday_date, holiday_name, holiday_type, description 
                    FROM taam_holidays 
                    WHERE holiday_date BETWEEN ? AND ? 
                    ORDER BY holiday_date";
    $stmt_holidays = $connection->prepare($sql_holidays);
    $stmt_holidays->bind_param("ss", $start_date, $end_date);
    $stmt_holidays->execute();
    $result_holidays = $stmt_holidays->get_result();
    
    $holiday_data = [];
    while ($row = $result_holidays->fetch_assoc()) {
        $holiday_data[$row['holiday_date']] = $row;
    }
    $stmt_holidays->close();

    // Get all employees for dropdown
    $sql_all_employees = "SELECT employee_id, first_name, last_name FROM em_employee ORDER BY first_name";
    $result_all_employees = $connection->query($sql_all_employees);

    // Calculate statistics
    $stats = calculateMonthlyStats($attendance_data, $holiday_data, $month, $year);

    echo "<div class='container mt-4'>
            <div class='card shadow-lg'>
                <div class='card-header text-center'>
                    <h3 class='mb-0'><i class='fas fa-calendar-alt me-2'></i>Attendance Calendar</h3>
                    <div class='mt-2'>
                        <span class='department-badge'>
                            <i class='fas fa-sitemap me-2'></i>" . htmlspecialchars($employee['department']) . " Department
                        </span>
                    </div>
                </div>
                <div class='card-body'>";

    // Display error message if exists
    if (isset($_GET['error'])) {
        echo "<div class='alert alert-danger alert-dismissible fade show' role='alert'>
                <i class='fas fa-exclamation-triangle me-2'></i>" . htmlspecialchars($_GET['error']) . "
                <button type='button' class='btn-close' data-bs-dismiss='alert'></button>
            </div>";
    }

    // Back button and Employee header
    echo "<div class='d-flex justify-content-between align-items-center mb-4'>
            <a href='" . $_SERVER['PHP_SELF'] . "' class='btn btn-outline-secondary'>
                <i class='fas fa-arrow-left me-2'></i>Back to Employees
            </a>
            <div class='text-center'>
                <div class='employee-name'>
                    " . htmlspecialchars($employee['first_name'] . ' ' . ($employee['middle'] ? $employee['middle'] . ' ' : '') . $employee['last_name']) . "
                </div>
                <div class='employee-info'>
                    <i class='fas fa-id-card me-2'></i>Employee ID: EMP-" . str_pad($employee['employee_id'], 4, '0', STR_PAD_LEFT) . " |
                    <i class='fas fa-briefcase me-2'></i>" . htmlspecialchars($employee['position']) . "
                </div>
            </div>
            <div style='width: 120px;'></div> <!-- Spacer for balance -->
        </div>";

    // Manual Time Entry Form
    echo "<div class='manual-time-form mb-4'>
            <h5 class='mb-3'><i class='fas fa-clock me-2'></i>Manual Time Entry</h5>
            <form method='POST' id='manualTimeForm'>
                <input type='hidden' name='action' value='edit_attendance'>
                <div class='row'>
                    <div class='col-md-3'>
                        <label for='attendance_date' class='form-label'>Date</label>
                        <input type='date' class='form-control' id='attendance_date' name='attendance_date'
                            value='" . date('Y-m-d') . "' required>
                    </div>
                    <div class='col-md-2'>
                        <label for='check_in' class='form-label'>Time In</label>
                        <input type='time' class='form-control' id='check_in' name='check_in' value='08:00' required>
                    </div>
                    <div class='col-md-2'>
                        <label for='check_out' class='form-label'>Time Out</label>
                        <input type='time' class='form-control' id='check_out' name='check_out' value='17:00' required>
                    </div>
                    <div class='col-md-3'>
                        <label for='status' class='form-label'>Status</label>
                        <select class='form-select' id='status' name='status' required>
                            <option value='present'>Present</option>
                            <option value='late'>Late</option>
                            <option value='halfday'>Half Day</option>
                            <option value='leave'>Leave</option>
                            <option value='absent'>Absent</option>
                        </select>
                    </div>
                    <div class='col-md-2 d-flex align-items-end'>
                        <button type='submit' class='btn btn-primary w-100'>
                            <i class='fas fa-save me-2'></i>Save Attendance
                        </button>
                    </div>
                </div>
                <div class='row mt-3'>
                    <div class='col-md-12'>
                        <label for='notes' class='form-label'>Notes (Optional)</label>
                        <textarea class='form-control' id='notes' name='notes' rows='2' placeholder='Add any notes...'></textarea>
                    </div>
                </div>

                <!-- Auto Calculation Results -->
                <div class='row mt-3' id='calculationResults' style='display: none;'>
                    <div class='col-md-12'>
                        <div class='shift-info-box'>
                            <h6 class='calculation-title'><i class='fas fa-calculator me-2'></i>Auto Calculation Results</h6>
                            <div class='row'>
                                <div class='col-md-3'>
                                    <strong class='calculation-label'>Working Hours:</strong>
                                    <div class='time-display calculation-value' id='calculatedHours'>0.0 hours</div>
                                </div>
                                <div class='col-md-3'>
                                    <strong class='calculation-label'>Late Minutes:</strong>
                                    <div class='time-display calculation-value' id='calculatedLate'>0 minutes</div>
                                </div>
                                <div class='col-md-3'>
                                    <strong class='calculation-label'>Expected Start:</strong>
                                    <div class='time-display calculation-value' id='expectedStart'>-</div>
                                </div>
                                <div class='col-md-3'>
                                    <strong class='calculation-label'>Status:</strong>
                                    <div class='time-display calculation-value' id='calculatedStatus'>-</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Late Warning -->
                <div class='row mt-2'>
                    <div class='col-md-12'>
                        <div id='lateWarning' class='late-warning' style='display: none;'>
                            <i class='fas fa-exclamation-triangle me-2'></i>
                            <span id='lateMessage'>Employee is late by 0 minutes</span>
                        </div>
                    </div>
                </div>
            </form>
        </div>";

    // Navigation and filters
    echo "<div class='filter-section mb-4'>
            <div class='row align-items-center'>
                <div class='col-md-4'>
                    <label for='employeeSelect' class='form-label'>Select Employee</label>
                    <select class='form-select' id='employeeSelect' onchange='location = this.value;'>
                        <option value=''>Select Employee...</option>";
    $result_all_employees->data_seek(0);
    while ($emp = $result_all_employees->fetch_assoc()) {
        $selected = $emp['employee_id'] == $employee_id ? 'selected' : '';
        echo "<option value='?employee_id=" . $emp['employee_id'] . "&month=$month&year=$year' $selected>
                " . htmlspecialchars($emp['first_name'] . ' ' . $emp['last_name']) . "
            </option>";
    }
    echo "</select>
                </div>
                <div class='col-md-4 text-center'>
                    <div class='month-navigation'>
                        <a href='?employee_id=$employee_id&month=" . ($month-1) . "&year=$year' class='btn btn-sm btn-outline-primary me-2'>
                            <i class='fas fa-chevron-left'></i>
                        </a>
                        <span class='selected-date-display'><strong>$month_name $year</strong></span>
                        <a href='?employee_id=$employee_id&month=" . ($month+1) . "&year=$year' class='btn btn-sm btn-outline-primary ms-2'>
                            <i class='fas fa-chevron-right'></i>
                        </a>
                    </div>
                </div>
                <div class='col-md-4 text-end'>
                    <a href='?employee_id=$employee_id&month=" . date('n') . "&year=" . date('Y') . "' class='btn btn-sm btn-primary me-2'>
                        <i class='fas fa-calendar-day'></i> Current Month
                    </a>
                    <a href='" . $_SERVER['PHP_SELF'] . "' class='btn btn-sm btn-secondary'>
                        <i class='fas fa-list'></i> All Employees
                    </a>
                </div>
            </div>
        </div>";

    // Statistics
    echo "<div class='stats-section mb-4'>
            <div class='row text-center'>
                <div class='col-md-2 mb-3'>
                    <div class='stat-card bg-present'>
                        <h4>" . $stats['present'] . "</h4>
                        <small>Present</small>
                    </div>
                </div>
                <div class='col-md-2 mb-3'>
                    <div class='stat-card bg-late'>
                        <h4>" . $stats['late'] . "</h4>
                        <small>Late</small>
                    </div>
                </div>
                <div class='col-md-2 mb-3'>
                    <div class='stat-card bg-absent'>
                        <h4>" . $stats['absent'] . "</h4>
                        <small>Absent</small>
                    </div>
                </div>
                <div class='col-md-2 mb-3'>
                    <div class='stat-card bg-halfday'>
                        <h4>" . $stats['halfday'] . "</h4>
                        <small>Half Day</small>
                    </div>
                </div>
                <div class='col-md-2 mb-3'>
                    <div class='stat-card bg-leave'>
                        <h4>" . $stats['leave'] . "</h4>
                        <small>Leave</small>
                    </div>
                </div>
                <div class='col-md-2 mb-3'>
                    <div class='stat-card bg-holiday'>
                        <h4>" . $stats['holiday'] . "</h4>
                        <small>Holiday</small>
                    </div>
                </div>
            </div>
        </div>";

    // Calendar - Medium Size
    echo "<div class='calendar-container-medium'>
            <table class='calendar-table-medium'>
                <thead>
                    <tr>
                        <th class='calendar-header-medium'>Mon</th>
                        <th class='calendar-header-medium'>Tue</th>
                        <th class='calendar-header-medium'>Wed</th>
                        <th class='calendar-header-medium'>Thu</th>
                        <th class='calendar-header-medium'>Fri</th>
                        <th class='calendar-header-medium'>Sat</th>
                        <th class='calendar-header-medium'>Sun</th>
                    </tr>
                </thead>
                <tbody>";

    // Start with empty cells for days before the first day of month
    echo "<tr>";
    for ($i = 1; $i < $day_of_week; $i++) {
        echo "<td class='calendar-day-medium empty-day-medium'></td>";
    }

    // Fill in the days of the month
    $current_day = 1;
    while ($current_day <= $days_in_month) {
        if ($day_of_week == 8) {
            echo "</tr><tr>";
            $day_of_week = 1;
        }

        $current_date = "$year-$month-" . sprintf("%02d", $current_day);
        $is_today = ($current_date == date('Y-m-d')) ? 'today' : '';
        $attendance_info = $attendance_data[$current_date] ?? null;
        $holiday_info = $holiday_data[$current_date] ?? null;
        
        echo "<td class='calendar-day-medium $is_today'>";
        echo renderCalendarDay($current_day, $current_date, $attendance_info, $holiday_info, $employee_id, $month, $year);
        echo "</td>";

        $current_day++;
        $day_of_week++;
    }

    // Fill remaining cells with empty days
    while ($day_of_week <= 7) {
        echo "<td class='calendar-day-medium empty-day-medium'></td>";
        $day_of_week++;
    }

    echo "</tr></tbody></table></div>";

    echo "</div></div></div>";
}

function renderCalendarDay($day, $date, $attendance_info, $holiday_info, $employee_id, $month, $year) {
    $day_class = '';
    $status_text = '';
    $time_info = '';
    $late_info = '';
    $hours_info = '';
    $notes_info = '';
    $action_buttons = '';

    // Check if it's a holiday first (holidays take priority)
    if ($holiday_info) {
        $day_class = 'holiday';
        $status_text = 'HOLIDAY';
        $holiday_name = htmlspecialchars($holiday_info['holiday_name']);
        $notes_info = "<div class='notes-info-medium holiday-notes-medium' title='$holiday_name'>
                        <small><i class='fas fa-star me-1'></i>$holiday_name</small>
                    </div>";
        
        // No action buttons for holidays (they're read-only)
        $action_buttons = "
            <div class='action-buttons-medium mt-1'>
                <button type='button' class='btn btn-sm btn-secondary' disabled>
                    <i class='fas fa-lock'></i>
                </button>
            </div>
        ";
    } 
    // If not a holiday, show attendance data
    else if ($attendance_info) {
        $day_class = $attendance_info['status'];
        $status_text = strtoupper($attendance_info['status']);
        
        if ($attendance_info['check_in']) {
            $time_info = "<div class='time-info-medium'>
                            <small><i class='fas fa-sign-in-alt'></i> " . date('g:i', strtotime($attendance_info['check_in'])) . "</small>";
            if ($attendance_info['check_out']) {
                $time_info .= "<br><small><i class='fas fa-sign-out-alt'></i> " . date('g:i', strtotime($attendance_info['check_out'])) . "</small>";
            }
            $time_info .= "</div>";
        }
        
        if ($attendance_info['working_hours'] > 0) {
            $hours_info = "<div class='hours-info-medium'><small>" . $attendance_info['working_hours'] . "h</small></div>";
        }
        
        if ($attendance_info['late_minutes'] > 0) {
            $late_info = "<div class='late-minutes-display-medium'><i class='fas fa-clock'></i> " . $attendance_info['late_minutes'] . "m</div>";
        }

        if (!empty($attendance_info['notes'])) {
            $truncated_notes = strlen($attendance_info['notes']) > 20 ? 
                substr($attendance_info['notes'], 0, 20) . '...' : 
                $attendance_info['notes'];
            $notes_info = "<div class='notes-info-medium' title='" . htmlspecialchars($attendance_info['notes']) . "'>
                            <small><i class='fas fa-sticky-note me-1'></i>" . htmlspecialchars($truncated_notes) . "</small>
                        </div>";
        }

        $action_buttons = "
            <div class='action-buttons-medium mt-1'>
                <button type='button' class='btn btn-sm btn-warning edit-btn' 
                        data-date='$date' 
                        data-status='" . $attendance_info['status'] . "'
                        data-check_in='" . $attendance_info['check_in'] . "'
                        data-check_out='" . $attendance_info['check_out'] . "'
                        data-notes='" . htmlspecialchars($attendance_info['notes']) . "'
                        data-late_minutes='" . $attendance_info['late_minutes'] . "'>
                    <i class='fas fa-edit'></i>
                </button>
                <button type='button' class='btn btn-sm btn-danger delete-btn' data-date='$date'>
                    <i class='fas fa-trash'></i>
                </button>
            </div>
        ";
    } else {
        $action_buttons = "
            <div class='action-buttons-medium mt-1'>
                <button type='button' class='btn btn-sm btn-success add-btn' data-date='$date'>
                    <i class='fas fa-plus'></i>
                </button>
            </div>
        ";
    }

    $is_weekend = (date('N', strtotime($date)) >= 6) ? 'weekend' : '';
    
    return "
        <div class='calendar-day-content-medium $day_class $is_weekend'>
            <div class='day-number-medium'>$day</div>
            <div class='attendance-status-medium'>$status_text</div>
            $time_info
            $hours_info
            $late_info
            $notes_info
            $action_buttons
        </div>
    ";
}

function calculateMonthlyStats($attendance_data, $holiday_data, $month, $year) {
    $stats = [
        'present' => 0,
        'absent' => 0,
        'late' => 0,
        'halfday' => 0,
        'holiday' => count($holiday_data),
        'leave' => 0
    ];

    foreach ($attendance_data as $date => $record) {
        if (!isset($holiday_data[$date]) && isset($stats[$record['status']])) {
            $stats[$record['status']]++;
        }
    }

    return $stats;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>TAAM - Attendance Calendar</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --bg-primary: #0f0f23;
            --bg-secondary: #1a1a2e;
            --bg-tertiary: #16213e;
            --bg-card: #252545;
            --text-primary: #ffffff;
            --text-secondary: #b8b8d4;
            --text-muted: #8b8ba7;
            --accent: #00d9ff;
            --accent-hover: #00bfef;
            --success: #00ff88;
            --danger: #ff4757;
            --warning: #ffa502;
            --info: #17a2b8;
            --border: #3a3a5c;
            --shadow: rgba(0, 0, 0, 0.5);
            --gradient: linear-gradient(135deg, var(--accent), #6c5ce7);
        }

        /* Main Layout */
        body {
            background: linear-gradient(135deg, var(--bg-primary) 0%, var(--bg-secondary) 50%, var(--bg-tertiary) 100%);
            color: var(--text-primary);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            margin: 0;
            padding: 0;
        }

        .main-content {
            margin-left: 250px;
            padding: 20px;
            transition: margin-left 0.3s ease;
        }

        @media (max-width: 768px) {
            .main-content {
                margin-left: 0;
                padding: 15px;
            }
        }

        .container {
            max-width: 95%;
            margin: 0 auto;
        }

        /* Card Styles */
        .card {
            background: var(--bg-secondary);
            border: 1px solid var(--border);
            border-radius: 15px;
            box-shadow: 0 8px 32px var(--shadow);
        }

        .card-header {
            background: linear-gradient(135deg, var(--bg-primary) 0%, var(--accent) 100%);
            border-bottom: 1px solid var(--border);
            color: var(--text-primary);
            font-weight: 600;
        }

        /* Employee Selection */
        .employee-card {
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            cursor: pointer;
            background: rgba(255, 255, 255, 0.1) !important;
        }

        .employee-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 25px var(--shadow);
            background: rgba(255, 255, 255, 0.15) !important;
        }

        .employee-card .card-title,
        .employee-card .card-text {
            color: var(--text-primary) !important;
        }

        /* Employee Info */
        .employee-name {
            font-size: 1.8em;
            font-weight: 700;
            color: var(--accent);
            margin-bottom: 5px;
        }

        .employee-info {
            color: var(--text-secondary);
            font-size: 1.1em;
        }

        .department-badge {
            background: rgba(0, 217, 255, 0.2);
            border: 1px solid var(--accent);
            border-radius: 20px;
            padding: 5px 15px;
            font-size: 0.9em;
            color: var(--accent);
        }

        /* Filter Section */
        .filter-section {
            background: rgba(255, 255, 255, 0.05);
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
        }

        .month-navigation {
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .selected-date-display {
            font-size: 1.3em;
            font-weight: 600;
            color: var(--accent);
            margin: 0 15px;
        }

        /* Statistics */
        .stats-section {
            margin-bottom: 20px;
        }

        .stat-card {
            background: rgba(255, 255, 255, 0.1);
            border-radius: 10px;
            padding: 15px;
            text-align: center;
            transition: transform 0.3s ease;
        }

        .stat-card:hover {
            transform: scale(1.05);
        }

        .stat-card h4 {
            margin: 0;
            font-weight: 700;
            font-size: 2em;
            color: var(--text-primary);
        }

        .stat-card small {
            font-size: 0.9em;
            opacity: 0.8;
            color: var(--text-primary);
        }

        .bg-present { background: linear-gradient(135deg, rgba(0, 255, 136, 0.3) 0%, rgba(0, 255, 136, 0.1) 100%); border: 1px solid var(--success); }
        .bg-late { background: linear-gradient(135deg, rgba(255, 165, 2, 0.3) 0%, rgba(255, 165, 2, 0.1) 100%); border: 1px solid var(--warning); }
        .bg-absent { background: linear-gradient(135deg, rgba(255, 71, 87, 0.3) 0%, rgba(255, 71, 87, 0.1) 100%); border: 1px solid var(--danger); }
        .bg-halfday { background: linear-gradient(135deg, rgba(108, 92, 231, 0.3) 0%, rgba(108, 92, 231, 0.1) 100%); border: 1px solid #6c5ce7; }
        .bg-leave { background: linear-gradient(135deg, rgba(23, 162, 184, 0.3) 0%, rgba(23, 162, 184, 0.1) 100%); border: 1px solid var(--info); }
        .bg-holiday { background: linear-gradient(135deg, rgba(255, 165, 2, 0.3) 0%, rgba(255, 165, 2, 0.1) 100%); border: 1px solid var(--warning); }

        /* MEDIUM CALENDAR STYLES */
        .calendar-container-medium {
            background: linear-gradient(135deg, var(--bg-secondary) 0%, var(--bg-tertiary) 100%);
            border-radius: 15px;
            padding: 15px;
            box-shadow: 0 8px 32px var(--shadow);
            border: 1px solid rgba(255, 255, 255, 0.1);
            margin-bottom: 20px;
        }

        .calendar-table-medium {
            width: 100%;
            border-collapse: separate;
            border-spacing: 5px;
            background: transparent;
        }

        .calendar-header-medium {
            background: var(--gradient);
            color: var(--text-primary);
            font-weight: 600;
            text-align: center;
            padding: 10px 5px;
            border-radius: 8px;
            border: none;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            font-size: 0.8em;
            box-shadow: 0 4px 15px rgba(0, 217, 255, 0.3);
            width: 14.28%;
        }

        .calendar-day-medium {
            background: rgba(255, 255, 255, 0.05);
            border-radius: 8px;
            padding: 0;
            border: 2px solid transparent;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
            height: 120px;
            vertical-align: top;
            width: 14.28%;
        }

        .calendar-day-medium:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px var(--shadow);
            border-color: rgba(0, 217, 255, 0.5);
            background: rgba(255, 255, 255, 0.08);
        }

        .calendar-day-medium.empty-day-medium {
            background: rgba(255, 255, 255, 0.02);
            border: 2px dashed rgba(255, 255, 255, 0.1);
        }

        .calendar-day-medium.empty-day-medium:hover {
            transform: none;
            box-shadow: none;
            border-color: rgba(255, 255, 255, 0.1);
            background: rgba(255, 255, 255, 0.02);
        }

        .calendar-day-content-medium {
            padding: 6px;
            height: 100%;
            display: flex;
            flex-direction: column;
            position: relative;
        }

        .day-number-medium {
            font-size: 1em;
            font-weight: 700;
            color: var(--text-primary);
            margin-bottom: 3px;
            text-align: right;
        }

        .attendance-status-medium {
            font-size: 0.65em;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 2px 5px;
            border-radius: 15px;
            margin-bottom: 5px;
            text-align: center;
            background: rgba(0, 0, 0, 0.3);
        }

        .time-info-medium {
            font-size: 0.6em;
            color: var(--text-secondary);
            margin-bottom: 3px;
            line-height: 1.2;
        }

        .time-info-medium i {
            width: 10px;
            margin-right: 2px;
            opacity: 0.7;
        }

        .hours-info-medium {
            font-size: 0.65em;
            color: var(--success);
            font-weight: 600;
            text-align: center;
            background: rgba(0, 255, 136, 0.1);
            padding: 1px 3px;
            border-radius: 8px;
            margin-top: auto;
        }

        .late-minutes-display-medium {
            font-size: 0.6em;
            color: var(--text-primary);
            background: rgba(255, 71, 87, 0.8);
            padding: 2px 4px;
            border-radius: 6px;
            text-align: center;
            margin-top: 2px;
            font-weight: 600;
            border: 1px solid var(--danger);
        }

        .notes-info-medium {
            font-size: 0.55em;
            color: var(--warning);
            background: rgba(255, 165, 2, 0.1);
            padding: 2px 4px;
            border-radius: 4px;
            margin-top: 2px;
            border-left: 2px solid var(--warning);
            line-height: 1.1;
            max-height: 25px;
            overflow: hidden;
        }

        .notes-info-medium i {
            color: var(--warning);
            margin-right: 2px;
        }

        .action-buttons-medium {
            display: flex;
            gap: 3px;
            justify-content: center;
            margin-top: 3px;
        }

        .action-buttons-medium .btn {
            padding: 1px 4px;
            font-size: 0.6em;
            border-radius: 4px;
        }

        /* Holiday Styles for Medium Calendar */
        .calendar-day-medium.holiday .calendar-day-content-medium {
            background: linear-gradient(135deg, rgba(255, 165, 2, 0.25) 0%, rgba(255, 165, 2, 0.15) 100%) !important;
            border-left: 3px solid var(--warning) !important;
        }

        .calendar-day-medium.holiday .attendance-status-medium {
            background: rgba(255, 165, 2, 0.4) !important;
            color: var(--warning) !important;
            font-weight: 700;
        }

        .holiday-notes-medium {
            background: rgba(255, 165, 2, 0.2) !important;
            border-left: 2px solid var(--warning) !important;
            color: var(--warning) !important;
        }

        .holiday-notes-medium i {
            color: var(--warning) !important;
        }

        /* Attendance Status Colors for Medium Calendar */
        .calendar-day-medium.present .calendar-day-content-medium {
            background: linear-gradient(135deg, rgba(0, 255, 136, 0.15) 0%, rgba(0, 255, 136, 0.05) 100%);
            border-left: 3px solid var(--success);
        }

        .calendar-day-medium.late .calendar-day-content-medium {
            background: linear-gradient(135deg, rgba(255, 165, 2, 0.15) 0%, rgba(255, 165, 2, 0.05) 100%);
            border-left: 3px solid var(--warning);
        }

        .calendar-day-medium.absent .calendar-day-content-medium {
            background: linear-gradient(135deg, rgba(255, 71, 87, 0.15) 0%, rgba(255, 71, 87, 0.05) 100%);
            border-left: 3px solid var(--danger);
        }

        .calendar-day-medium.halfday .calendar-day-content-medium {
            background: linear-gradient(135deg, rgba(108, 92, 231, 0.15) 0%, rgba(108, 92, 231, 0.05) 100%);
            border-left: 3px solid #6c5ce7;
        }

        .calendar-day-medium.leave .calendar-day-content-medium {
            background: linear-gradient(135deg, rgba(23, 162, 184, 0.15) 0%, rgba(23, 162, 184, 0.05) 100%);
            border-left: 3px solid var(--info);
        }

        .calendar-day-medium.today .calendar-day-content-medium {
            background: linear-gradient(135deg, rgba(0, 217, 255, 0.2) 0%, rgba(0, 217, 255, 0.1) 100%);
            border: 2px solid var(--accent);
            box-shadow: 0 0 15px rgba(0, 217, 255, 0.3);
        }

        .calendar-day-medium.today .day-number-medium {
            color: var(--accent);
            font-weight: 800;
        }

        .calendar-day-medium.present .attendance-status-medium {
            background: rgba(0, 255, 136, 0.3);
            color: var(--success);
        }

        .calendar-day-medium.late .attendance-status-medium {
            background: rgba(255, 165, 2, 0.3);
            color: var(--warning);
        }

        .calendar-day-medium.absent .attendance-status-medium {
            background: rgba(255, 71, 87, 0.3);
            color: var(--danger);
        }

        .calendar-day-medium.halfday .attendance-status-medium {
            background: rgba(108, 92, 231, 0.3);
            color: #6c5ce7;
        }

        .calendar-day-medium.leave .attendance-status-medium {
            background: rgba(23, 162, 184, 0.3);
            color: var(--info);
        }

        /* Manual Time Form */
        .manual-time-form {
            background: var(--bg-secondary);
            border: 1px solid var(--border);
            border-radius: 10px;
            padding: 20px;
            margin-bottom: 20px;
        }

        .manual-time-form h5 {
            color: var(--accent);
            border-bottom: 1px solid var(--border);
            padding-bottom: 10px;
            margin-bottom: 20px;
        }

        .form-label {
            color: var(--text-primary);
            font-weight: 600;
        }

        .form-control, .form-select {
            background: var(--bg-tertiary);
            border: 1px solid var(--border);
            color: var(--text-primary);
        }

        .form-control:focus, .form-select:focus {
            background: var(--bg-card);
            border-color: var(--accent);
            box-shadow: 0 0 0 0.25rem rgba(0, 217, 255, 0.25);
            color: var(--text-primary);
        }

        .calculation-title {
            color: var(--text-primary) !important;
            font-weight: 600;
        }

        .calculation-label {
            color: var(--text-primary) !important;
            font-weight: 600;
        }

        .calculation-value {
            color: var(--text-primary) !important;
            font-weight: 600;
            font-size: 1em;
        }

        .time-display {
            font-weight: 600;
            color: var(--text-primary);
        }

        .late-warning {
            background: rgba(255, 165, 2, 0.2);
            border: 1px solid var(--warning);
            border-radius: 5px;
            padding: 10px;
            color: var(--warning);
            font-weight: 600;
        }

        .shift-info-box {
            background: rgba(0, 217, 255, 0.1);
            border: 1px solid var(--accent);
            border-radius: 8px;
            padding: 15px;
        }

        /* Modal Styles */
        .modal-content {
            background: var(--bg-secondary);
            border: 1px solid var(--border);
            color: var(--text-primary);
        }

        .modal-header {
            background: var(--gradient);
            border-bottom: 1px solid var(--border);
            color: var(--text-primary);
        }

        .modal-footer {
            border-top: 1px solid var(--border);
        }

        /* Animation */
        @keyframes pulseToday {
            0% { box-shadow: 0 0 0 0 rgba(0, 217, 255, 0.4); }
            70% { box-shadow: 0 0 0 8px rgba(0, 217, 255, 0); }
            100% { box-shadow: 0 0 0 0 rgba(0, 217, 255, 0); }
        }

        .calendar-day-medium.today {
            animation: pulseToday 2s infinite;
        }

        /* Responsive Design */
        @media (max-width: 768px) {
            .calendar-day-medium {
                height: 100px;
            }
            
            .calendar-header-medium {
                padding: 8px 3px;
                font-size: 0.7em;
            }
            
            .day-number-medium {
                font-size: 0.9em;
            }
            
            .attendance-status-medium {
                font-size: 0.6em;
                padding: 1px 3px;
            }
            
            .time-info-medium {
                font-size: 0.55em;
            }

            .notes-info-medium {
                font-size: 0.5em;
                padding: 1px 3px;
            }
            
            .action-buttons-medium {
                flex-direction: column;
                gap: 1px;
            }
            
            .action-buttons-medium .btn {
                font-size: 0.55em;
                padding: 1px 3px;
            }

            .main-content {
                padding: 10px;
            }
        }

        @media (max-width: 576px) {
            .calendar-day-medium {
                height: 80px;
            }
            
            .calendar-day-content-medium {
                padding: 3px;
            }
            
            .day-number-medium {
                font-size: 0.8em;
            }
            
            .attendance-status-medium {
                font-size: 0.5em;
            }
        }
    </style>
</head>
<body>

        
        <aside class="sidebar">
            <div class="sidebar-header">
                <div class="user-avatar">
                    <i class="fas fa-user-tie"></i>
                </div>
                <h1><?= htmlspecialchars($username) ?></h1>
                <div class="welcome-text">Administrator</div>
                <p class="welcome-text"><?= htmlspecialchars($employee_id) ?></p>
            </div>
            
            <h2>Admin Panel</h2>
            <ul>
                <li><a href="faculty.php" class="menu-link"><i class="fas fa-calendar-alt"></i> Shift Schedule</a></li>
                <li><a href="attendancetracking.php" class="menu-link"><i class="fas fa-clipboard-check"></i> Attendance Tracking</a></li>
                <li><a href="leave_approval.php" class="menu-link"><i class="fas fa-file-signature"></i> Leave Approval</a></li>
                <li><a href="overtimerequest.php" class="menu-link"><i class="fas fa-clock"></i> Overtime Request</a></li>
                <li><a href="calendar2.php" class="menu-link"><i class="fas fa-calendar-day"></i> Holiday Management</a></li>
                <li><a href="/hrms/index.php" class="menu-link"><i class="fas fa-home"></i> Back to Home</a></li>
            </ul>
        </aside> 

   <div class="main-content">
        <div class="container">
            <!-- Content will be generated by PHP -->
        </div>

        <!-- Edit/Add Attendance Modal -->
        <div class="modal fade" id="attendanceModal" tabindex="-1" aria-labelledby="attendanceModalLabel" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="attendanceModalLabel">Edit Attendance</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <form method="POST" id="editAttendanceForm">
                        <input type="hidden" name="action" value="edit_attendance">
                        <input type="hidden" name="attendance_date" id="modal_attendance_date">
                        <div class="modal-body">
                            <div class="mb-3">
                                <label for="modal_status" class="form-label">Status</label>
                                <select class="form-select" id="modal_status" name="status" required>
                                    <option value="present">Present</option>
                                    <option value="late">Late</option>
                                    <option value="halfday">Half Day</option>
                                    <option value="leave">Leave</option>
                                    <option value="absent">Absent</option>
                                </select>
                            </div>
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <label for="modal_check_in" class="form-label">Time In</label>
                                    <input type="time" class="form-control" id="modal_check_in" name="check_in" required>
                                </div>
                                <div class="col-md-6">
                                    <label for="modal_check_out" class="form-label">Time Out</label>
                                    <input type="time" class="form-control" id="modal_check_out" name="check_out" required>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label for="modal_notes" class="form-label">Notes</label>
                                <textarea class="form-control" id="modal_notes" name="notes" rows="3"></textarea>
                            </div>
                            <div class="mb-3" id="modalCalculationResults" style="display: none;">
                                <div class="shift-info-box">
                                    <h6 class='calculation-title'><i class='fas fa-calculator me-2'></i>Auto Calculation Results</h6>
                                    <div class='row'>
                                        <div class='col-md-6'>
                                            <strong class='calculation-label'>Working Hours:</strong>
                                            <div class='time-display calculation-value' id='modal_calculatedHours'>0.0 hours</div>
                                        </div>
                                        <div class='col-md-6'>
                                            <strong class='calculation-label'>Late Minutes:</strong>
                                            <div class='time-display calculation-value' id='modal_calculatedLate'>0 minutes</div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-primary">Save Changes</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Delete Confirmation Modal -->
        <div class="modal fade" id="deleteModal" tabindex="-1" aria-labelledby="deleteModalLabel" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="deleteModalLabel">Confirm Delete</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <form method="POST" id="deleteAttendanceForm">
                        <input type="hidden" name="action" value="delete_attendance">
                        <input type="hidden" name="attendance_date" id="delete_attendance_date">
                        <div class="modal-body">
                            <p>Are you sure you want to delete the attendance record for <strong id="delete_date_display"></strong>?</p>
                            <p class="text-warning"><i class="fas fa-exclamation-triangle me-2"></i>This action cannot be undone.</p>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-danger">Delete Attendance</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function calculateAttendance() {
            const date = document.getElementById('attendance_date').value;
            const checkIn = document.getElementById('check_in').value;
            const checkOut = document.getElementById('check_out').value;
            const statusSelect = document.getElementById('status');

            if (!date || !checkIn || !checkOut) {
                return;
            }

            const checkInTime = new Date(`1970-01-01T${checkIn}:00`);
            const checkOutTime = new Date(`1970-01-01T${checkOut}:00`);
            const workingHours = (checkOutTime - checkInTime) / (1000 * 60 * 60);

            let expectedStart = '06:00:00';
            const expectedStartTime = new Date(`1970-01-01T${expectedStart}`);
            let lateMinutes = 0;

            if (checkInTime > expectedStartTime) {
                lateMinutes = Math.round((checkInTime - expectedStartTime) / (1000 * 60));
            }

            let calculatedStatus = statusSelect.value;
            if (lateMinutes > 0 && (statusSelect.value === 'present' || statusSelect.value === 'halfday')) {
                calculatedStatus = 'late';
                statusSelect.value = 'late';
            }

            document.getElementById('calculatedHours').textContent = workingHours.toFixed(1) + ' hours';
            document.getElementById('calculatedLate').textContent = lateMinutes + ' minutes';
            document.getElementById('expectedStart').textContent = convertTo12Hour(expectedStart);
            document.getElementById('calculatedStatus').textContent = calculatedStatus.toUpperCase();

            const lateWarning = document.getElementById('lateWarning');
            const lateMessage = document.getElementById('lateMessage');
            if (lateMinutes > 0) {
                lateMessage.textContent = `Employee is late by ${lateMinutes} minutes (Expected: ${convertTo12Hour(expectedStart)})`;
                lateWarning.style.display = 'block';
            } else {
                lateWarning.style.display = 'none';
            }

            document.getElementById('calculationResults').style.display = 'block';
        }

        function calculateModalAttendance() {
            const date = document.getElementById('modal_attendance_date').value;
            const checkIn = document.getElementById('modal_check_in').value;
            const checkOut = document.getElementById('modal_check_out').value;
            const statusSelect = document.getElementById('modal_status');

            if (!date || !checkIn || !checkOut) {
                return;
            }

            const checkInTime = new Date(`1970-01-01T${checkIn}:00`);
            const checkOutTime = new Date(`1970-01-01T${checkOut}:00`);
            const workingHours = (checkOutTime - checkInTime) / (1000 * 60 * 60);

            let expectedStart = '06:00:00';
            const expectedStartTime = new Date(`1970-01-01T${expectedStart}`);
            let lateMinutes = 0;

            if (checkInTime > expectedStartTime) {
                lateMinutes = Math.round((checkInTime - expectedStartTime) / (1000 * 60));
            }

            if (lateMinutes > 0 && (statusSelect.value === 'present' || statusSelect.value === 'halfday')) {
                statusSelect.value = 'late';
            }

            document.getElementById('modal_calculatedHours').textContent = workingHours.toFixed(1) + ' hours';
            document.getElementById('modal_calculatedLate').textContent = lateMinutes + ' minutes';

            document.getElementById('modalCalculationResults').style.display = 'block';
        }

        function convertTo12Hour(time24h) {
            const [hours, minutes] = time24h.split(':');
            let hour = parseInt(hours);
            const ampm = hour >= 12 ? 'PM' : 'AM';
            hour = hour % 12;
            hour = hour ? hour : 12;
            return hour + ':' + minutes + ' ' + ampm;
        }

        document.addEventListener('DOMContentLoaded', function() {
            setTimeout(calculateAttendance, 500);
            
            document.getElementById('attendance_date').addEventListener('change', calculateAttendance);
            document.getElementById('check_in').addEventListener('change', calculateAttendance);
            document.getElementById('check_out').addEventListener('change', calculateAttendance);
            document.getElementById('status').addEventListener('change', calculateAttendance);

            document.getElementById('modal_check_in').addEventListener('change', calculateModalAttendance);
            document.getElementById('modal_check_out').addEventListener('change', calculateModalAttendance);
            document.getElementById('modal_status').addEventListener('change', calculateModalAttendance);

            document.querySelectorAll('.edit-btn').forEach(button => {
                button.addEventListener('click', function() {
                    const date = this.getAttribute('data-date');
                    const status = this.getAttribute('data-status');
                    const checkIn = this.getAttribute('data-check_in');
                    const checkOut = this.getAttribute('data-check_out');
                    const notes = this.getAttribute('data-notes');

                    document.getElementById('modal_attendance_date').value = date;
                    document.getElementById('modal_status').value = status;
                    document.getElementById('modal_check_in').value = checkIn;
                    document.getElementById('modal_check_out').value = checkOut;
                    document.getElementById('modal_notes').value = notes;

                    const modal = new bootstrap.Modal(document.getElementById('attendanceModal'));
                    modal.show();

                    setTimeout(calculateModalAttendance, 500);
                });
            });

            document.querySelectorAll('.add-btn').forEach(button => {
                button.addEventListener('click', function() {
                    const date = this.getAttribute('data-date');
                    
                    document.getElementById('modal_attendance_date').value = date;
                    document.getElementById('modal_status').value = 'present';
                    document.getElementById('modal_check_in').value = '08:00';
                    document.getElementById('modal_check_out').value = '17:00';
                    document.getElementById('modal_notes').value = '';

                    const modal = new bootstrap.Modal(document.getElementById('attendanceModal'));
                    modal.show();

                    setTimeout(calculateModalAttendance, 500);
                });
            });

            document.querySelectorAll('.delete-btn').forEach(button => {
                button.addEventListener('click', function() {
                    const date = this.getAttribute('data-date');
                    
                    document.getElementById('delete_attendance_date').value = date;
                    document.getElementById('delete_date_display').textContent = date;

                    const modal = new bootstrap.Modal(document.getElementById('deleteModal'));
                    modal.show();
                });
            });
        });
    </script>
</body>
</html>

<?php
// Close database connection
$connection->close();
?>