<?php
$servername = "localhost";
$username = "root";
$password = "";
$dbname = "hrms_new";

$conn = new mysqli($servername, $username, $password, $dbname);
if ($conn->connect_error) { 
    die("Connection failed: " . $conn->connect_error); 
}

// --- CONFIGURATION ---
$threshold = 3.0; // Ratings below this trigger training recommendation

// --- Step 1: Find low-performing categories per employee ---
$sql = "
SELECT 
    pr.employee_id, 
    q.category, 
    AVG(pr.rating) AS avg_rating
FROM performance_results pr
JOIN questions q ON pr.question_id = q.id
GROUP BY pr.employee_id, q.category
HAVING avg_rating < $threshold
";

$result = $conn->query($sql);
$new_recommendations = 0;

if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $emp_id = intval($row['employee_id']);
        $category = $conn->real_escape_string($row['category']);

        // --- Step 2: Find related training from lad_training ---
        $training_sql = "SELECT training_id, program_title FROM lad_training WHERE program_title LIKE '%$category%' LIMIT 1";
        $training_res = $conn->query($training_sql);

        if ($training_res && $training_res->num_rows > 0) {
            $training = $training_res->fetch_assoc();
            $training_id = intval($training['training_id']);
            $program_title = $conn->real_escape_string($training['program_title']);

            // --- Step 3: Prevent duplicate entries ---
            $check_sql = "
                SELECT id FROM training_recommendations 
                WHERE employee_id = $emp_id AND training_id = $training_id
            ";
            $check_res = $conn->query($check_sql);

            if ($check_res->num_rows == 0) {
                $insert_sql = "
                    INSERT INTO training_recommendations 
                    (employee_id, training_id, category, recommendation_text, status, date_recommended, created_at)
                    VALUES 
                    ($emp_id, $training_id, '$category', 
                    'Recommended training in $program_title due to low performance in $category.', 
                    'Pending', NOW(), NOW())
                ";
                $conn->query($insert_sql);
                $new_recommendations++;
            }
        }
    }
}

// --- Step 4: Return feedback ---
if ($new_recommendations > 0) {
    $message = "✅ $new_recommendations new training recommendation(s) successfully generated!";
} else {
    $message = "✅ No new recommendations — all employees performing above threshold.";
}

$conn->close();

// --- Step 5: Redirect back with alert ---
echo "
<script>
alert('$message');
window.location.href = 'performance_ranking.php';
</script>
";
?>
