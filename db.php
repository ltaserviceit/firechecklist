<?php
// db.php - Database connection file

$host     = 'localhost'; // Your MySQL Hostname
$username = 'root';            // Your MySQL Username
$password = 'LTA@888';         // Your MySQL Password 
$dbname   = 'maintenance_db'; // Your Full Database Name

// Create the connection using MySQLi
$conn = new mysqli($host, $username, $password, $dbname);

// Check if the connection failed
if ($conn->connect_error) {
    die("Database Connection Failed: " . $conn->connect_error);
}

// Set character set to utf8 for proper text encoding
$conn->set_charset("utf8");

// --- GLOBAL UPPERCASE OVERRIDE ---
ob_start(function($buffer) {
    // 1. Skip injection on the login page so we don't accidentally uppercase passwords
    $current_script = basename($_SERVER['SCRIPT_NAME']);
    if ($current_script === 'index.php' || $current_script === 'login.php') {
        return $buffer;
    }

    // 2. Only inject into standard HTML pages (ignores PDF binary streams or AJAX calls)
    if (stripos($buffer, '</body>') !== false) {
        $injection = <<<HTML
        <style>
            /* Visually force uppercase everywhere instantly (Admin tables, forms, edit pages) */
            input[type="text"], textarea, table td { 
                text-transform: uppercase !important; 
            }
        </style>
        <script>
            // Convert existing database values to actual uppercase strings on page load
            document.addEventListener("DOMContentLoaded", function() {
                document.querySelectorAll('input[type="text"], textarea').forEach(function(el) {
                    if (el.value) el.value = el.value.toUpperCase();
                });
            });

            // Right before any form submits, physically convert the text to uppercase 
            // so MySQL saves it as true uppercase. This ensures the PDF receives uppercase data!
            document.addEventListener("submit", function(e) {
                e.target.querySelectorAll('input[type="text"], textarea').forEach(function(el) {
                    el.value = el.value.toUpperCase();
                });
            });
        </script>
        </body>
HTML;
        // Inject our CSS and JS right before the closing body tag
        return str_ireplace('</body>', $injection, $buffer);
    }
    return $buffer;
});
?>
