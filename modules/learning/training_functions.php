<?php
function getEmployeeTrainingHistory($pdo, $employeeId) {
    $stmt = $pdo->prepare("
        SELECT 
            ce.training_id,
            ce.completion_status,
            ce.enrolled_on,
            cp.course_name,
            cp.progress_percentage,
            cp.status AS progress_status,
            cp.virtual_completed,
            cp.training_completed
        FROM lad_course_enrollment ce
        LEFT JOIN lad_course_progress cp 
            ON ce.employee_id = cp.employee_id
        WHERE ce.employee_id = ?
        ORDER BY ce.enrolled_on DESC
    ");
    $stmt->execute([$employeeId]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

