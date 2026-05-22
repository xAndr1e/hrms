<?php
include "db.php";
session_start();

if (!isset($_SESSION['role']) || strtolower($_SESSION['role']) !== 'employee') {
    header("Location: login.php");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['survey_id']) && isset($_POST['employee_id'])) {
    $survey_id = $_POST['survey_id'];
    $employee_id = $_POST['employee_id'];
    $questions = $_POST['questions'] ?? [];
    
    try {
        $pdo->beginTransaction();
        
        // Check if already submitted
        $check_stmt = $pdo->prepare("SELECT submission_id FROM ee_survey_submissions WHERE survey_id = ? AND employee_id = ?");
        $check_stmt->execute([$survey_id, $employee_id]);
        
        if ($check_stmt->fetch()) {
            throw new Exception("You have already submitted this survey.");
        }
        
        // Insert submission record
        $submission_stmt = $pdo->prepare("INSERT INTO ee_survey_submissions (survey_id, employee_id, questions_answered) VALUES (?, ?, ?)");
        $submission_stmt->execute([$survey_id, $employee_id, count($questions)]);
        
        // Insert responses
        foreach ($questions as $question_id => $response) {
            $option_id = null;
            $response_text = null;
            $rating_value = null;
            
            // Determine response type based on question type
            $q_stmt = $pdo->prepare("SELECT question_type FROM ee_survey_questions WHERE question_id = ?");
            $q_stmt->execute([$question_id]);
            $question_type = $q_stmt->fetchColumn();
            
            if ($question_type === 'multiple_choice') {
                $option_id = $response;
            } elseif ($question_type === 'rating') {
                $rating_value = $response;
            } else {
                $response_text = $response;
            }
            
            $response_stmt = $pdo->prepare("INSERT INTO ee_survey_responses (survey_id, employee_id, question_id, option_id, response_text, rating_value) VALUES (?, ?, ?, ?, ?, ?)");
            $response_stmt->execute([$survey_id, $employee_id, $question_id, $option_id, $response_text, $rating_value]);
        }
        
        $pdo->commit();
        
        // Redirect with success message
        $_SESSION['success_message'] = "Survey submitted successfully!";
        header("Location: surveys_employee.php");
        exit;
        
    } catch (Exception $e) {
        $pdo->rollBack();
        $_SESSION['error_message'] = "Error submitting survey: " . $e->getMessage();
        header("Location: surveys_employee.php");
        exit;
    }
} else {
    $_SESSION['error_message'] = "Invalid request.";
    header("Location: surveys_employee.php");
    exit;
}
?>