<?php
include 'db.php';

$connection = new mysqli($servername, $username, $password, $database);
if ($connection->connect_error) {
    die("Connection failed: " . $connection->connect_error);
}

if (isset($_GET['document_id']) && isset($_GET['pdf_index'])) {
    $document_id = intval($_GET['document_id']);
    $pdf_index = intval($_GET['pdf_index']);

    $stmt = $connection->prepare("SELECT pdf_file FROM em_document_management WHERE document_id = ?");
    $stmt->bind_param("i", $document_id);
    $stmt->execute();
    $stmt->store_result();
    $stmt->bind_result($pdf_files_json);

    if ($stmt->num_rows > 0) {
        $stmt->fetch();
        
        // Decode the JSON array of PDF files
        $pdf_files = json_decode($pdf_files_json, true);
        
        // Check if the requested PDF index exists
        if (is_array($pdf_files) && isset($pdf_files[$pdf_index])) {
            $pdf_file = $pdf_files[$pdf_index];
            
            // Get the PDF data and filename
            $pdf_data = base64_decode($pdf_file['data']);
            $filename = $pdf_file['name'];
            
            // Set headers for PDF display
            header("Content-Type: application/pdf");
            header("Content-Disposition: inline; filename=\"$filename\"");
            header("Content-Length: " . strlen($pdf_data));
            
            echo $pdf_data;
        } else {
            // PDF not found - show error
            header("Content-Type: text/html");
            echo "
            <!DOCTYPE html>
            <html>
            <head>
                <title>PDF Not Found</title>
                <style>
                    body { 
                        font-family: Arial, sans-serif; 
                        background: #f8f9fa; 
                        display: flex; 
                        justify-content: center; 
                        align-items: center; 
                        height: 100vh; 
                        margin: 0; 
                    }
                    .error-container { 
                        background: white; 
                        padding: 30px; 
                        border-radius: 10px; 
                        box-shadow: 0 2px 10px rgba(0,0,0,0.1); 
                        text-align: center; 
                    }
                    .error-icon { 
                        font-size: 48px; 
                        color: #dc3545; 
                        margin-bottom: 15px; 
                    }
                </style>
            </head>
            <body>
                <div class='error-container'>
                    <div class='error-icon'>📄❌</div>
                    <h2>PDF File Not Found</h2>
                    <p>The requested PDF file could not be found.</p>
                    <p><small>Document ID: $document_id, PDF Index: $pdf_index</small></p>
                    <button onclick='window.close()'>Close Window</button>
                </div>
            </body>
            </html>";
        }
    } else {
        // Document not found
        header("Content-Type: text/html");
        echo "
        <!DOCTYPE html>
        <html>
        <head>
            <title>Document Not Found</title>
            <style>
                body { 
                    font-family: Arial, sans-serif; 
                    background: #f8f9fa; 
                    display: flex; 
                    justify-content: center; 
                    align-items: center; 
                    height: 100vh; 
                    margin: 0; 
                }
                .error-container { 
                    background: white; 
                    padding: 30px; 
                    border-radius: 10px; 
                    box-shadow: 0 2px 10px rgba(0,0,0,0.1); 
                    text-align: center; 
                }
                .error-icon { 
                    font-size: 48px; 
                    color: #dc3545; 
                    margin-bottom: 15px; 
                }
            </style>
        </head>
        <body>
            <div class='error-container'>
                <div class='error-icon'>📂❌</div>
                <h2>Document Not Found</h2>
                <p>The requested document record could not be found.</p>
                <p><small>Document ID: $document_id</small></p>
                <button onclick='window.close()'>Close Window</button>
            </div>
        </body>
        </html>";
    }

    $stmt->close();
} else {
    // Missing parameters
    header("Content-Type: text/html");
    echo "
    <!DOCTYPE html>
    <html>
    <head>
        <title>Invalid Request</title>
        <style>
            body { 
                font-family: Arial, sans-serif; 
                background: #f8f9fa; 
                display: flex; 
                justify-content: center; 
                align-items: center; 
                height: 100vh; 
                margin: 0; 
            }
            .error-container { 
                background: white; 
                padding: 30px; 
                border-radius: 10px; 
                box-shadow: 0 2px 10px rgba(0,0,0,0.1); 
                text-align: center; 
            }
            .error-icon { 
                font-size: 48px; 
                color: #ffc107; 
                margin-bottom: 15px; 
            }
        </style>
    </head>
    <body>
        <div class='error-container'>
            <div class='error-icon'>⚠️</div>
            <h2>Invalid Request</h2>
            <p>Missing required parameters. Please provide both document_id and pdf_index.</p>
            <button onclick='window.close()'>Close Window</button>
        </div>
    </body>
    </html>";
}

$connection->close();
?>