<?php
// Security check - remove this file after checking or add authentication
if (!isset($_GET['key']) || $_GET['key'] !== 'setbc2025') {
    die('Unauthorized');
}

echo "<h2>PHP Upload Configuration</h2>";
echo "<table border='1' cellpadding='5'>";
echo "<tr><th>Setting</th><th>Value</th><th>Bytes</th></tr>";

$settings = [
    'upload_max_filesize' => 'Maximum allowed size for uploaded files',
    'post_max_size' => 'Maximum size of POST data that PHP will accept',
    'max_file_uploads' => 'Maximum number of files that can be uploaded simultaneously',
    'max_execution_time' => 'Maximum execution time (seconds)',
    'max_input_time' => 'Maximum time to parse input data (seconds)',
    'memory_limit' => 'Maximum memory a script can consume'
];

function convertToBytes($size) {
    $size = trim($size);
    $last = strtolower($size[strlen($size)-1]);
    $size = (int) $size;
    
    switch($last) {
        case 'g':
            $size *= 1024;
        case 'm':
            $size *= 1024;
        case 'k':
            $size *= 1024;
    }
    
    return $size;
}

foreach ($settings as $key => $description) {
    $value = ini_get($key);
    $bytes = '';
    if (in_array($key, ['upload_max_filesize', 'post_max_size', 'memory_limit'])) {
        $bytes = number_format(convertToBytes($value)) . ' bytes (' . number_format(convertToBytes($value) / 1048576, 2) . ' MB)';
    }
    echo "<tr>";
    echo "<td><strong>$key</strong><br><small>$description</small></td>";
    echo "<td>$value</td>";
    echo "<td>$bytes</td>";
    echo "</tr>";
}

echo "</table>";

echo "<h3>Recommendations for 50MB uploads:</h3>";
echo "<ul>";
echo "<li>upload_max_filesize should be at least 50M</li>";
echo "<li>post_max_size should be at least 52M (slightly larger than upload_max_filesize)</li>";
echo "<li>memory_limit should be at least 128M</li>";
echo "<li>max_execution_time should be at least 300 (5 minutes)</li>";
echo "</ul>";

echo "<h3>To update these settings:</h3>";
echo "<ol>";
echo "<li>Edit php.ini file on the server</li>";
echo "<li>Or add to .htaccess (if Apache): <br>";
echo "<pre>";
echo "php_value upload_max_filesize 50M\n";
echo "php_value post_max_size 52M\n";
echo "php_value max_execution_time 300\n";
echo "</pre></li>";
echo "<li>Or contact your hosting provider/system administrator</li>";
echo "</ol>";

echo "<p><strong>Note:</strong> Delete this file after checking for security reasons!</p>";
?>