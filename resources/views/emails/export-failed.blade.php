<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Export Failed</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            line-height: 1.6;
            color: #333;
            max-width: 600px;
            margin: 0 auto;
            padding: 20px;
        }
        .header {
            background-color: #f44336;
            color: white;
            padding: 20px;
            text-align: center;
            border-radius: 5px 5px 0 0;
        }
        .content {
            background-color: #f9f9f9;
            padding: 20px;
            border: 1px solid #ddd;
            border-radius: 0 0 5px 5px;
        }
        .error {
            background-color: #ffebee;
            padding: 15px;
            border-left: 4px solid #f44336;
            margin: 15px 0;
            font-family: monospace;
            font-size: 12px;
        }
        .info {
            background-color: #e7f3ff;
            padding: 15px;
            border-left: 4px solid #2196F3;
            margin: 15px 0;
        }
        .footer {
            text-align: center;
            margin-top: 20px;
            color: #666;
            font-size: 12px;
        }
    </style>
</head>
<body>
    <div class="header">
        <h1>✗ Export Failed</h1>
    </div>

    <div class="content">
        <p>Hello,</p>

        <p>Unfortunately, your monitoring activities export has failed.</p>

        <div class="info">
            <strong>Export Details:</strong><br>
            <strong>Filename:</strong> {{ $filename }}<br>
            <strong>Total Records:</strong> {{ number_format($totalRecords) }}
        </div>

        <div class="error">
            <strong>Error Message:</strong><br>
            {{ $errorMessage }}
        </div>

        <p><strong>What to do next:</strong></p>
        <ul>
            <li>Try reducing the number of records by applying filters</li>
            <li>Contact your system administrator if the problem persists</li>
            <li>Check the application logs for more details</li>
        </ul>
    </div>

    <div class="footer">
        <p>This is an automated message from SETBC Monitoring System</p>
    </div>
</body>
</html>
