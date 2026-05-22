<?php
include 'db.php';

$connection = new mysqli($servername, $username, $password, $database);
if ($connection->connect_error) die("Connection failed: " . $connection->connect_error);

if (isset($_POST['document_id']) && isset($_FILES['pdf_file'])) {
    $document_id = intval($_POST['document_id']);
    $pdf_tmp = $_FILES['pdf_file']['tmp_name'];

    if (is_uploaded_file($pdf_tmp)) {
        $pdfData = file_get_contents($pdf_tmp);

        $stmt = $connection->prepare("UPDATE em_document_management SET pdf_file = ? WHERE document_id = ?");
        $null = NULL;
        $stmt->bind_param("bi", $null, $document_id);
        $stmt->send_long_data(0, $pdfData);
        $stmt->execute();
        $stmt->close();

        header("Location: document.php");
        exit;
    }
}
?>
