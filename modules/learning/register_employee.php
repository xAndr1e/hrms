<?php
$mysqli = new mysqli("localhost", "root", "", "mock");
if ($mysqli->connect_error) {
    die("Database connection failed: " . $mysqli->connect_error);
}

$success = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $employee_id = trim($_POST['employee_id']);
    $password = trim($_POST['password']);

    if (!empty($employee_id) && !empty($password)) {
        // Check if user already exists
        $check = $mysqli->prepare("SELECT id FROM user_accounts WHERE employee_id = ?");
        $check->bind_param("s", $employee_id);
        $check->execute();
        $result = $check->get_result();

        if ($result->num_rows > 0) {
            $error = "Employee ID already exists.";
        } else {
            $stmt = $mysqli->prepare("INSERT INTO user_accounts (employee_id, password) VALUES (?, ?)");
            $stmt->bind_param("ss", $employee_id, $password);
            if ($stmt->execute()) {
                $success = "Account created successfully! You can now <a href='employee_login.php'>login</a>.";
            } else {
                $error = "Error creating account: " . $mysqli->error;
            }
        }
    } else {
        $error = "All fields are required.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register Employee - HRMS</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;600&display=swap" rel="stylesheet">
    <style>
        body {
            font-family: 'Poppins', sans-serif;
            margin: 0;
            padding: 0;
            background: linear-gradient(135deg, #141e30, #243b55);
            display: flex;
            justify-content: center;
            align-items: center;
            min-height: 100vh;
            color: #fff;
        }
        .register-container {
            background: #1e1e2f;
            padding: 40px;
            border-radius: 15px;
            box-shadow: 0 8px 20px rgba(0,0,0,0.6);
            width: 100%;
            max-width: 400px;
            text-align: center;
        }
        h1 {
            color: #ff9800;
            margin-bottom: 20px;
        }
        input {
            width: 100%;
            padding: 12px;
            margin: 8px 0;
            border: none;
            border-radius: 10px;
            background: #2c2c3e;
            color: white;
            font-size: 14px;
        }
        button {
            width: 100%;
            padding: 14px;
            background: #ff9800;
            border: none;
            border-radius: 10px;
            color: white;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
        }
        button:hover {
            background: #e68900;
        }
        .message {
            margin: 10px 0;
            font-size: 14px;
        }
        .error { color: #ff4d4d; }
        .success { color: #4caf50; }
    </style>
</head>
<body>
    <div class="register-container">
        <h1>Register Employee</h1>
        <?php if ($error): ?><div class="message error"><?php echo $error; ?></div><?php endif; ?>
        <?php if ($success): ?><div class="message success"><?php echo $success; ?></div><?php endif; ?>
        <form method="POST">
            <input type="text" name="employee_id" placeholder="Employee ID" required>
            <input type="password" name="password" placeholder="Password" required>
            <button type="submit">Register</button>
        </form>
    </div>
</body>
</html>
